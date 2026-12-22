<?php

namespace App\Http\Controllers\API\Flights;

use App\Http\Controllers\API\BaseController;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * PKFARE flights: Shopping V10 (one-way), PrecisePricing V12, PreciseBooking V8.
 *
 * Credentials (Travel Partners > PKFare): 1 = Partner ID, 2 = Key ID, 3 = Secret.
 * Every request is signed with PKFARE "Signature V2" (PK2-HMAC-SHA256 in X-PK-* headers),
 * so the body carries no `authentication` block. PKFARE uses one host; the key decides
 * whether it is the Sandbox or the Production account.
 */
class PkfareController extends BaseController
{
    private const HOST = 'https://api.pkfare.com';

    private const CABINS = [
        'economy'         => 'Economy',
        'premium_economy' => 'PremiumEconomy',
        'business'        => 'Business',
        'first'           => 'First',
    ];

    /**
     * Signature V2 headers for one request: the string to sign is
     * PK2-HMAC-SHA256, path, query, partnerId, keyId, timestamp, requestId and the
     * SHA-256 of the exact body, joined by "\n"; HMAC-SHA256 keyed with the decoded secret.
     */
    public static function signHeaders(string $partnerId, string $keyId, string $secret, string $path, string $body, string $query = '', ?int $timestamp = null, ?string $requestId = null): array
    {
        $timestamp ??= time();
        $requestId ??= $timestamp . '000-' . Str::lower(Str::random(24));
        $stringToSign = implode("\n", ['PK2-HMAC-SHA256', $path, $query, $partnerId, $keyId, (string) $timestamp, $requestId, hash('sha256', $body)]);
        $signature = base64_encode(hash_hmac('sha256', $stringToSign, (string) base64_decode($secret, true), true));

        return [
            'X-PK-Auth-Version' => '2',
            'X-PK-Partner-Id'   => $partnerId,
            'X-PK-Key-Id'       => $keyId,
            'X-PK-Timestamp'    => (string) $timestamp,
            'X-PK-Request-Id'   => $requestId,
            'X-PK-Signature'    => $signature,
        ];
    }

    /** POST a signed JSON request; returns [decoded body|null, http status, raw body]. */
    private function call(array $creds, string $path, array $payload, int $timeout = 60): array
    {
        // prices go out exactly as PKFARE sent them (36.96, not 36.96000000000000085…): some servers
        // (XAMPP) set serialize_precision = 100, and PKFARE rejects such amounts (B188 "Ancillary info is inconsistent")
        $prec = ini_get('serialize_precision');
        ini_set('serialize_precision', '-1');
        $body = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        ini_set('serialize_precision', $prec);
        $headers = self::signHeaders($creds[0], $creds[1], $creds[2], $path, $body) + [
            'Content-Type' => 'application/json',
            'Accept'       => 'application/json',
        ];
        // the signed bytes are sent as they are (no re-serialising or compression)
        $response = Http::timeout($timeout)->withHeaders($headers)->withBody($body, 'application/json')->post(self::HOST . $path);

        return [$response->json(), $response->status(), $response->body()];
    }

    private function creds(array $input): ?array
    {
        $c = [trim((string) ($input['api_credential_1'] ?? '')), trim((string) ($input['api_credential_2'] ?? '')), trim((string) ($input['api_credential_3'] ?? ''))];
        return in_array('', $c, true) ? null : $c;
    }

    /** Admin "Test Credentials": a small signed search; an auth error means the keys are wrong. */
    public function test_credentials(Request $request): JsonResponse
    {
        $creds = $this->creds($request->all());
        if (!$creds) {
            return response()->json(['success' => false, 'message' => 'Enter the PKFARE Partner ID, Key ID and Secret.', 'error_type' => 'missing_credentials'], 422);
        }
        if (base64_decode($creds[2], true) === false) {
            return response()->json(['success' => false, 'message' => 'The Secret must be the Base64 value PKFARE issued.', 'error_type' => 'invalid_secret'], 422);
        }

        $started = microtime(true);
        try {
            [$json, $status] = $this->call($creds, '/json/shoppingV10', ['search' => $this->searchBody([
                'origin' => 'HKG', 'destination' => 'BKK', 'departure_date' => now()->addDays(30)->toDateString(),
                'adults' => 1, 'children' => 0, 'infants' => 0, 'class' => 'economy',
            ], 1)], 30);
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => 'Could not reach the PKFARE API.', 'error_type' => 'connection', 'error_detail' => $e->getMessage()], 502);
        }
        $ms = (int) round((microtime(true) - $started) * 1000);
        $code = (string) ($json['errorCode'] ?? ('http_' . $status));
        $authError = $status === 401 || in_array($code, ['B002', 'B003', 'S201', 'S202', 'S203', 'S204', 'S205', 'S206', 'S207'], true);

        if (!$authError && $status < 500 && $json !== null) {
            return response()->json([
                'success' => true,
                'message' => 'PKFARE credentials are valid.' . ($code !== '0' ? ' (test search: ' . ($json['errorMsg'] ?? $code) . ')' : ''),
                'connection' => 'PKFARE API reachable',
                'response_time' => $ms,
            ]);
        }

        return response()->json([
            'success' => false,
            'message' => 'PKFARE rejected the credentials.',
            'connection' => 'PKFARE API reachable',
            'response_time' => $ms,
            'error_type' => $code,
            'error_detail' => $json['errorMsg'] ?? $json['message'] ?? ('PKFARE returned HTTP ' . $status . '.'),
        ], $authError ? 401 : 502);
    }

    /** Flight search (one-way). Same input / output shape as the other flight suppliers. */
    public function flight_search(Request $request)
    {
        $input = $request->all();
        $validator = Validator::make($input, [
            'origin'           => 'required|string|size:3',
            'destination'      => 'required|string|size:3',
            'type'             => 'required|in:oneway,round',
            'departure_date'   => 'required|date',
            'return_date'      => 'required_if:type,round|nullable|date',
            'adults'           => 'required|integer|min:1',
            'children'         => 'nullable|integer|min:0',
            'infants'          => 'nullable|integer|min:0',
            'class'            => 'required|in:economy,premium_economy,business,first',
            'currency'         => 'required|string|size:3',
            'api_credential_1' => 'required|string',
            'api_credential_2' => 'required|string',
            'api_credential_3' => 'required|string',
        ]);
        if ($validator->fails()) {
            return $this->sendError('Validation Error.', $validator->errors());
        }
        try {
            [$json, $status, $raw] = $this->call($this->creds($input), '/json/shoppingV10', ['search' => $this->searchBody($input)]);
        } catch (\Throwable $e) {
            Log::warning('PKFARE shopping failed', ['error' => $e->getMessage()]);
            return $this->sendResponse(['msg' => 'no_result'], 'PKFARE not reachable.');
        }

        if (($json['errorCode'] ?? null) !== '0' || empty($json['data']['solutions'])) {
            if (($json['errorCode'] ?? null) !== '0') {
                Log::info('PKFARE shopping error', ['status' => $status, 'code' => $json['errorCode'] ?? null, 'msg' => $json['errorMsg'] ?? substr($raw, 0, 300)]);
            }
            return $this->sendResponse(['msg' => 'no_result'], 'No flights found.');
        }

        $results = $this->mapSolutions($json['data'], $input);

        return $results
            ? $this->sendResponse(array_slice($results, 0, 200), 'Successfully retrieved flights.')
            : $this->sendResponse(['msg' => 'no_result'], 'No flights found.');
    }

    /** journey_0 (outbound) and, for round trips, journey_1 (return) from booking_data. */
    private static function journeys(array $bd): array
    {
        if (!empty($bd['journeys']) && is_array($bd['journeys'])) {
            return $bd['journeys'];
        }
        return ['journey_0' => $bd['journey'] ?? []];
    }

    /** A segment as PKFARE's pricing / booking "journeys" expect it. */
    private static function journeySegment(array $g): array
    {
        return [
            'airline'       => $g['airline'] ?? '',
            'flightNum'     => (string) ($g['flightNum'] ?? ''),
            'arrival'       => $g['arrival'] ?? '',
            'arrivalDate'   => $g['strArrivalDate'] ?? '',
            'arrivalTime'   => $g['strArrivalTime'] ?? '',
            'departure'     => $g['departure'] ?? '',
            'departureDate' => $g['strDepartureDate'] ?? '',
            'departureTime' => $g['strDepartureTime'] ?? '',
            'bookingCode'   => $g['bookingCode'] ?? '',
        ];
    }

    /**
     * PrecisePricing V12: confirm the chosen solution live before the customer books.
     * Input: booking_data (the search result's booking_data). Returns the same
     * booking_data with the live solution, fares, total and segments.
     */
    public function flight_price(Request $request)
    {
        $input = $request->all();
        $creds = $this->creds($input);
        $bd = is_string($input['booking_data'] ?? null) ? json_decode($input['booking_data'], true) : ($input['booking_data'] ?? null);
        if (!$creds || !is_array($bd) || empty(self::journeys($bd)['journey_0'])) {
            return $this->sendError('Missing credentials or booking data.', [], 422);
        }

        $payload = ['pricing' => array_filter([
            'journeys'    => self::journeys($bd),
            'adults'      => (int) ($bd['adults'] ?? 1),
            'children'    => (int) ($bd['children'] ?? 0),
            'infants'     => (int) ($bd['infants'] ?? 0),
            'solutionId'  => (string) ($bd['solution_id'] ?? 'direct pricing'),
            'solutionKey' => $bd['solution_key'] ?? null,
            // the chosen package (branded fare) — without it the lowest fare of the flight is priced
            'brandFare'   => !empty($bd['brand_fare']) ? $bd['brand_fare'] : null,
        ], fn ($v) => $v !== null)];

        try {
            [$json, $status, $raw] = $this->call($creds, '/json/precisePricing_V12', $payload);
        } catch (\Throwable $e) {
            return $this->sendError('PKFARE pricing not reachable.', ['msg' => $e->getMessage()], 502);
        }

        $sol = $json['data']['solution'] ?? null;
        if (($json['errorCode'] ?? null) !== '0' || !$sol) {
            Log::info('PKFARE pricing error', ['status' => $status, 'code' => $json['errorCode'] ?? null, 'msg' => $json['errorMsg'] ?? substr($raw, 0, 300)]);
            return $this->sendError($json['errorMsg'] ?? 'Pricing failed.', ['code' => $json['errorCode'] ?? ('http_' . $status)], 422);
        }

        $a = (int) ($sol['adults'] ?? $bd['adults'] ?? 1);
        $c = (int) ($sol['children'] ?? $bd['children'] ?? 0);
        $i = (int) ($sol['infants'] ?? $bd['infants'] ?? 0);
        $total = ((float) ($sol['adtFare'] ?? 0) + (float) ($sol['adtTax'] ?? 0)) * $a
            + ((float) ($sol['chdFare'] ?? 0) + (float) ($sol['chdTax'] ?? 0)) * $c
            + ((float) ($sol['infFare'] ?? 0) + (float) ($sol['infTax'] ?? 0)) * $i
            + (float) ($sol['qCharge'] ?? 0) + (float) ($sol['tktFee'] ?? 0) + (float) ($sol['platformServiceFee'] ?? 0) + (float) ($sol['merchantFee'] ?? 0);

        // the priced segments (booking code may change) in journey order, per journey
        $segments = collect($json['data']['segments'] ?? [])->keyBy('segmentId');
        $flightsById = collect($json['data']['flights'] ?? [])->keyBy('flightId');
        $journeys = [];
        $flight = null;
        foreach (self::journeys($bd) as $key => $orig) {
            $f = $flightsById[$sol['journeys'][$key][0] ?? null] ?? null;
            $flight = $flight ?? $f;
            $ids = $f['segmentIds'] ?? $f['segmengtIds'] ?? [];
            $priced = collect($ids)->map(fn ($id) => $segments[$id] ?? null)->filter()->map(fn ($g) => self::journeySegment($g))->values()->all();
            $journeys[$key] = $priced ?: $orig;
        }

        return $this->sendResponse(array_merge($bd, [
            'priced'      => true,
            'solution'    => $sol,
            'solution_id' => $sol['solutionId'] ?? $bd['solution_id'] ?? null,
            'solution_key'=> $sol['solutionKey'] ?? $bd['solution_key'] ?? null,
            'journey'     => $journeys['journey_0'],
            'journeys'    => $journeys,
            'currency'    => $sol['currency'] ?? $bd['currency'] ?? null,
            'amount'      => number_format($total, 2, '.', ''),
            'last_tkt'    => $flight['latestTktTime'] ?? $flight['lastTktTime'] ?? $bd['last_tkt'] ?? null,
            'baggage'     => $sol['baggageMap'] ?? null,
        ]), 'Priced.');
    }

    /**
     * AncillaryPricing V7: paid baggage (1) and seats (2) for a priced solution (call within
     * 30 minutes of PrecisePricing). Input: booking_data (flight_price output).
     * Returns baggage options per journey and the seat map per segment, as the API sends them.
     */
    public function ancillary_pricing(Request $request)
    {
        $input = $request->all();
        $creds = $this->creds($input);
        $bd = is_string($input['booking_data'] ?? null) ? json_decode($input['booking_data'], true) : ($input['booking_data'] ?? null);
        if (!$creds || !is_array($bd) || empty($bd['priced']) || empty(self::journeys($bd)['journey_0'])) {
            return $this->sendError('Missing credentials or priced booking data.', [], 422);
        }
        $sol = $bd['solution'] ?? [];
        $payload = ['pricing' => array_filter([
            'solutionId' => (string) ($bd['solution_id'] ?? ''),
            'brandFare'  => $sol['brandFare'] ?? null,
            'multiTags'  => !empty($sol['multiTags']) ? $sol['multiTags'] : null,
            'adults'     => (int) ($bd['adults'] ?? $sol['adults'] ?? 1),
            'children'   => (int) ($bd['children'] ?? $sol['children'] ?? 0),
            'infants'    => (int) ($bd['infants'] ?? $sol['infants'] ?? 0),
            'ancillary'  => array_values(array_intersect([1, 2], array_map('intval', (array) ($input['types'] ?? [1, 2])))) ?: [1, 2],
            'journeys'   => self::journeys($bd),
        ], fn ($v) => $v !== null)];

        try {
            [$json, $status, $raw] = $this->call($creds, '/json/ancillaryPricingV7', $payload);
        } catch (\Throwable $e) {
            return $this->sendError('PKFARE ancillary pricing not reachable.', ['code' => 'unreachable'], 502);
        }
        $code = $json['errorCode'] ?? null;
        if ($code !== '0') {
            Log::info('PKFARE ancillary pricing', ['status' => $status, 'code' => $code, 'msg' => $json['errorMsg'] ?? substr((string) $raw, 0, 300)]);
            return $this->sendError($json['errorMsg'] ?? 'Ancillary pricing failed.', ['code' => $code ?? ('http_' . $status)], 422);
        }

        $clean = fn (array $g) => array_intersect_key($g, array_flip(['airline', 'flightNum', 'arrival', 'arrivalDate', 'arrivalTime', 'departure', 'departureDate', 'departureTime', 'bookingCode']));
        $baggage = [];
        $seats = [];
        foreach ($json['data'] ?? [] as $item) {
            $segs = $item['ancillary']['journeys'] ?? [];
            $bySegKey = collect($segs)->keyBy('segmentKey');
            $journeySegs = array_values(array_map($clean, $segs));
            foreach ($item['ancillary']['ancillaries']['baggage'] ?? [] as $b) {
                $baggage[] = $b + ['ancillaryType' => 1, 'ancillaryJourneys' => $journeySegs];
            }
            foreach ($item['ancillary']['ancillaries']['seat'] ?? [] as $st) {
                $seg = $bySegKey[$st['segmentKey'] ?? ''] ?? ($segs[0] ?? []);
                // the API sends "available" as the text "True" / "False" → real boolean
                $map = array_map(fn ($m) => ['available' => filter_var($m['available'] ?? false, FILTER_VALIDATE_BOOLEAN)] + $m, $st['seatMaps'] ?? []);
                $seats[] = ['segmentKey' => $st['segmentKey'] ?? null, 'segment' => $clean($seg), 'seatMaps' => $map];
            }
        }
        return $this->sendResponse(['baggage' => $baggage, 'seats' => $seats], 'Ancillaries priced.');
    }

    /**
     * Chosen ancillaries (booking_data.ancillary_selection, see FlightsController) → PreciseBooking
     * "ancillary": one entry per passenger with that passenger's bags and seats.
     */
    private function bookingAncillary(array $bd, array $passengers): array
    {
        $byPax = [];
        foreach ($bd['ancillary_selection'] ?? [] as $sel) {
            $pax = collect($passengers)->firstWhere('passengerIndex', (int) ($sel['passenger'] ?? 0));
            if (!$pax || ($pax['psgType'] ?? '') === 'INF') continue;
            $i = $pax['passengerIndex'];
            $byPax[$i] ??= ['ancillaries' => [], 'ancillaryPassenger' => [
                'firstName' => $pax['firstName'] ?? '', 'lastName' => $pax['lastName'] ?? '', 'psgType' => $pax['psgType'], 'sex' => $pax['sex'] ?? 'M',
            ]];
            $it = $sel['item'] ?? [];
            if (($sel['kind'] ?? '') === 'seat') {
                $byPax[$i]['ancillaries']['seat'][] = [
                    'ancillaryKey'     => $it['ancillaryKey'] ?? '',
                    'ancillaryType'    => '2',
                    'ancillarySegment' => $it['segment'] ?? [],
                ];
            } elseif (($sel['kind'] ?? '') === 'baggage') {
                $byPax[$i]['ancillaries']['baggage'][] = array_intersect_key($it, array_flip([
                    'ancillaryType', 'ancillaryKey', 'payBaggageType', 'baggagePiece', 'baggageWeight', 'baggageCurrency', 'baggagePrice', 'description', 'ancillaryJourneys',
                ]));
            }
        }
        return array_values($byPax);
    }

    /**
     * PreciseBooking V8: create the PKFARE order (PNR) for a priced solution.
     * Same input / output as the other suppliers' booking: booking_data, guest, user_data
     * → [[status, response, Prn, order_id, response_error]].
     */
    public function booking(Request $request)
    {
        $input = $request->all();
        $creds = $this->creds($input);
        $bd = json_decode((string) ($input['booking_data'] ?? ''), true);
        $guests = json_decode((string) ($input['guest'] ?? ''), true) ?: [];
        $user = json_decode((string) ($input['user_data'] ?? ''), true) ?: [];
        $fail = fn (string $msg, $resp = '') => $this->sendResponse([['status' => true, 'response' => $resp, 'Prn' => '', 'order_id' => null, 'response_error' => $msg]], 'false.');

        if (!$creds || !is_array($bd) || empty(self::journeys($bd)['journey_0']) || !$guests) {
            return $fail('PKFARE booking: missing credentials, flight or travellers.');
        }
        $sol = $bd['solution'] ?? [];

        $passengers = $this->passengers($guests);
        $payload = ['booking' => [
            'passengers' => $passengers,
            'solution'   => array_filter([
                'solutionId' => (string) ($bd['solution_id'] ?? ''),
                'fareType'   => $sol['fareType'] ?? $bd['fare_type'] ?? null,
                'adtFare'    => $sol['adtFare'] ?? null,
                'adtTax'     => $sol['adtTax'] ?? null,
                'chdFare'    => $sol['chdFare'] ?? null,
                'chdTax'     => $sol['chdTax'] ?? null,
                'infFare'    => $sol['infFare'] ?? null,
                'infTax'     => $sol['infTax'] ?? null,
                'brandFare'  => $sol['brandFare'] ?? null,
                'multiTags'  => (object) ($sol['multiTags'] ?? []),
                'journeys'   => self::journeys($bd),
            ], fn ($v) => $v !== null),
            'contact'    => $this->contact($user, $guests),
        ]];
        // seats / paid bags the customer chose on the booking page (AncillaryPricing keys)
        if ($ancillary = $this->bookingAncillary($bd, $passengers)) {
            $payload['booking']['ancillary'] = $ancillary;
        }

        try {
            [$json, $status, $raw] = $this->call($creds, '/json/preciseBooking_V8', $payload, 120);
        } catch (\Throwable $e) {
            return $fail('PKFARE booking not reachable: ' . $e->getMessage());
        }

        if (($json['errorCode'] ?? null) !== '0' || empty($json['data']['orderNum'])) {
            Log::info('PKFARE booking error', ['status' => $status, 'code' => $json['errorCode'] ?? null, 'msg' => $json['errorMsg'] ?? substr($raw, 0, 300)]);
            return $fail(trim(($json['errorCode'] ?? 'http_' . $status) . ' ' . ($json['errorMsg'] ?? 'Booking failed.')), $json ?? '');
        }

        return $this->sendResponse([[
            'status'         => true,
            'response'       => $json,
            'Prn'            => $json['data']['pnr'] ?? null,
            'order_id'       => $json['data']['orderNum'],
            'response_error' => '',
        ]], 'successfully.');
    }

    /**
     * Issue the ticket for a booked order: OrderPricing V6 (mandatory, re-checks PNR + price)
     * → Ticketing (pays from the PKFARE prepay balance) → one OrderDetail check.
     * Ticketing is asynchronous: ticket numbers usually come later (order_detail / polling),
     * so a paid order without numbers yet is returned as "pending", not as a failure.
     * Input: order_id (orderNum), pnr, email, name, phone.
     * Output (same shape the site reads for every supplier): travelers[], tickets[], plus status, pending, air_pnr.
     */
    public function issue_ticket(Request $request)
    {
        $input = $request->all();
        $creds = $this->creds($input);
        if (!$creds || empty($input['order_id'])) {
            return $this->sendError('Missing credentials or order id.', [], 422);
        }
        $orderNum = (string) $input['order_id'];

        // Already paid / issuing / issued (e.g. a second request) → never pay again, just report the order
        $before = $this->readOrder($creds, $orderNum);
        if ($before && ($before['tickets'] || in_array($before['status'], ['ISS_PRC', 'ISSED'], true))) {
            return $this->sendResponse($before + ['payment' => null], $before['tickets'] ? 'Ticket issued.' : 'Ticket is being issued.');
        }

        try {
            // 1) OrderPricing — ticketing must follow within 30 minutes
            [$json, $status, $raw] = $this->call($creds, '/json/orderPricingV6', ['orderPricing' => ['orderNum' => $orderNum]]);
            $code = $json['errorCode'] ?? null;
            if ($code !== '0') {
                Log::info('PKFARE order pricing error', ['status' => $status, 'code' => $code, 'msg' => $json['errorMsg'] ?? substr((string) $raw, 0, 300)]);
                return $this->sendError(trim(($code ?? 'http_' . $status) . ' ' . ($json['errorMsg'] ?? 'Order pricing failed.')), ['code' => $code], 422);
            }

            // 2) Ticketing — B024 "Order has been paid": already sent before, just read the order
            [$json, $status, $raw] = $this->call($creds, '/json/ticketing', ['ticketing' => array_filter([
                'orderNum' => $orderNum,
                'PNR'      => $input['pnr'] ?? null,
                'email'    => $input['email'] ?? null, // PKFARE mails payment / reimbursement notices here
                'name'     => $input['name'] ?? null,
                'telNum'   => !empty($input['phone']) ? preg_replace('/\D/', '', (string) $input['phone']) : null,
            ])], 120);
            $code = $json['errorCode'] ?? null;
            if ($code !== '0' && $code !== 'B024') {
                Log::info('PKFARE ticketing error', ['status' => $status, 'code' => $code, 'msg' => $json['errorMsg'] ?? substr((string) $raw, 0, 300)]);
                return $this->sendError(trim(($code ?? 'http_' . $status) . ' ' . ($json['errorMsg'] ?? 'Ticketing failed.')), ['code' => $code], 422);
            }
            $paid = $json['data'] ?? null;
        } catch (\Throwable $e) {
            return $this->sendError('PKFARE ticketing not reachable: ' . $e->getMessage(), [], 502);
        }

        // 3) Ticket numbers if already issued; otherwise "pending" (checked again later)
        $order = $this->readOrder($creds, $orderNum);
        $order = $order ?: ['status' => 'ISS_PRC', 'pending' => true, 'failed' => false, 'air_pnr' => null, 'travelers' => [], 'tickets' => []];
        $order['payment'] = $paid;
        return $this->sendResponse($order, $order['tickets'] ? 'Ticket issued.' : 'Ticket is being issued.');
    }

    /**
     * OrderDetail V14 → order status, airline PNR and ticket numbers (same shape as issue_ticket).
     * Input: order_id (orderNum).
     */
    public function order_detail(Request $request)
    {
        $input = $request->all();
        $creds = $this->creds($input);
        if (!$creds || empty($input['order_id'])) {
            return $this->sendError('Missing credentials or order id.', [], 422);
        }
        $order = $this->readOrder($creds, (string) $input['order_id']);
        return $order ? $this->sendResponse($order, 'Order detail.') : $this->sendError('Order detail not available.', [], 422);
    }

    /**
     * OrderDetail V14, read into: status, pending (ticket still on its way), failed (final state
     * without ticket), air_pnr, travelers[] and tickets[] (one per passenger, numbers joined by "/").
     * Ticket numbers: pnrList[].ticketNums first, else passengers[].ticketNum (PKFARE's own guidance).
     */
    private function readOrder(array $creds, string $orderNum): ?array
    {
        try {
            [$json] = $this->call($creds, '/json/orderDetail/v14' /* lowercase: "V14" (as in the docs) returns 404 */, ['data' => [
                'orderNum'      => $orderNum,
                'includeFields' => 'passengers,journeys,solutions',
            ]]);
        } catch (\Throwable $e) {
            return null;
        }
        if (($json['errorCode'] ?? null) !== '0' || empty($json['data'])) {
            Log::info('PKFARE order detail error', ['code' => $json['errorCode'] ?? null, 'msg' => $json['errorMsg'] ?? null]);
            return null;
        }
        $o = $json['data']['originOrder'] ?? $json['data'];
        $status = strtoupper((string) ($o['orderStatus'] ?? ''));
        $passengers = collect($o['passengers'] ?? []);

        // ticket numbers per passengerIndex
        $byPax = [];
        foreach ($o['pnrList'] ?? [] as $seg) {
            foreach ($seg['ticketNums'] ?? [] as $t) {
                if (!empty($t['ticketNum'])) $byPax[(int) ($t['passengerIndex'] ?? 0)][] = $t['ticketNum'];
            }
        }
        if (!$byPax) {
            foreach ($passengers as $p) {
                $nums = array_filter(explode('/', (string) ($p['ticketNum'] ?? '')));
                if ($nums) $byPax[(int) ($p['passengerIndex'] ?? 0)] = $nums;
            }
        }

        $travelers = [];
        $tickets = [];
        $issued = $status === 'ISSED';
        foreach ($passengers as $n => $p) {
            $idx = (int) ($p['passengerIndex'] ?? $n + 1);
            $travelers[] = ['id' => (string) $idx, 'name' => ['firstName' => $p['firstName'] ?? '', 'lastName' => $p['lastName'] ?? '']];
            if ($issued && !empty($byPax[$idx])) {
                $tickets[] = [
                    'travelerId'     => (string) $idx,
                    'documentNumber' => implode('/', array_values(array_unique($byPax[$idx]))),
                    'documentType'   => 'ETICKET',
                    'documentStatus' => $status,
                ];
            }
        }

        $final = in_array($status, ['ISSED', 'RSV_FAIL', 'CNCL', 'CNCL_REIMED', 'CNCL_TO_BE_REIM', 'CLOSED'], true);
        return [
            'status'    => $status,
            'pending'   => !$tickets && !$final,              // e.g. ISS_PRC: paid, ticket on its way
            'failed'    => !$tickets && $final,               // e.g. ticketing failed → cancelled / reimbursed
            'air_pnr'   => $o['airPnr'] ?? ($o['pnrList'][0]['airPnr'] ?? null),
            'travelers' => $travelers,
            'tickets'   => $tickets,
        ];
    }

    /**
     * CancelOrder: cancel an unticketed PKFARE order and its PNR.
     * Input: order_id (orderNum), pnr. "Already cancelled" (B041) counts as success.
     */
    public function cancel_order(Request $request)
    {
        $input = $request->all();
        $creds = $this->creds($input);
        if (!$creds || empty($input['order_id'])) {
            return $this->sendError('Missing credentials or order id.', [], 422);
        }
        try {
            [$json, $status, $raw] = $this->call($creds, '/json/cancel', ['cancel' => array_filter([
                'orderNum'   => (string) $input['order_id'],
                'virtualPnr' => $input['pnr'] ?? null,
            ])], 60);
        } catch (\Throwable $e) {
            return $this->sendError('PKFARE cancel not reachable: ' . $e->getMessage(), [], 502);
        }
        $code = $json['errorCode'] ?? null;
        if ($code !== '0' && $code !== 'B041') {
            Log::info('PKFARE cancel error', ['status' => $status, 'code' => $code, 'msg' => $json['errorMsg'] ?? substr($raw, 0, 300)]);
            $msg = trim(($code ?? 'http_' . $status) . ' ' . ($json['errorMsg'] ?? 'Cancel failed.'));
            return $this->sendError($msg, ['errors' => [['detail' => $msg]]], 422);
        }
        return $this->sendResponse($json, 'Cancelled.');
    }

    /** Travellers from the checkout form → PKFARE passengers (infants linked to an adult). */
    private function passengers(array $guests): array
    {
        $types = ['adults' => 'ADT', 'adult' => 'ADT', 'children' => 'CHD', 'child' => 'CHD', 'infants' => 'INF', 'infant' => 'INF'];
        $lead = strtoupper((string) ($guests[0]['nationality'] ?? ''));
        $out = [];
        $adultIdx = [];
        foreach (array_values($guests) as $n => $g) {
            $type = $types[strtolower((string) ($g['traveller_type'] ?? ''))] ?? 'ADT';
            $idx = $n + 1;
            $date = fn ($y, $m, $d) => ($y && $m && $d) ? sprintf('%04d-%02d-%02d', (int) $y, (int) $m, (int) $d) : null;
            $p = array_filter([
                'passengerIndex'  => $idx,
                'psgType'         => $type,
                'sex'             => strtolower((string) ($g['gender'] ?? 'm')) === 'f' ? 'F' : 'M',
                'firstName'       => strtoupper(trim((string) ($g['first_name'] ?? ''))),
                'lastName'        => strtoupper(trim((string) ($g['last_name'] ?? ''))),
                'birthday'        => $date($g['dob_year'] ?? null, $g['dob_month'] ?? null, $g['dob_day'] ?? null),
                'nationality'     => strtoupper((string) ($g['nationality'] ?? '')) ?: $lead,
                'cardType'        => !empty($g['passport']) ? 'P' : null,
                'cardNum'         => !empty($g['passport']) ? strtoupper(trim($g['passport'])) : null,
                'cardExpiredDate' => !empty($g['passport']) ? $date($g['passport_year_expiry'] ?? null, $g['passport_month_expiry'] ?? null, $g['passport_day_expiry'] ?? null) : null,
            ], fn ($v) => $v !== null && $v !== '');
            if ($type === 'ADT') $adultIdx[] = $idx;
            $out[] = $p;
        }
        // each infant travels on an adult's lap: one adult per infant, in order
        $k = 0;
        foreach ($out as &$p) {
            if ($p['psgType'] === 'INF') $p['associatedPassengerIndex'] = $adultIdx[$k++] ?? ($adultIdx[0] ?? 1);
        }
        return $out;
    }

    private function contact(array $user, array $guests): array
    {
        $first = trim((string) ($user['first_name'] ?? $guests[0]['first_name'] ?? ''));
        $last = trim((string) ($user['last_name'] ?? $guests[0]['last_name'] ?? ''));
        $phone = preg_replace('/\D/', '', (string) ($user['user_phone'] ?? $guests[0]['phone'] ?? ''));
        return array_filter([
            'name'   => $first . $last, // PKFARE format: FirstnameLastname
            'email'  => $user['user_email'] ?? $guests[0]['email'] ?? null,
            'mobile' => $phone ?: null,
        ]);
    }

    private function searchBody(array $input, ?int $solutions = null): array
    {
        $cabin = self::CABINS[$input['class']] ?? 'Economy';
        $from = strtoupper($input['origin']);
        $to = strtoupper($input['destination']);
        $legs = [[
            'cabinClass'    => $cabin,
            'origin'        => $from,
            'destination'   => $to,
            'departureDate' => Carbon::parse($input['departure_date'])->format('Y-m-d'),
        ]];
        if (($input['type'] ?? 'oneway') === 'round' && !empty($input['return_date'])) {
            $legs[] = [
                'cabinClass'    => $cabin,
                'origin'        => $to,
                'destination'   => $from,
                'departureDate' => Carbon::parse($input['return_date'])->format('Y-m-d'),
            ];
        }
        return [
            'adults'        => (int) $input['adults'],
            'children'      => (int) ($input['children'] ?? 0),
            'infants'       => (int) ($input['infants'] ?? 0),
            'nonstop'       => 0,
            'airline'       => '',
            'solutions'     => $solutions ?? 0, // 0 = PKFARE's default amount
            // every branded fare (package) of a flight, e.g. Economy Light / Smart / Flex
            'returnBrandFarePrice' => 'Y',
            'searchAirLegs' => $legs,
        ];
    }

    /** One result per solution: [[outbound segments], [return segments]], in the shared flight format. */
    private function mapSolutions(array $data, array $input): array
    {
        $flights = collect($data['flights'] ?? [])->keyBy('flightId');
        $segments = collect($data['segments'] ?? [])->keyBy('segmentId');
        $airports = $this->airports($segments);
        $airlines = $this->airlines($segments);
        $results = [];

        foreach ($data['solutions'] as $sol) {
            $keys = ($input['type'] ?? 'oneway') === 'round' ? ['journey_0', 'journey_1'] : ['journey_0'];
            $legs = [];
            foreach ($keys as $key) {
                $f = $flights[$sol['journeys'][$key][0] ?? null] ?? null;
                $sg = $f ? collect($f['segmengtIds'] ?? $f['segmentIds'] ?? [])->map(fn ($id) => $segments[$id] ?? null)->filter()->values() : collect();
                if ($sg->isEmpty()) continue 2;
                $legs[$key] = [$f, $sg];
            }
            $flight = $legs['journey_0'][0];
            $journeys = array_map(fn ($l) => $l[1]->map(fn ($g) => self::journeySegment($g))->all(), $legs);

            $a = (int) ($sol['adults'] ?? $input['adults']);
            $c = (int) ($sol['children'] ?? 0);
            $i = (int) ($sol['infants'] ?? 0);
            $extra = (float) ($sol['qCharge'] ?? 0) + (float) ($sol['tktFee'] ?? 0) + (float) ($sol['platformServiceFee'] ?? 0) + (float) ($sol['merchantFee'] ?? 0);
            $adt = (float) ($sol['adtFare'] ?? 0) + (float) ($sol['adtTax'] ?? 0);
            $chd = (float) ($sol['chdFare'] ?? 0) + (float) ($sol['chdTax'] ?? 0);
            $inf = (float) ($sol['infFare'] ?? 0) + (float) ($sol['infTax'] ?? 0);
            $total = $adt * $a + $chd * $c + $inf * $i + $extra;
            $money = fn ($v) => number_format($v, 2, '.', '');
            $bag = $sol['baggageMap']['ADT'][0] ?? [];
            // what the branded fare includes, as the API lists it (otherFareRules.ADT[].detail)
            $brandDetails = collect($sol['otherFareRules']['ADT'] ?? [])->pluck('detail')->flatten()->filter()->unique()->values()->all();
            $route = [];
            $segNo = 0; // PKFARE miniRuleMap counts segments 1, 2, … across the whole solution
            foreach ($legs as [$legFlight, $segs]) {
            $minutes = (int) ($legFlight['journeyTime'] ?? 0);
            $out = [];
            foreach ($segs as $seg) {
                $dep = Carbon::parse(($seg['strDepartureDate'] ?? '') . ' ' . ($seg['strDepartureTime'] ?? '00:00'));
                $arr = Carbon::parse(($seg['strArrivalDate'] ?? '') . ' ' . ($seg['strArrivalTime'] ?? '00:00'));
                $from = $airports[$seg['departure']] ?? null;
                $to = $airports[$seg['arrival']] ?? null;
                $out[] = [
                    'id'             => $seg['segmentId'],
                    'flight_number'  => $seg['flightNum'] ?? null,
                    'airline_name'   => $airlines[$seg['airline'] ?? ''] ?? ($seg['airline'] ?? null),
                    'departure'      => [
                        'airport' => $seg['departure'], 'city' => $from->city_code ?? $seg['departure'], 'city_name' => $from->city ?? null,
                        'airport_name' => $from->airport ?? null, 'country' => $from->country ?? null,
                        'time' => $dep->format(siteTimeFormat()), 'hour' => $dep->hour, 'booking_time' => $dep->format('Y-m-d\TH:i:s'),
                        'date_convert' => $dep->format('D d M Y'), 'terminal' => $seg['departureTerminal'] ?? null,
                    ],
                    'arrival'        => [
                        'airport' => $seg['arrival'], 'city' => $to->city_code ?? $seg['arrival'], 'city_name' => $to->city ?? null,
                        'airport_name' => $to->airport ?? null, 'country' => $to->country ?? null,
                        'time' => $arr->format(siteTimeFormat()), 'hour' => $arr->hour, 'booking_time' => $arr->format('Y-m-d\TH:i:s'),
                        'date' => $arr->format('Y-m-d'), 'date_convert' => $arr->format('D d M Y'), 'terminal' => $seg['arrivalTerminal'] ?? null,
                    ],
                    'carrier'        => ['marketing' => $seg['airline'] ?? null, 'operating' => ($seg['opFltAirline'] ?? '') ?: ($seg['airline'] ?? null), 'alliances' => null],
                    'equipment'      => $seg['equipment'] ?? null,
                    'total_duration' => intdiv($minutes, 60) . ':' . ($minutes % 60),
                    'duration'       => intdiv((int) ($seg['flightTime'] ?? 0), 60) . 'h ' . ((int) ($seg['flightTime'] ?? 0) % 60) . 'm',
                    'distance'       => null,
                    'eTicketable'    => true,
                    'frequency'      => null,
                    'stop_count'     => max($segs->count() - 1, 0),
                    'class'          => $seg['cabinClass'] ?? ($input['class'] ?? ''),
                    'baggage'        => $bag['baggageWeight'] ?? $bag['baggageAmount'] ?? 0,
                    'cabin_baggage'  => $bag['carryOnWeight'] ?? $bag['carryOnAmount'] ?? 0,
                    'currency'       => $sol['currency'] ?? $input['currency'],
                    'price'          => $money($total),
                    'adult_price'    => $money($adt),
                    'child_price'    => $money($chd),
                    'infant_price'   => $money($inf),
                    'options'        => '',
                    'booking_data'   => [
                        'solution_key' => $sol['solutionKey'] ?? null,
                        'solution_id'  => $sol['solutionId'] ?? null,
                        'shopping_key' => $data['shoppingKey'] ?? null,
                        'search_key'   => $data['searchKey'] ?? null,
                        'flight_id'    => $flight['flightId'],
                        'plating'      => $sol['platingCarrier'] ?? null,
                        'fare_type'    => $sol['fareType'] ?? null,
                        'brand_fare'   => $sol['brandFare'] ?? null,
                        'multi_tags'   => $sol['multiTags'] ?? null,
                        'last_tkt'     => $flight['lastTktTime'] ?? null,
                        'currency'     => $sol['currency'] ?? null,
                        'amount'       => $money($total),
                        'adults'       => $a,
                        'children'     => $c,
                        'infants'      => $i,
                        'journey'      => $journeys['journey_0'],
                        'journeys'     => $journeys,
                        'type'         => $input['type'] ?? 'oneway',
                    ],
                    'redirect_url'   => '',
                    'refundable'     => '',
                    'fare_rules'     => self::fareRules($sol, ++$segNo),
                    'fare_type'      => $sol['fareType'] ?? null,
                    'brand_fare'     => $sol['brandFare'] ?? null,
                    'brand_details'  => $brandDetails,
                    'supplier'       => 'pkfare',
                    'type'           => $input['type'] ?? 'oneway',
                ];
            }
            $route[] = $out;
            }
            $results[] = ['segments' => $route];
        }

        return self::groupPackages($results);
    }

    /**
     * Same flight (same segments) returned with several branded fares → one result with
     * "packages" (cheapest first); the result itself is its cheapest package.
     * One package per brand name (the cheapest one).
     */
    private static function groupPackages(array $results): array
    {
        $groups = [];
        foreach ($results as $r) {
            $key = json_encode($r['segments'][0][0]['booking_data']['journeys'] ?? []);
            $groups[$key][] = $r;
        }
        $out = [];
        foreach ($groups as $group) {
            usort($group, fn ($a, $b) => (float) $a['segments'][0][0]['price'] <=> (float) $b['segments'][0][0]['price']);
            $byBrand = [];
            foreach ($group as $r) {
                $brand = strtoupper(trim((string) ($r['segments'][0][0]['brand_fare'] ?? ''))) . '|' . ($r['segments'][0][0]['fare_type'] ?? '');
                $byBrand[$brand] ??= $r;
            }
            $main = $group[0];
            if (count($byBrand) > 1) {
                $main['packages'] = array_values(array_map(fn ($r) => [
                    'brand'         => $r['segments'][0][0]['brand_fare'] ?? null,
                    'details'       => $r['segments'][0][0]['brand_details'] ?? [],
                    'fare_type'     => $r['segments'][0][0]['fare_type'] ?? null,
                    'price'         => $r['segments'][0][0]['price'],
                    'currency'      => $r['segments'][0][0]['currency'],
                    'baggage'       => $r['segments'][0][0]['baggage'],
                    'cabin_baggage' => $r['segments'][0][0]['cabin_baggage'],
                    'fare_rules'    => $r['segments'][0][0]['fare_rules'] ?? [],
                    'segments'      => $r['segments'],
                ], $byBrand));
            }
            $out[] = $main;
        }
        return $out;
    }

    /**
     * Fare rules (refund / change) of a segment from the solution's miniRuleMap (adult), as the
     * API sends them: [label, status, fee]. Empty when PKFARE sends none.
     */
    private static function fareRules(array $sol, int $segmentNo): array
    {
        $groups = $sol['miniRuleMap']['ADT'] ?? [];
        $group = collect($groups)->first(fn ($g) => in_array($segmentNo, (array) ($g['segmentIndex'] ?? []))) ?? ($groups[0] ?? null);
        $types = [0 => 'Refund', 1 => 'No-show refund', 2 => 'Change', 3 => 'No-show change'];
        $when = [0 => 'before departure', 1 => 'after departure', 2 => ''];
        $permit = [0 => 'Not allowed', 1 => 'Allowed', 2 => 'Depends on airline'];
        $rules = [];
        foreach ($group['miniRules'] ?? [] as $r) {
            $label = trim(($types[$r['penaltyType'] ?? -1] ?? 'Rule') . ' ' . ($when[$r['when'] ?? 2] ?? ''));
            $fee = null;
            $details = [];
            $units = ['D' => 'days', 'H' => 'hours', 'M' => 'minutes'];
            $at = fn ($v, $u) => $v === null ? '' : abs((int) $v) . ' ' . ($units[$u] ?? $u) . ((int) $v < 0 ? ' before departure' : ((int) $v > 0 ? ' after departure' : ' (departure)'));
            foreach ($r['conditions'] ?? [] as $c) {
                $cFee = null;
                if (($c['feeValue'] ?? null) !== null && $c['feeValue'] !== '') {
                    $cFee = ($c['feeType'] ?? '') === 'percent' ? $c['feeValue'] . '% of the fare' : trim(($c['currency'] ?? $sol['currency'] ?? '') . ' ' . $c['feeValue']);
                    $fee ??= $cFee;
                }
                // each time window as PKFARE sends it (negative = before departure)
                $details[] = trim('From ' . $at($c['timeFrom'] ?? null, $c['timeFromUnit'] ?? 'D') . ' to ' . $at($c['timeTo'] ?? null, $c['timeToUnit'] ?? 'D')
                    . ': ' . ($permit[$c['isPermitted'] ?? -1] ?? '-') . ($cFee ? ', fee ' . $cFee : ''));
            }
            $rules[] = ['label' => $label, 'status' => $permit[$r['isPermitted'] ?? -1] ?? '', 'fee' => $fee, 'note' => $r['remark'] ?? '', 'details' => $details];
        }
        return $rules;
    }

    /** Airline names by IATA code, from the local airlines list. */
    private function airlines($segments): array
    {
        $codes = $segments->pluck('airline')->filter()->unique()->values();
        if ($codes->isEmpty()) return [];
        try {
            return \DB::table('flights_airlines')->whereIn('code', $codes)->pluck('name', 'code')->all();
        } catch (\Throwable $e) {
            return [];
        }
    }

    /** Airport records (name, city, country) for every code in the response, in one query. */
    private function airports($segments): array
    {
        $codes = $segments->flatMap(fn ($s) => [$s['departure'] ?? null, $s['arrival'] ?? null])->filter()->unique()->values();
        if ($codes->isEmpty()) return [];
        try {
            return \DB::table('flights_airports')->whereIn('code', $codes)->get()->keyBy('code')->all();
        } catch (\Throwable $e) {
            return [];
        }
    }
}
