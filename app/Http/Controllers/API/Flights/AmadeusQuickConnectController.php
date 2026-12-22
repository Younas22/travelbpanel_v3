<?php
namespace App\Http\Controllers\API\Flights;

use App\Http\Controllers\API\BaseController;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;

/**
 * Amadeus Quick-Connect (AQC) — Enterprise REST/JSON flight API.
 *
 * Flow: search → price (optionally bags / fare rules / upsell) → create order (PNR) → issue,
 * plus order management (get, get by PNR, cancel, patch), queue list and NDC seat map.
 *
 * Every request carries the supplier credentials like the other flight controllers:
 * api_credential_1 = API key, api_credential_2 = API secret (grant_type is always client_credentials),
 * env = dev (test.travel.api.amadeus.com) | pro (travel.api.amadeus.com).
 * Optional: office_id (queuing office), usap or company_code (for the Ama-Client-Ref header), client_ref.
 *
 */
class AmadeusQuickConnectController extends BaseController
{
    protected const SUPPLIER = 'amadeus_quick_connect';

    /**
     * Validating carriers this office may not ticket ("TKT PROHIBITED TICKETING CARRIER").
     * Learned from failed issuances; their offers are hidden from search.
     * File: storage/app/aqc_prohibited_carriers.json — edit/delete it to reset.
     */
    public static function prohibitedCarriers(): array
    {
        $f = storage_path('app/aqc_prohibited_carriers.json');
        $list = is_file($f) ? json_decode((string) file_get_contents($f), true) : [];
        return is_array($list) ? array_values(array_unique(array_map('strtoupper', $list))) : [];
    }

    public static function addProhibitedCarrier(?string $code): void
    {
        $code = strtoupper(trim((string) $code));
        if (!preg_match('/^[A-Z0-9]{2}$/', $code)) {
            return;
        }
        $list = self::prohibitedCarriers();
        if (!in_array($code, $list, true)) {
            $list[] = $code;
            file_put_contents(storage_path('app/aqc_prohibited_carriers.json'), json_encode($list));
        }
    }

    /** AQC USAP from Amadeus (characters 9-11 = company code for Ama-Client-Ref). Fill in once Amadeus sends it. */
    protected const USAP = '1ASIUTCHFAC';

    /** Fixed Ama-Client-Ref for testing (e.g. one given by Amadeus). Leave empty to generate a unique one per workflow. */
    protected const CLIENT_REF = '';

    /** Ticketing currency of the AQC office (sandbox office: EUR). Change if the live office tickets in another currency. */
    protected const OFFICE_CURRENCY = 'EUR';

    /** Ama-Client-Ref for the current workflow (one per search / price / book / retrieve-cancel flow). */
    protected ?string $clientRef = null;

    /* =====================================================================
     |  Prime booking flow
     * ===================================================================== */

    /** fare_type → AQC pricingOptions.fareType values */
    protected const FARE_TYPES = [
        'published'  => ['PUBLISHED'],
        'negotiated' => ['NEGOTIATED'],
        'corporate'  => ['CORPORATE'],
        'all'        => ['PUBLISHED', 'NEGOTIATED'],
    ];

    /** "published,corporate" → ["PUBLISHED", "CORPORATE"] */
    protected static function fareTypeValues(string $list): array
    {
        return array_values(array_unique(array_merge(...array_map(fn ($t) => self::FARE_TYPES[$t] ?? [], explode(',', $list)))));
    }

    /**
     * Flight Offers Search — POST /v2/shopping/flight-offers
     *
     * Standard project params (origin, destination, type, departure_date, return_date, adults, children, infants,
     * class, currency, api_credential_1/2, env, user_ip) plus the AQC-specific:
     *   fare_type (required): published | negotiated | corporate | all, or several comma-separated ("published,corporate")
     *   non_stop, included_bags_only, branded_fares, max (default 100). Source is always GDS.
     */
    public function flight_search(Request $request): JsonResponse
    {
        // The website search doesn't send fare_type — default to published fares
        if (blank($request->input('fare_type'))) $request->merge(['fare_type' => 'published']);
        $input = $request->all();
        // fare_type may list several types: "published,corporate"
        $ftList = array_values(array_unique(array_filter(array_map('trim', explode(',', strtolower((string) $input['fare_type']))))));
        $input['fare_type'] = $ftList ? implode(',', $ftList) : 'published';
        $validator = Validator::make($input + ['fare_types_list' => $ftList], $this->credentialRules() + [
            'origin'         => 'required|string|size:3',
            'destination'    => 'required|string|size:3',
            'type'           => 'required|in:oneway,round',
            'departure_date' => 'required|date',
            'return_date'    => 'nullable',
            'adults'         => 'required|integer|min:1',
            'children'       => 'nullable|integer|min:0',
            'infants'        => 'nullable|integer|min:0',
            'class'          => 'required|in:economy,premium_economy,business,first',
            'currency'       => 'required|string|size:3',
            'fare_type'      => 'required|string',
            'fare_types_list.*' => 'in:' . implode(',', array_keys(self::FARE_TYPES)),
            'commission'     => 'nullable|numeric',
            'discount'       => 'nullable|numeric',
            'user_ip'        => 'nullable|string',
            'non_stop'       => 'nullable|boolean',
            'included_bags_only' => 'nullable|boolean',
            'branded_fares'  => 'nullable|boolean',
            'max'            => 'nullable|integer|min:1|max:250',
        ]);
        if ($validator->fails()) {
            return $this->sendError('Validation Error.', $validator->errors());
        }
        if ($input['type'] === 'round' && blank($input['return_date'] ?? null)) {
            return $this->sendError('Validation Error.', ['return_date' => ['Return date is required for a round trip.']], 422);
        }
        if ((int) ($input['infants'] ?? 0) > (int) $input['adults']) {
            return $this->sendError('Validation Error.', ['infants' => ['Each infant must travel with an adult.']], 422);
        }

        try {
            $input['children'] = (int) ($input['children'] ?? 0);
            $input['infants'] = (int) ($input['infants'] ?? 0);

            $searchCriteria = [
                'maxFlightOffers' => (int) ($input['max'] ?? 100),
                'pricingOptions'  => array_filter([
                    'fareType'                => self::fareTypeValues($input['fare_type']),
                    'includedCheckedBagsOnly' => !empty($input['included_bags_only']) ?: null,
                ]),
                'flightFilters'   => [
                    'cabinRestrictions' => [[
                        'cabin'                => strtoupper($input['class']),
                        'coverage'             => 'MOST_SEGMENTS',
                        'originDestinationIds' => $input['type'] === 'round' ? ['1', '2'] : ['1'],
                    ]],
                ],
            ];
            if (!empty($input['non_stop'])) {
                $searchCriteria['flightFilters']['connectionRestriction'] = ['maxNumberOfConnections' => 0];
            }
            if (!empty($input['branded_fares'])) {
                $searchCriteria['additionalInformation'] = ['brandedFares' => true];
            }

            $payload = [
                // Price in the office's ticketing currency — tickets in any other currency fail
                // ("VERIFY TOTAL AMOUNT CURRENCY"); the website converts prices to the visitor's currency.
                'currencyCode'       => strtoupper($input['office_currency'] ?? self::OFFICE_CURRENCY),
                'originDestinations' => [[
                    'id'                      => '1',
                    'originLocationCode'      => strtoupper($input['origin']),
                    'destinationLocationCode' => strtoupper($input['destination']),
                    'departureDateTimeRange'  => ['date' => Carbon::parse($input['departure_date'])->format('Y-m-d')],
                ]],
                'travelers'          => $this->buildSearchTravelers($input),
                'sources'            => ['GDS'],
                'searchCriteria'     => $searchCriteria,
            ];

            // Round trip: second leg destination → origin on the return date (results then carry 2 itineraries)
            if ($input['type'] === 'round') {
                $payload['originDestinations'][] = [
                    'id'                      => '2',
                    'originLocationCode'      => strtoupper($input['destination']),
                    'destinationLocationCode' => strtoupper($input['origin']),
                    'departureDateTimeRange'  => ['date' => Carbon::parse($input['return_date'])->format('Y-m-d')],
                ];
            }

            $result = $this->call($input, 'post', 'v2/shopping/flight-offers', $payload);
        
            
            if (!$result['ok']) {
                // Amadeus answers "no flights" as an error on some routes — keep the project's no_result shape
                if (in_array($result['status'], [200, 400], true) && $this->isNoResult($result['body'])) {
                    return $this->sendResponse(['msg' => 'no_result'], 'No flights found.');
                }
                return $this->apiError('Flight search failed', $result);
            }

            $flights = $this->formatOffers($result['body'], $input);
            if (empty($flights)) {
                return $this->sendResponse(['msg' => 'no_result'], 'No flights found.');
            }

            return $this->sendResponse(array_slice($flights, 0, 200), 'Successfully retrieved flights.');
        } catch (\Throwable $e) {
            return $this->sendError('Server Error', ['msg' => $e->getMessage()]);
        }
    }

    /** ADULT / CHILD travellers, then HELD_INFANT linked one-to-one to adults. */
    protected function buildSearchTravelers(array $input): array
    {
        $travelers = [];
        $id = 1;
        for ($i = 0; $i < (int) $input['adults']; $i++) {
            $travelers[] = ['id' => (string) $id++, 'travelerType' => 'ADULT', 'fareOptions' => ['STANDARD']];
        }
        for ($i = 0; $i < $input['children']; $i++) {
            $travelers[] = ['id' => (string) $id++, 'travelerType' => 'CHILD', 'fareOptions' => ['STANDARD']];
        }
        for ($i = 0; $i < $input['infants']; $i++) {
            $travelers[] = ['id' => (string) $id++, 'travelerType' => 'HELD_INFANT', 'associatedAdultId' => (string) ($i + 1), 'fareOptions' => ['STANDARD']];
        }

        return $travelers;
    }

    protected function isNoResult(array $body): bool
    {
        foreach ($body['errors'] ?? [] as $e) {
            if (preg_match('/no (fare|flight|journey|itinerar|recommendation)/i', ($e['title'] ?? '') . ' ' . ($e['detail'] ?? ''))) {
                return true;
            }
        }

        return false;
    }

    /**
     * AQC offers → the project's standard flight result shape (same keys as the other flight suppliers):
     * [ { segments: [ [ segment, ... ] ] }, ... ] — one inner array per itinerary (one for one-way).
     */
    protected function formatOffers(array $body, array $input): array
    {
        $dict = $body['dictionaries'] ?? [];
        $commission = (float) ($input['commission'] ?? 0);
        $discount = (float) ($input['discount'] ?? 0);
        $results = [];

        $prohibited = self::prohibitedCarriers();
        foreach ($body['data'] ?? [] as $offer) {
            if ($prohibited && in_array(strtoupper($offer['validatingAirlineCodes'][0] ?? ''), $prohibited, true)) {
                continue; // this office cannot ticket on that carrier
            }
            $currency = $offer['price']['currency'] ?? strtoupper($input['currency']);
            $total = (float) ($offer['price']['grandTotal'] ?? $offer['price']['total'] ?? 0);
            $pax = $this->paxPrices($offer['travelerPricings'] ?? []);
            $fareTypes = $offer['pricingOptions']['fareType'] ?? self::fareTypeValues($input['fare_type']);
            $refundable = $this->isRefundableOffer($offer);
            $adultFare = $offer['travelerPricings'][0]['fareDetailsBySegment'] ?? [];
            $fareBySegment = collect($adultFare)->keyBy('segmentId');

            $legs = [];
            foreach ($offer['itineraries'] ?? [] as $itinerary) {
                $segs = $itinerary['segments'] ?? [];
                $totalDuration = $this->hm($itinerary['duration'] ?? null) ?: $this->total_duration($segs);
                $leg = [];
                foreach ($segs as $seg) {
                    $fare = $fareBySegment->get($seg['id'] ?? '', []);
                    $dep = $this->airport_details($seg['departure']['iataCode']);
                    $arr = $this->airport_details($seg['arrival']['iataCode']);
                    $airline = $this->airline_info($seg['carrierCode']);
                    $depAt = Carbon::parse($seg['departure']['at']);
                    $arrAt = Carbon::parse($seg['arrival']['at']);

                    $leg[] = [
                        'id'            => $seg['id'] ?? uniqid(),
                        'flight_number' => $seg['carrierCode'] . ' ' . $seg['number'],
                        'airline_name'  => $airline['name'] ?: ($dict['carriers'][$seg['carrierCode']] ?? $seg['carrierCode']),
                        'departure'     => [
                            'airport'      => $seg['departure']['iataCode'],
                            'city'         => $dep['city'] ?: ($dict['locations'][$seg['departure']['iataCode']]['cityCode'] ?? ''),
                            'city_name'    => $dep['city'],
                            'airport_name' => $dep['airport'],
                            'country'      => $dep['country'] ?: ($dict['locations'][$seg['departure']['iataCode']]['countryCode'] ?? ''),
                            'time'         => $depAt->format(siteTimeFormat()),
                            'hour'         => $depAt->hour,
                            'booking_time' => $seg['departure']['at'],
                            'date'         => $depAt->format('Y-m-d'),
                            'date_convert' => $depAt->format('D d M Y'),
                            'terminal'     => $seg['departure']['terminal'] ?? null,
                        ],
                        'arrival'       => [
                            'airport'         => $seg['arrival']['iataCode'],
                            'city'            => $arr['city'] ?: ($dict['locations'][$seg['arrival']['iataCode']]['cityCode'] ?? ''),
                            'city_name'       => $arr['city'],
                            'airport_name'    => $arr['airport'],
                            'country'         => $arr['country'] ?: ($dict['locations'][$seg['arrival']['iataCode']]['countryCode'] ?? ''),
                            'time'            => $arrAt->format(siteTimeFormat()),
                            'hour'            => $arrAt->hour,
                            'booking_time'    => $seg['arrival']['at'],
                            'date'            => $arrAt->format('Y-m-d'),
                            'date_convert'    => $arrAt->format('D d M Y'),
                            'terminal'        => $seg['arrival']['terminal'] ?? null,
                            'date_adjustment' => $depAt->copy()->startOfDay()->diffInDays($arrAt->copy()->startOfDay()),
                        ],
                        'carrier'       => [
                            'marketing' => $seg['carrierCode'],
                            'operating' => $seg['operating']['carrierCode'] ?? $seg['carrierCode'],
                            'alliances' => null,
                        ],
                        'equipment'     => $dict['aircraft'][$seg['aircraft']['code'] ?? ''] ?? ($seg['aircraft']['code'] ?? null),
                        'duration'      => $this->hm($seg['duration'] ?? null),
                        'total_duration' => $totalDuration,
                        'distance'      => null,
                        'eTicketable'   => true,
                        'frequency'     => null,
                        'stop_count'    => max(count($segs) - 1, 0),
                        'class'         => $fare['cabin'] ?? strtoupper($input['class']),
                        'booking_class' => $fare['class'] ?? null,
                        'fare_basis'    => $fare['fareBasis'] ?? null,
                        'branded_fare'  => $fare['brandedFareLabel'] ?? $fare['brandedFare'] ?? null,
                        'baggage'       => $this->bagText($fare['includedCheckedBags'] ?? null),
                        'cabin_baggage' => $this->bagText($fare['includedCabinBags'] ?? null),
                        'currency'      => $currency,
                        'actual_price'  => $this->money($total),
                        'actual_adult_price'  => $this->money($pax['ADULT']),
                        'actual_child_price'  => $this->money($pax['CHILD']),
                        'actual_infant_price' => $this->money($pax['INFANT']),
                        'price'         => $this->money($this->commission($total, $commission, $discount)),
                        'adult_price'   => $this->money($this->commission($pax['ADULT'], $commission, $discount) * (int) $input['adults']),
                        'child_price'   => $this->money($this->commission($pax['CHILD'], $commission, $discount) * $input['children']),
                        'infant_price'  => $this->money($this->commission($pax['INFANT'], $commission, $discount) * $input['infants']),
                        'fare_type'     => implode(',', $fareTypes),
                        'source'        => $offer['source'] ?? null,
                        'seats_left'    => $offer['numberOfBookableSeats'] ?? null,
                        'last_ticketing_date' => $offer['lastTicketingDate'] ?? null,
                        'options'       => '',
                        'booking_data'  => $offer,
                        'redirect_url'  => '',
                        'refundable'    => $refundable,
                        'fare_rules'    => $this->fareRules($offer, $fare),
                        'supplier'      => self::SUPPLIER,
                        'type'          => $input['type'],
                    ];
                }
                $legs[] = $leg;
            }
            $results[] = ['segments' => $legs];
        }

        return $results;
    }

    /** Per-traveller-type unit price (one passenger of each type). */
    protected function paxPrices(array $travelerPricings): array
    {
        $prices = ['ADULT' => 0.0, 'CHILD' => 0.0, 'INFANT' => 0.0];
        foreach ($travelerPricings as $tp) {
            $type = in_array($tp['travelerType'] ?? '', ['HELD_INFANT', 'SEATED_INFANT'], true) ? 'INFANT' : ($tp['travelerType'] ?? 'ADULT');
            if (isset($prices[$type]) && !$prices[$type]) {
                $prices[$type] = (float) ($tp['price']['total'] ?? 0);
            }
        }

        return $prices;
    }

    /**
     * Fare rules of a segment as the API sends them: mini rules (fareRules) when present,
     * otherwise the fare's refund / change amenities. [label, status, fee].
     */
    protected function fareRules(array $offer, array $fare): array
    {
        $rules = [];
        $names = ['REFUND' => 'Refund', 'EXCHANGE' => 'Change', 'REVALIDATION' => 'Revalidation'];
        foreach ($offer['fareRules']['rules'] ?? [] as $r) {
            $rules[] = [
                'label'  => $names[$r['category'] ?? ''] ?? ucfirst(strtolower($r['category'] ?? 'Rule')),
                'status' => !empty($r['notApplicable']) ? 'Not allowed' : 'Allowed',
                'fee'    => isset($r['maxPenaltyAmount']) ? trim(($offer['price']['currency'] ?? '') . ' ' . $r['maxPenaltyAmount']) : null,
                'note'   => '',
            ];
        }
        if ($rules) {
            return $rules;
        }
        foreach ($fare['amenities'] ?? [] as $a) {
            $d = strtoupper($a['description'] ?? '');
            if (!str_contains($d, 'REFUND') && !str_contains($d, 'CHANGE')) continue;
            $rules[] = [
                'label'  => str_contains($d, 'REFUND') ? 'Refund' : 'Change',
                'status' => !empty($a['isChargeable']) ? 'Allowed with fee' : 'Allowed',
                'fee'    => null,
                'note'   => ucfirst(strtolower($a['description'])),
            ];
        }
        return $rules;
    }

    /** "refundable" | "non_refundable" | "" (unknown) from the mini rules / branded fare amenities, when present. */
    protected function isRefundableOffer(array $offer): string
    {
        foreach ($offer['fareRules']['rules'] ?? [] as $rule) {
            if (($rule['category'] ?? '') === 'REFUND') {
                return !empty($rule['notApplicable']) ? 'non_refundable' : 'refundable';
            }
        }
        foreach ($offer['travelerPricings'][0]['fareDetailsBySegment'][0]['amenities'] ?? [] as $a) {
            if (stripos($a['description'] ?? '', 'REFUND') !== false) {
                return empty($a['isChargeable']) ? 'refundable' : 'non_refundable';
            }
        }

        return '';
    }

    /** "1PC", "30KG", "" */
    protected function bagText(?array $bags): string
    {
        if (!$bags) {
            return '';
        }
        if (!empty($bags['weight'])) {
            return $bags['weight'] . ($bags['weightUnit'] ?? 'KG');
        }

        return isset($bags['quantity']) ? $bags['quantity'] . 'PC' : '';
    }

    /** ISO 8601 duration (PT5H30M) → "05h:30m"; also handles days (P1DT2H). */
    protected function hm(?string $iso): string
    {
        if (!$iso) {
            return '';
        }
        try {
            $i = new \DateInterval($iso);
            return sprintf('%02dh:%02dm', $i->d * 24 + $i->h, $i->i);
        } catch (\Throwable $e) {
            return '';
        }
    }

    protected function money(float $v): string
    {
        return number_format($v, 2, '.', '');
    }

    /**
     * Flight Offers Price — POST /v1/shopping/flight-offers/pricing[?include=bags,detailed-fare-rules,credit-card-fees]
     * flight_offers: the offer object(s) exactly as returned by search (booking_data).
     */
    public function flight_price(Request $request): JsonResponse
    {
        $input = $request->all();
        $validator = Validator::make($input, $this->credentialRules() + [
            'flight_offers'   => 'required|array|min:1',
            'include'         => 'nullable|array',
            'include.*'       => 'in:bags,detailed-fare-rules,credit-card-fees,other-services',
        ]);
        if ($validator->fails()) {
            return $this->sendError('Validation Error.', $validator->errors());
        }

        $path = 'v1/shopping/flight-offers/pricing';
        if (!empty($input['include'])) {
            $path .= '?include=' . implode(',', $input['include']);
        }

        $result = $this->call($input, 'post', $path, [
            'data' => ['type' => 'flight-offers-pricing', 'flightOffers' => $this->offers($input['flight_offers'])],
        ]);

        return $result['ok']
            ? $this->sendResponse($result['body'], 'Flight offer priced.')
            : $this->apiError('Flight pricing failed', $result);
    }

    /** Branded fares upsell — POST /v1/shopping/flight-offers/upselling */
    public function flight_upsell(Request $request): JsonResponse
    {
        $input = $request->all();
        $validator = Validator::make($input, $this->credentialRules() + [
            'flight_offers' => 'required|array|min:1',
        ]);
        if ($validator->fails()) {
            return $this->sendError('Validation Error.', $validator->errors());
        }

        // Upsell is only allowed for offers that carry AFF branded fares.
        $offers = array_values(array_filter($this->offers($input['flight_offers']), [$this, 'hasBrandedFare']));
        if (!$offers) {
            return $this->sendError('Upsell not available: the offer has no branded fares.', [], 422);
        }

        $result = $this->call($input, 'post', 'v1/shopping/flight-offers/upselling', [
            'data' => ['type' => 'flight-offers-upselling', 'flightOffers' => $offers],
        ]);

        return $result['ok']
            ? $this->sendResponse($result['body'], 'Upsell offers retrieved.')
            : $this->apiError('Upsell failed', $result);
    }

    /** True when every segment of the offer has a branded fare (AFF). */
    protected function hasBrandedFare(array $offer): bool
    {
        $segments = [];
        foreach ($offer['travelerPricings'] ?? [] as $tp) {
            foreach ($tp['fareDetailsBySegment'] ?? [] as $fd) {
                $segments[] = $fd;
            }
        }
        if (!$segments) {
            return false;
        }
        foreach ($segments as $fd) {
            if (empty($fd['brandedFare'])) {
                return false;
            }
        }
        return true;
    }

    /**
     * Flight Availabilities Search — POST /v1/shopping/availability/flight-availabilities
     * origin_destinations: [{ id, origin, destination, date (Y-m-d), time? }], adults, children?, sources?
     */
    public function flight_availability(Request $request): JsonResponse
    {
        $input = $request->all();
        $validator = Validator::make($input, $this->credentialRules() + [
            'origin_destinations'               => 'required|array|min:1',
            'origin_destinations.*.origin'      => 'required|string|size:3',
            'origin_destinations.*.destination' => 'required|string|size:3',
            'origin_destinations.*.date'        => 'required|date_format:Y-m-d',
            'adults'                            => 'required|integer|min:1|max:9',
            'children'                          => 'nullable|integer|min:0|max:8',
        ]);
        if ($validator->fails()) {
            return $this->sendError('Validation Error.', $validator->errors());
        }

        $ods = [];
        foreach (array_values($input['origin_destinations']) as $i => $od) {
            $ods[] = [
                'id'                      => (string) ($od['id'] ?? $i + 1),
                'originLocationCode'      => strtoupper($od['origin']),
                'destinationLocationCode' => strtoupper($od['destination']),
                'departureDateTime'       => array_filter(['date' => $od['date'], 'time' => $od['time'] ?? null]),
            ];
        }
        $travelers = [];
        for ($n = 0; $n < (int) $input['adults']; $n++) {
            $travelers[] = ['id' => (string) (count($travelers) + 1), 'travelerType' => 'ADULT'];
        }
        for ($n = 0; $n < (int) ($input['children'] ?? 0); $n++) {
            $travelers[] = ['id' => (string) (count($travelers) + 1), 'travelerType' => 'CHILD'];
        }

        $result = $this->call($input, 'post', 'v1/shopping/availability/flight-availabilities', [
            'originDestinations' => $ods,
            'travelers'          => $travelers,
            'sources'            => $input['sources'] ?? ['GDS'],
        ]);

        return $result['ok']
            ? $this->sendResponse($result['body'], 'Availability retrieved.')
            : $this->apiError('Availability search failed', $result);
    }

    /**
     * Flight Create Orders — POST /v1/booking/flight-orders[?issue=true]
     *
     * travelers: [{ id, first_name, last_name, dob (Y-m-d), gender (MALE|FEMALE), email, phone_code, phone,
     *               document?: { type, number, expiry, issuance_country, nationality } }]
     * payment_method: CASH (default) — formOfPayments is optional unless issue=true.
     * ticketing_delay: e.g. "2D" (DELAY_TO_CANCEL), or ticketing_datetime: "2026-05-01T10:15:00".
     * queue: { number, category? } — IMMEDIATE queue placement in the queuing office.
     * remarks: free text remark lines.
     */
    public function booking(Request $request): JsonResponse
    {
        // Website checkout (FlightsController::payment_success) sends booking_data / guest / user_data
        // like the other flight suppliers and reads data[0].Prn — convert, book, answer in that shape.
        $fromWebsite = $request->filled('booking_data') && !$request->has('flight_offers');
        if ($fromWebsite) {
            $request->merge($this->websiteBookingInput($request));
        }
        $response = $this->createOrder($request);
        if (!$fromWebsite) {
            return $response;
        }

        $body = $response->getData(true);
        $ok   = ($body['success'] ?? false) && !empty($body['data']['pnr']);

        return $this->sendResponse([[
            'status'         => $ok,
            'response'       => $ok ? ($body['data']['response'] ?? '') : '',
            'Prn'            => $ok ? $body['data']['pnr'] : '',
            'order_id'       => $body['data']['order_id'] ?? null,
            'response_error' => $ok ? '' : trim(($body['message'] ?? 'Booking failed') . ' ' . (isset($body['data']['errors'][0])
                ? '(' . trim(($body['data']['errors'][0]['title'] ?? '') . ': ' . ($body['data']['errors'][0]['detail'] ?? ''), ': ') . ')' : '')),
        ]], $ok ? 'successfully.' : 'false.');
    }

    /** Website booking fields (booking_data = the offer, guest = travellers, user_data = contact) → AQC booking input. */
    protected function websiteBookingInput(Request $request): array
    {
        $decode = function ($v) {
            for ($i = 0; $i < 2 && is_string($v); $i++) $v = json_decode($v, true);
            return is_array($v) ? $v : [];
        };
        $offer  = $decode($request->input('booking_data'));
        $guests = $decode($request->input('guest'));
        $user   = $decode($request->input('user_data'));

        // Traveller ids must follow the search order: adults, then children, then infants
        $order = ['adults' => 0, 'adult' => 0, 'children' => 1, 'child' => 1, 'infants' => 2, 'infant' => 2];
        usort($guests, fn ($a, $b) => ($order[$a['traveller_type'] ?? 'adults'] ?? 0) <=> ($order[$b['traveller_type'] ?? 'adults'] ?? 0));

        // a traveller without a nationality (child/infant) takes the first adult's
        $leadNat = '';
        foreach ($guests as $g) { if (!empty($g['nationality'])) { $leadNat = strtoupper((string) $g['nationality']); break; } }

        $travelers = [];
        foreach (array_values($guests) as $i => $g) {
            $dob = sprintf('%04d-%02d-%02d', (int) ($g['dob_year'] ?? 0), (int) ($g['dob_month'] ?? 0), (int) ($g['dob_day'] ?? 0));
            $nat = strtoupper((string) ($g['nationality'] ?? '')) ?: $leadNat;
            $t = [
                'id'         => (string) ($i + 1),
                'first_name' => $g['first_name'] ?? '',
                'last_name'  => $g['last_name'] ?? '',
                'dob'        => $dob,
                'gender'     => in_array(strtolower((string) ($g['gender'] ?? 'm')), ['f', 'female', 'mrs', 'ms', 'miss'], true) ? 'FEMALE' : 'MALE',
                'email'      => ($g['email'] ?? null) ?: ($i === 0 ? ($user['user_email'] ?? $user['email'] ?? null) : null),
            ];
            if (!empty($g['passport'])) {
                $t['document'] = array_filter([
                    'type'             => 'PASSPORT',
                    'number'           => $g['passport'],
                    'expiry'           => !empty($g['passport_year_expiry'])
                        ? sprintf('%04d-%02d-%02d', (int) $g['passport_year_expiry'], (int) ($g['passport_month_expiry'] ?? 1), (int) ($g['passport_day_expiry'] ?? 1)) : null,
                    'issuance_country' => $nat ?: null,
                    'nationality'      => $nat ?: null,
                ]);
            }
            $travelers[] = $t;
        }

        return ['flight_offers' => $offer ? [$offer] : [], 'travelers' => $travelers];
    }

    /** Create the AQC flight order (PNR). */
    protected function createOrder(Request $request): JsonResponse
    {
        $input = $request->all();
        $validator = Validator::make($input, $this->credentialRules() + [
            'flight_offers'          => 'required|array|min:1',
            'travelers'              => 'required|array|min:1',
            'travelers.*.first_name' => 'required|string',
            'travelers.*.last_name'  => 'required|string',
            'travelers.*.dob'        => 'required|date',
            'travelers.*.gender'     => 'required|in:MALE,FEMALE,male,female',
            'issue'                  => 'nullable|boolean',
            'payment_method'         => 'nullable|string',
            'ticketing_delay'        => 'nullable|string',
            'ticketing_datetime'     => 'nullable|string',
            'queue'                  => 'nullable|array',
            'queue.number'           => 'required_with:queue|string',
            'remarks'                => 'nullable|array',
        ]);
        if ($validator->fails()) {
            return $this->sendError('Validation Error.', $validator->errors());
        }

        $offers = $this->offers($input['flight_offers']);
        $officeId = $input['office_id'] ?? null;

        // Confirm availability + price first (Amadeus flow: search -> pricing -> order).
        // A stale search offer is what makes the airline answer "SEGMENT SELL FAILURE".
        if (empty($input['skip_pricing'])) {
            $priced = $this->call($input, 'post', 'v1/shopping/flight-offers/pricing', [
                'data' => ['type' => 'flight-offers-pricing', 'flightOffers' => $offers],
            ]);
            if (!$priced['ok']) {
                return $this->apiError('This fare is no longer available. Please search again and choose another flight.', $priced);
            }
            $offers = $priced['body']['data']['flightOffers'] ?? $offers;
        }

        $data = [
            'type'         => 'flight-order',
            'flightOffers' => $offers,
            'travelers'    => $this->buildTravelers($input['travelers']),
            'formOfPayments' => [[
                'other' => [
                    'method'         => strtoupper($input['payment_method'] ?? 'CASH'),
                    'flightOfferIds' => array_values(array_map(fn ($o) => (string) ($o['id'] ?? '1'), $offers)),
                ],
            ]],
            'remarks' => ['general' => array_map(fn ($text) => ['subType' => 'GENERAL_MISCELLANEOUS', 'text' => strtoupper($text)],
                $input['remarks'] ?? ['ONLINE BOOKING FROM ' . strtoupper(config('app.name', 'WEBSITE'))])],
        ];
        if ($officeId) {
            $data['queuingOfficeId'] = $officeId;
        }
        if (!empty($input['ticketing_datetime'])) {
            $data['ticketingAgreement'] = ['option' => 'DELAY_TO_CANCEL', 'dateTime' => $input['ticketing_datetime']];
        } elseif (!empty($input['ticketing_delay'])) {
            $data['ticketingAgreement'] = ['option' => 'DELAY_TO_CANCEL', 'delay' => $input['ticketing_delay']];
        }
        if (!empty($input['queue']['number'])) {
            $data['automatedProcess'] = [array_filter([
                'code'     => 'IMMEDIATE',
                'queue'    => array_filter(['number' => (string) $input['queue']['number'], 'category' => isset($input['queue']['category']) ? (string) $input['queue']['category'] : null], fn ($v) => $v !== null),
                'officeId' => $officeId,
            ])];
        }

        $path = 'v1/booking/flight-orders' . (!empty($input['issue']) ? '?issue=true' : '');
        $result = $this->call($input, 'post', $path, ['data' => $data]);
        if (!$result['ok']) {
            $codes = array_column($result['body']['errors'] ?? [], 'code');
            $msg = array_intersect($codes, [34651, '34651'])
                ? 'The airline could not confirm a seat on this flight (sold out or fare changed). Please search again and choose another flight.'
                : 'Booking failed';
            return $this->apiError($msg, $result);
        }

        $order = $result['body']['data'] ?? [];

        return $this->sendResponse([
            'order_id' => $order['id'] ?? null,
            'pnr'      => $order['associatedRecords'][0]['reference'] ?? null,
            'response' => $result['body'],
        ], 'Booking created.');
    }

    /** Issue tickets after order creation — POST /v1/booking/flight-orders/{orderId}/issuance */
    public function issue_ticket(Request $request): JsonResponse
    {
        // AQC rejects an empty body (477 INVALID FORMAT); the order type is enough
        return $this->orderAction($request, 'post', '/issuance', 'Ticket issued.', 'Ticket issuance failed', ['data' => ['type' => 'flight-order']]);
    }

    /* =====================================================================
     |  Order management
     * ===================================================================== */

    /** GET /v1/booking/flight-orders/{orderId} */
    public function get_order(Request $request): JsonResponse
    {
        return $this->orderAction($request, 'get', '', 'Order retrieved.', 'Order retrieval failed');
    }

    /** GET /v1/booking/flight-orders/by-reference?reference={PNR}&originSystemCode=GDS */
    public function get_order_by_pnr(Request $request): JsonResponse
    {
        $input = $request->all();
        $validator = Validator::make($input, $this->credentialRules() + ['pnr' => 'required|string']);
        if ($validator->fails()) {
            return $this->sendError('Validation Error.', $validator->errors());
        }

        $result = $this->call($input, 'get', 'v1/booking/flight-orders/by-reference', [
            'reference'        => strtoupper($input['pnr']),
            'originSystemCode' => $input['origin_system_code'] ?? 'GDS',
        ]);

        return $result['ok']
            ? $this->sendResponse($result['body'], 'Order retrieved.')
            : $this->apiError('Order retrieval failed', $result);
    }

    /** Cancel a GDS, non-issued order — DELETE /v1/booking/flight-orders/{orderId} (204 on success) */
    public function cancel_order(Request $request): JsonResponse
    {
        return $this->orderAction($request, 'delete', '', 'Order cancelled.', 'Order cancellation failed');
    }

    /**
     * Modify a GDS order before ticketing — PATCH /v1/booking/flight-orders/{orderId}
     * data: the patch body built from the GET order payload (documents, remarks, contacts, automatedProcess, commission, TK).
     */
    public function patch_order(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), ['data' => 'required|array']);
        if ($validator->fails()) {
            return $this->sendError('Validation Error.', $validator->errors());
        }

        $data = $request->input('data') + ['type' => 'flight-order'];

        return $this->orderAction($request, 'patch', '', 'Order updated.', 'Order update failed', ['data' => $data]);
    }

    /** Record locators in a queue — GET /v1/office/queues/{number}?officeId=&category=&max= */
    public function queue_list(Request $request): JsonResponse
    {
        $input = $request->all();
        $validator = Validator::make($input, $this->credentialRules() + [
            'queue_number' => 'required|string',
            'category'     => 'nullable|string',
            'max'          => 'nullable|integer|min:1',
        ]);
        if ($validator->fails()) {
            return $this->sendError('Validation Error.', $validator->errors());
        }

        $result = $this->call($input, 'get', 'v1/office/queues/' . rawurlencode($input['queue_number']), array_filter([
            'officeId' => $input['office_id'] ?? null,
            'category' => $input['category'] ?? '0',
            'max'      => $input['max'] ?? 50,
        ], fn ($v) => $v !== null));

        return $result['ok']
            ? $this->sendResponse($result['body'], 'Queue retrieved.')
            : $this->apiError('Queue retrieval failed', $result);
    }

    /** NDC seat map — GET /v1/shopping/seatmaps/by-ndc-offer?offerId=&ownerCode=&shoppingResponseId= (values from the Offer Price reply) */
    public function seatmap_ndc(Request $request): JsonResponse
    {
        $input = $request->all();
        $validator = Validator::make($input, $this->credentialRules() + [
            'offer_id'             => 'required|string',
            'owner_code'           => 'required|string',
            'shopping_response_id' => 'required|string',
        ]);
        if ($validator->fails()) {
            return $this->sendError('Validation Error.', $validator->errors());
        }

        $result = $this->call($input, 'get', 'v1/shopping/seatmaps/by-ndc-offer', [
            'offerId'            => $input['offer_id'],
            'ownerCode'          => strtoupper($input['owner_code']),
            'shoppingResponseId' => $input['shopping_response_id'],
        ]);

        return $result['ok']
            ? $this->sendResponse($result['body'], 'Seat map retrieved.')
            : $this->apiError('Seat map failed', $result);
    }

    /** Check that the API key/secret work (token request only). */
    public function test_credentials(Request $request): JsonResponse
    {
        $input = $request->all();
        $validator = Validator::make($input, $this->credentialRules());
        if ($validator->fails()) {
            return $this->sendError('Validation Error.', $validator->errors());
        }

        // 401 (not the default 404) so the admin "Test credentials" panel shows a failed test, not "not available"
        return $this->accessToken($input, true)
            ? $this->sendResponse(['msg' => 'valid', 'env' => $input['env']], 'Credentials are valid (' . ($input['env'] === 'dev' ? 'test' : 'live') . ' API).')
            : $this->sendError('Authentication failed — check client_id and client_secret for the ' . ($input['env'] === 'dev' ? 'test' : 'live') . ' API.', ['msg' => 'wrong_credentials'], 401);
    }

    /* =====================================================================
     |  Internals
     * ===================================================================== */

    protected function credentialRules(): array
    {
        return [
            'api_credential_1' => 'required|string', // API key
            'api_credential_2' => 'required|string', // API secret
            'env'              => 'required|in:dev,pro',
            'office_id'        => 'nullable|string',
            'company_code'     => 'nullable|string',
            'usap'             => 'nullable|string|min:11',
            'client_ref'       => 'nullable|string',
        ];
    }

    /** AQC hosts: test.travel.api.amadeus.com / travel.api.amadeus.com */
    protected function get_endpoints(string $env): array
    {
        $baseUrl = $env === 'dev' ? 'https://test.travel.api.amadeus.com' : 'https://travel.api.amadeus.com';

        return ['base' => $baseUrl . '/', 'v1' => $baseUrl . '/v1/', 'v2' => $baseUrl . '/v2/'];
    }

    /** OAuth token (valid 30 min) — cached per key + environment for 25 minutes. */
    protected function accessToken(array $input, bool $fresh = false): ?string
    {
        $cacheKey = 'aqc_token_' . $input['env'] . '_' . sha1($input['api_credential_1']);
        if (!$fresh && ($token = Cache::get($cacheKey))) {
            return $token;
        }

        try {
            $response = Http::asForm()->timeout(30)->post($this->get_endpoints($input['env'])['v1'] . 'security/oauth2/token', [
                'grant_type'    => 'client_credentials',
                'client_id'     => $input['api_credential_1'],
                'client_secret' => $input['api_credential_2'],
            ]);
            $token = $response->successful() ? ($response->json('access_token') ?: null) : null;
            if ($token) {
                $ttl = max(60, (int) $response->json('expires_in', 1799) - 300);
                Cache::put($cacheKey, $token, $ttl);
            }

            return $token;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Ama-Client-Ref: required on every request, unique per workflow — "{companyCode}-{ISO timestamp}",
     * e.g. xxx-2026-06-26T14:50:42.573Z, where the company code is characters 9-11 of the USAP.
     * Pass usap (or company_code directly); pass client_ref to keep one reference across a workflow.
     */
    protected function clientRef(array $input): string
    {
        if (!$this->clientRef) {
            $usap = $input['usap'] ?? self::USAP;
            $code = strlen($usap) >= 11 ? substr($usap, 8, 3) : ($input['company_code'] ?? 'TBP');
            $this->clientRef = $input['client_ref'] ?? (self::CLIENT_REF ?: $code . '-' . now()->utc()->format('Y-m-d\TH:i:s.v\Z'));
        }

        return $this->clientRef;
    }

    /**
     * One AQC request. Retries once with a fresh token on 401.
     * Returns ['ok' => bool, 'status' => int, 'body' => array, 'client_ref' => string].
     */
    protected function call(array $input, string $method, string $path, array $payload = [], bool $retry = true): array
    {
        $token = $this->accessToken($input);
        if (!$token) {
            return ['ok' => false, 'status' => 401, 'body' => ['msg' => 'wrong_credentials'], 'client_ref' => null];
        }

        $ref = $this->clientRef($input);
        try {
            $http = Http::withToken($token)->acceptJson()->timeout(90)->withHeaders(['Ama-Client-Ref' => $ref]);
            $url = $this->get_endpoints($input['env'])['base'] . ltrim($path, '/');
            $response = $http->{$method}($url, $payload);

            if ($response->status() === 401 && $retry) {
                Cache::forget('aqc_token_' . $input['env'] . '_' . sha1($input['api_credential_1']));
                return $this->call($input, $method, $path, $payload, false);
            }

            $body = $response->json() ?? [];

            return [
                'ok'         => $response->successful() && empty($body['errors']),
                'status'     => $response->status(),
                'body'       => $body,
                'client_ref' => $ref,
            ];
        } catch (\Throwable $e) {
            return ['ok' => false, 'status' => 0, 'body' => ['msg' => $e->getMessage()], 'client_ref' => $ref];
        }
    }

    /** Shared handler for the /booking/flight-orders/{orderId}{suffix} calls. */
    protected function orderAction(Request $request, string $method, string $suffix, string $okMsg, string $failMsg, array $payload = []): JsonResponse
    {
        $input = $request->all();
        $validator = Validator::make($input, $this->credentialRules() + ['order_id' => 'required|string']);
        if ($validator->fails()) {
            return $this->sendError('Validation Error.', $validator->errors());
        }

        // order IDs come URL-encoded from Amadeus (e.g. ...%3D); normalise before encoding once
        $path = 'v1/booking/flight-orders/' . rawurlencode(rawurldecode($input['order_id'])) . $suffix;
        $result = $this->call($input, $method, $path, $payload);

        return $result['ok']
            ? $this->sendResponse($result['body'] ?: ['msg' => 'success'], $okMsg)
            : $this->apiError($failMsg, $result);
    }

    /** Accepts one offer or a list; strings (JSON) are decoded. */
    protected function offers($offers): array
    {
        if (is_string($offers)) {
            $offers = json_decode($offers, true) ?: [];
        }

        return isset($offers['type']) || isset($offers['itineraries']) ? [$offers] : array_values($offers);
    }

    /** Website traveller fields → AQC travelers[]. */
    protected function buildTravelers(array $travelers): array
    {
        return array_values(array_map(function ($t, $i) {
            $traveler = [
                'id'          => (string) ($t['id'] ?? $i + 1),
                'dateOfBirth' => date('Y-m-d', strtotime($t['dob'])),
                'name'        => ['firstName' => strtoupper($t['first_name']), 'lastName' => strtoupper($t['last_name'])],
                'gender'      => strtoupper($t['gender']),
            ];
            if (!empty($t['email']) || !empty($t['phone'])) {
                $traveler['contact'] = array_filter([
                    'emailAddress' => $t['email'] ?? null,
                    'phones'       => !empty($t['phone']) ? [[
                        'deviceType'         => 'MOBILE',
                        'countryCallingCode' => ltrim((string) ($t['phone_code'] ?? ''), '+') ?: null,
                        'number'             => preg_replace('/\D+/', '', $t['phone']),
                    ]] : null,
                ]);
            }
            if (!empty($t['document']['number'])) {
                $d = $t['document'];
                $traveler['documents'] = [array_filter([
                    'documentType'     => strtoupper($d['type'] ?? 'PASSPORT'),
                    'number'           => $d['number'],
                    'expiryDate'       => !empty($d['expiry']) ? date('Y-m-d', strtotime($d['expiry'])) : null,
                    'issuanceCountry'  => isset($d['issuance_country']) ? strtoupper($d['issuance_country']) : null,
                    'nationality'      => isset($d['nationality']) ? strtoupper($d['nationality']) : null,
                    'birthPlace'       => $d['birth_place'] ?? null,
                    'holder'           => true,
                ])];
            }

            return $traveler;
        }, $travelers, array_keys($travelers)));
    }

    protected function apiError(string $message, array $result): JsonResponse
    {
        return $this->sendError($message, [
            'status'     => $result['status'],
            'errors'     => $result['body']['errors'] ?? $result['body'],
            'client_ref' => $result['client_ref'],
        ]);
    }

    /** Price + commission %, then minus discount %. */
    protected function commission($price, $commission, $discount)
    {
        $priceWithCommission = $price + $price * ($commission / 100);
        return $priceWithCommission - $priceWithCommission * ($discount / 100);
    }

    protected function airline_info(string $carrierCode): array
    {
        $airline = DB::table('flights_airlines')->where('code', $carrierCode)->first();
        return ['name' => $airline->name ?? '', 'code' => $carrierCode];
    }

    protected function airport_details(string $airportCode): array
    {
        $airport = DB::table('flights_airports')->where('code', $airportCode)->first();
        return ['airport' => $airport->airport ?? $airportCode, 'city' => $airport->city ?? '', 'country' => $airport->country ?? ''];
    }

    /** Total of the segments' ISO 8601 durations (up to the last 5), "HHh:MMm". */
    protected function total_duration(array $segments): string
    {
        try {
            $total = new \DateTime('@0');
            $count = count($segments);
            for ($i = 1; $i <= min($count, 5); $i++) {
                $total->add(new \DateInterval($segments[$count - $i]['duration']));
            }
            return $total->format('H\h:i\m');
        } catch (\Exception $e) {
            return '00:00';
        }
    }
}
