<?php
namespace App\Http\Controllers;

use App\Models\FlightBooking;
use App\Models\Location;
use App\Models\PaymentGateways;
use App\Models\Setting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Http;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Request as RequestFacade;
use Illuminate\Support\Facades\Session;
use App\Models\TravelPartner;
use App\Models\AgentWallet;
use App\Services\MailService;

class FlightsController extends Controller
{


    /**
     * Remove specific session data related to the booking or search flow.
     *
     * This method clears session values such as search criteria, booking data,
     * or any temporary user inputs to ensure a clean session state.
     * Typically used when restarting the booking process.
     *
     * @return \Illuminate\Http\JsonResponse|\Illuminate\Http\RedirectResponse
     */

    public function remove_session(){
        session()->forget('key');
        session()->flush();

        return redirect('/');
    }


    /**
     * Handle flight search based on provided parameters.
     *
     * This method accepts various search criteria for flights, such as origin, destination,
     * trip type, flight type, travel dates, and passenger counts. It supports both one-way
     * and round-trip searches.
     *
     * @param string $origin          The IATA code or city name of the departure location.
     * @param string $destination     The IATA code or city name of the arrival location.
     * @param string $trip            Type of trip: 'oneway' or 'round'.
     * @param string $flight_type     Type of flight: e.g., 'economy', 'business'.
     * @param string $departure_date  Departure date in Y-m-d format.
     * @param string|null $return_date  Return date (only required for round trips).
     * @param int|null $adult         Number of adult passengers.
     * @param int|null $child         Number of child passengers.
     * @param int|null $infant        Number of infant passengers.
     *
     * @return \Illuminate\Http\Response|\Illuminate\View\View
     */

    public function index()
    {
        return view('flight.flights');
    }
    /**
     * Results page with a skeleton loader:
     *  1) first hit → the list page opens at once with placeholder cards (flight.loading);
     *  2) that page runs the real search in the background (?_load=1), which renders the
     *     results page and keeps the HTML for this visitor;
     *  3) the page then reloads and gets the finished results instantly.
     */
    public function search($origin, $destination, $trip, $flight_type, $departure_date, $return_date = null, $adult = null, $child = null, $infant = null)
    {
        // Nothing is stored: every page visit calls the supplier APIs live.
        $args  = func_get_args();
        $req   = request();
        $creds = TravelPartner::where('status', 'active')->where('supplier_type', 'flight')->get();
        $isB2B = auth()->check() && auth()->user()->isAgent();

        // B2B: fare types picked in the search form (only the search form value is kept, no results)
        if ($isB2B && !$req->boolean('_load')) {
            session(['flight_fare_types' => self::pickedFareTypes($req->input('fare_types'))]);
        }

        // one supplier, live: its results page (the loading page shows the first one that has
        // flights and adds the cards of the others to it as they answer)
        if ($req->boolean('_load')) {
            $cred = $creds->firstWhere('id', (int) $req->input('_supplier'));
            $rows = collect();
            if ($cred) {
                try {
                    $rows = $this->supplierFlights(collect([$cred]), $this->searchParamsFromArgs($args), activeCurrency(), $isB2B)->values();
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('Flight search failed for supplier ' . $cred->id . ': ' . $e->getMessage());
                }
            }
            $response = $this->runSearch(...$args, preloaded: $rows, pending: [], shell: true);
            $html = $response instanceof \Illuminate\Contracts\View\View ? $response->render() : (string) $response;
            return response($html)->header('X-Flight-Count', (string) $rows->count())->header('Cache-Control', 'no-store');
        }

        // admin report: search form values only (never the results), once per search page
        $sp = $this->searchParamsFromArgs($args);
        \App\Services\ActivityLogger::search('flight', [
            'origin' => strtoupper((string) $sp['origin']), 'destination' => strtoupper((string) $sp['destination']),
            'date_from' => $sp['departure_date'], 'date_to' => $sp['return_date'] ?: null,
            'trip_type' => $sp['trip'], 'cabin' => $sp['class'],
            'adults' => $sp['adults'], 'children' => $sp['children'], 'infants' => $sp['infants'],
            'params' => array_filter(['fare_types' => $req->input('fare_types')]),
        ]);

        // the results page opens at once (search form filled from the session, placeholder cards)
        // and runs one live search per supplier, adding each supplier's flights as they come
        if ($creds->isEmpty()) {
            return $this->runSearch(...$args); // "no active travel partners" message
        }
        return $this->runSearch(...$args, preloaded: collect(), pending: $creds->pluck('id')->all(), shell: true);
    }

    /** Route segments → supplier search params (a one-way URL has no return date, so its segments shift left). */
    protected function searchParamsFromArgs(array $args): array
    {
        [$origin, $destination, $trip, $flight_type, $departure_date, $return_date, $adult, $child, $infant] = array_pad($args, 9, null);
        $oneway = $trip == 'oneway';
        return [
            'origin' => $origin, 'destination' => $destination, 'trip' => $trip, 'class' => $flight_type,
            'departure_date' => $departure_date, 'return_date' => $oneway ? '' : $return_date,
            'adults' => $oneway ? $return_date : $adult, 'children' => $oneway ? $adult : $child, 'infants' => $oneway ? $child : $infant,
        ];
    }

    /** The actual supplier search + results page (used by search()). */
    protected function runSearch($origin, $destination, $trip, $flight_type, $departure_date, $return_date = null, $adult = null, $child = null, $infant = null, ?\Illuminate\Support\Collection $preloaded = null, array $pending = [], bool $shell = false)
    {
        try {
            $isB2B = auth()->check() && auth()->user()->isAgent(); // agents see every fare type, B2C public fares only
            // For oneway trips, adjust parameters
            if ($trip == "oneway") {
                $adults   = $return_date;
                $ret_date = "";
                $infants  = $child;
                $children = $adult;
            } else {
                $adults   = $adult;
                $ret_date = $return_date;
                $infants  = $infant;
                $children = $child;
            }

            $view = 'flight.f2';
            $search_params = $this->normalize_parameters($origin, $destination, $trip, $flight_type, $departure_date, $ret_date, $adults, $children, $infants);

            // Validate parameters
            $validator = $this->validate_parameters($search_params);
            if ($validator->fails()) {
                return $this->show_error('validation', [
                    // not "errors": the site layout reads $errors as Laravel's ViewErrorBag
                    'search_errors' => $validator->errors(),
                    'search_params' => $search_params
                ]);
            }

            // Prepare session data
            $session_data = $this->prepare_session_data($search_params);
            session(['flight_search' => $session_data]);

            $api_creds = TravelPartner::where('status', 'active')->where('supplier_type', 'flight')->get();

            if ($api_creds->isEmpty()) {
                return $this->show_error('not_found', [
                    'error_details' => 'No active travel partners configured.',
                ]);
            }

            $currency = activeCurrency();

            $aggregated_flights = $preloaded ?? $this->supplierFlights($api_creds, [
                'origin' => $origin, 'destination' => $destination, 'trip' => $trip, 'class' => $flight_type,
                'departure_date' => $departure_date, 'return_date' => $ret_date,
                'adults' => $adults, 'children' => $children, 'infants' => $infants,
            ], $currency, $isB2B);

            if ($aggregated_flights->isEmpty() && !$shell) {
                return $this->show_error('not_found', [
                    'error_details' => 'No flights found for the given search criteria.',
                ]);
            }

            // Current page from request
            $currentPage = RequestFacade::get('page', 1);
            $perPage = 100;

            // Slice data for current page
            $currentPageItems = $aggregated_flights->slice(($currentPage - 1) * $perPage, $perPage)->values();

            // Create paginator instance
            $paginatedFlights = new LengthAwarePaginator(
                $currentPageItems,
                $aggregated_flights->count(),
                $perPage,
                $currentPage,
                ['path' => url()->current(), 'query' => request()->query()]
            );

            return view($view, [
                'flights_data'     => $paginatedFlights,
                'flight_search'    => session('flight_search'),
                'pendingSuppliers' => $pending, // still searching: their results are appended on the page
                'flShell'          => $shell,   // page opened before any supplier answered
            ]);

        } catch (\InvalidArgumentException $e) {
            return view($view, [
                'error' => $e->getMessage(),
            ]);
        } catch (\Exception $e) {
            return view($view, [
                'error' => 'An unexpected error occurred. Please try again.'
            ]);
        }
    }

    /**
     * Search every active flight supplier and merge the results (used by the results page
     * and the date-price calendar). B2C gets public fares only.
     */
    /** Search form fare type options (B2B). */
    // AQC fare types. CORP (corporate) needs a corporate code from Amadeus (error 32171 without one) — add 'CORP' => 'CORP' once it is set up
    public const FARE_TYPE_OPTIONS = ['PUB' => 'PUB', 'NEG' => 'NEG', 'BOTH' => 'PUB/NEG'];

    /** ?fare_types= → valid picked codes (none / unknown → all). */
    public static function pickedFareTypes(?string $raw): array
    {
        $picked = array_values(array_intersect(array_map('trim', explode(',', strtoupper((string) $raw))), array_keys(self::FARE_TYPE_OPTIONS)));
        return $picked ?: array_keys(self::FARE_TYPE_OPTIONS);
    }

    /** Fare types of the current search: the URL first (live loads), then the session. */
    public static function currentFareTypes(): array
    {
        $raw = request('fare_types');
        return filled($raw) ? self::pickedFareTypes($raw) : self::pickedFareTypes(implode(',', (array) session('flight_fare_types', [])));
    }

    /** Picked form codes → supplier fare type values that may be shown. */
    protected static function allowedFareCodes(array $picked): array
    {
        $map = [
            'PUB'  => ['PUBLISHED', 'PUB', 'PUBLIC'],
            'NEG'  => ['NEGOTIATED', 'NEG', 'NET', 'PRIVATE', 'PRV'],
            'CORP' => ['CORPORATE', 'CORP'],
        ];
        $map['BOTH'] = array_merge($map['PUB'], $map['NEG']);
        return array_values(array_unique(array_merge(...array_map(fn ($k) => $map[$k] ?? [], $picked))));
    }

    /** Picked fare types (PUB / NEG / CORP) → AQC fare_type list, e.g. "published,corporate". */
    protected function aqcFareType(?string $picked): string|false
    {
        $map = ['PUB' => ['published'], 'NEG' => ['negotiated'], 'BOTH' => ['published', 'negotiated'], 'CORP' => ['corporate']];
        $types = array_values(array_unique(array_merge(...array_values(array_intersect_key($map, array_flip(self::pickedFareTypes($picked)))))));
        return $types ? implode(',', $types) : false;
    }

    protected function supplierFlights($api_creds, array $p, $currency, bool $isB2B): \Illuminate\Support\Collection
    {
        $aggregated_flights = collect();
        $origin = $p['origin']; $destination = $p['destination']; $trip = $p['trip']; $flight_type = $p['class'];
        $departure_date = $p['departure_date']; $ret_date = $p['return_date']; $adults = $p['adults']; $children = $p['children']; $infants = $p['infants'];


        foreach ($api_creds as $api_cred) {

            $payload = [
                'api_credential_1' => $api_cred->api_credential_1,
                'api_credential_2' => $api_cred->api_credential_2,
                'api_credential_3' => $api_cred->api_credential_3,
                'api_credential_4' => $api_cred->api_credential_4,
                'api_credential_5' => '',
                'api_credential_6' => '',
                'commission' => $api_cred->commission_rate,
                'discount'   => $api_cred->discount_rate,
                'env' => $api_cred->apiEnv(),
                'origin' => $origin ? strtoupper($origin) : "",
                'destination' => $destination ? strtoupper($destination) : "",
                'type' => $trip,
                'departure_date' => $departure_date,
                'return_date' => $ret_date,
                'adults' => $adults,
                'children' => $children,
                'infants' => $infants,
                'class' => $flight_type,
                'currency' => $currency->currency_name,
                'user_ip' => request()->ip(),
            ];
            // B2C (guests / customers): public (published) fares only
            if (!$isB2B) {
                $payload['fare_type'] = 'published';
            } elseif ($api_cred->apiSlug() === 'amadeus_quick_connect') {
                // B2B: the fare types picked in the search form (?fare_types=)
                $aqcFare = $this->aqcFareType(implode(',', self::currentFareTypes()));
                if ($aqcFare === false) continue; // none of the picked types exists on AQC
                $payload['fare_type'] = $aqcFare;
            }

            $endpoint = url('/')."/api/".$api_cred->apiSlug()."/flight_search";

            $response_data = $this->call_api_curl($endpoint, $payload);

            // Skip this supplier if call failed or no usable data
            if (empty($response_data) || !isset($response_data['data'])) {
                continue;
            }

            // Skip this supplier if it returned no results
            if (isset($response_data['data']['msg']) && $response_data['data']['msg'] === 'no_result') {
                continue;
            }

            // Merge response data exactly as it came (no extra keys/wrapping)
            $aggregated_flights = $aggregated_flights->merge($response_data['data']);
        }

        // B2C: drop fares a supplier marks as non-public (PKFARE PRIVATE, AQC NEGOTIATED / CORPORATE, ...);
        // results without a fare type are kept
        if (!$isB2B) {
            $isPublic = function ($fareType) {
                $type = strtoupper(trim(explode(',', (string) ($fareType ?? ''))[0]));
                return $type === '' || in_array($type, ['PUBLIC', 'PUBLISHED', 'PUB'], true);
            };
            // packages (branded fares): keep the public ones; the card becomes its cheapest public package
            $aggregated_flights = $aggregated_flights->map(function ($f) use ($isPublic) {
                if (empty($f['packages'])) return $f;
                $pkgs = array_values(array_filter($f['packages'], fn ($p) => $isPublic($p['fare_type'] ?? null)));
                if (!$pkgs) return null;
                $f['segments'] = $pkgs[0]['segments'];
                if (count($pkgs) > 1) $f['packages'] = $pkgs; else unset($f['packages']);
                return $f;
            })->filter()->filter(fn ($f) => $isPublic($f['segments'][0][0]['fare_type'] ?? null))->values();
        }

        // B2B: only the fare types picked in the search form (results without a fare type are kept)
        if ($isB2B) {
            $allowed = self::allowedFareCodes(self::currentFareTypes());
            $aggregated_flights = $aggregated_flights->filter(function ($f) use ($allowed) {
                $t = strtoupper(trim(explode(',', (string) ($f['segments'][0][0]['fare_type'] ?? ''))[0]));
                return $t === '' || in_array($t, $allowed, true);
            })->values();
        }

        return $aggregated_flights;
    }

    /**
     * Date-price calendar on the results page: lowest price for one departure date
     * (same route, cabin and travellers; a round trip keeps its length). Live, nothing stored.
     */
    /**
     * Full fare rules of an AQC offer (popup "Fare rules"): live pricing call with
     * include=detailed-fare-rules. The text is shown as the airline sends it; nothing is stored.
     */
    public function fareRulesFull(Request $request)
    {
        try {
            $offer = json_decode(decrypt((string) $request->input('booking_data')), true);
        } catch (\Throwable $e) {
            $offer = null;
        }
        $partner = TravelPartner::where('status', 'active')->where('supplier_type', 'flight')->get()
            ->first(fn ($p) => $p->apiSlug() === 'amadeus_quick_connect');
        if (!is_array($offer) || !$partner) {
            return response()->view('flight.fare-rules-full', ['error' => 'Full fare rules are not available for this flight.'])->header('Cache-Control', 'no-store');
        }
        try {
            $rep = Http::withHeaders(['Accept' => 'application/json'])->timeout(60)
                ->post(url('/') . '/api/' . $partner->apiSlug() . '/flight_price', $this->supplierCredentials($partner) + [
                    'flight_offers' => [$offer], 'include' => ['detailed-fare-rules'],
                ])->json() ?? [];
        } catch (\Throwable $e) {
            $rep = [];
        }
        $priced = $rep['data']['data']['flightOffers'][0] ?? $offer;
        $rules = $rep['data']['included']['detailed-fare-rules'] ?? [];
        if (empty($rep['success']) && !$rules) {
            return response()->view('flight.fare-rules-full', ['error' => 'The airline did not return the fare rules for this flight. Please try again.'])->header('Cache-Control', 'no-store');
        }
        // segments in itinerary order (the detailed rules are keyed 1, 2, … by position)
        $segs = [];
        foreach ($priced['itineraries'] ?? [] as $it) {
            foreach ($it['segments'] ?? [] as $sg) $segs[] = $sg;
        }
        // fare details per segment id: from the priced offer, amenities from the search offer (as the API sent them)
        $fareOf = collect($priced['travelerPricings'][0]['fareDetailsBySegment'] ?? [])->keyBy('segmentId');
        $searchFare = collect($offer['travelerPricings'][0]['fareDetailsBySegment'] ?? []);
        $fareType = implode(' / ', (array) ($priced['pricingOptions']['fareType'] ?? $offer['pricingOptions']['fareType'] ?? []));

        // one tab per fare component (same fare basis + same rule text → one tab)
        $blocks = [];
        foreach ($segs as $i => $sg) {
            $fd = $fareOf[$sg['id'] ?? ''] ?? [];
            $rule = $rules[(string) ($i + 1)] ?? $rules[(string) ($sg['id'] ?? '')] ?? null;
            $basis = $rule['fareBasis'] ?? $fd['fareBasis'] ?? null;
            $key = md5(json_encode([$basis, $rule['fareNotes'] ?? null]));
            if (!isset($blocks[$key])) {
                $amen = $searchFare->firstWhere('fareBasis', $basis)['amenities'] ?? $searchFare[$i]['amenities'] ?? [];
                $blocks[$key] = [
                    'carrier'    => $sg['carrierCode'] ?? ($priced['validatingAirlineCodes'][0] ?? ''),
                    'fare_type'  => $fareType,
                    'cabin'      => $fd['cabin'] ?? null,
                    'brand'      => $fd['brandedFare'] ?? null,
                    'fare_basis' => $basis,
                    'name'       => $rule['name'] ?? null,
                    'from'       => $sg['departure']['iataCode'] ?? '',
                    'to'         => $sg['arrival']['iataCode'] ?? '',
                    'flights'    => [],
                    'amenities'  => collect($amen)->filter(fn ($a) => preg_match('/REFUND|CHANGE|EXCHANGE|CANCEL/i', $a['description'] ?? ''))->values()->all(),
                    'sections'   => $rule['fareNotes']['descriptions'] ?? [],
                ];
            }
            $blocks[$key]['to'] = $sg['arrival']['iataCode'] ?? $blocks[$key]['to'];
            $blocks[$key]['points'][] = [$sg['departure']['iataCode'] ?? '', $sg['arrival']['iataCode'] ?? ''];
            $blocks[$key]['flights'][] = ($sg['departure']['iataCode'] ?? '') . '-' . ($sg['arrival']['iataCode'] ?? '') . ' ' . ($sg['carrierCode'] ?? '') . ($sg['number'] ?? '');
        }
        // tab route: the itinerary's stops where the traveller turns around, e.g. LHE-LHR-LHE
        $legEnds = [];
        foreach ($priced['itineraries'] ?? [] as $it) {
            $legEnds[] = [$it['segments'][0]['departure']['iataCode'] ?? '', end($it['segments'])['arrival']['iataCode'] ?? ''];
        }
        foreach ($blocks as &$blk) {
            $route = [];
            foreach ($blk['points'] as [$dep, $arr]) {
                if (!$route) $route[] = $dep;
                foreach ($legEnds as [$ld, $la]) if ($arr === $la) { $route[] = $arr; break; }
            }
            if (end($route) !== $blk['to']) $route[] = $blk['to'];
            $blk['route'] = implode('-', $route);
            unset($blk['points']);
        }
        unset($blk);
        return response()->view('flight.fare-rules-full', ['blocks' => array_values($blocks)])->header('Cache-Control', 'no-store');
    }

    /**
     * PKFARE seats + paid baggage for the booking page (loaded after the page opens).
     * Live AncillaryPricing call; every option is handed out as an encrypted token
     * (key, price, segment) so flight_booking() can trust it. Nothing is stored.
     * 204 = nothing to offer (API off for the account, no ancillaries on the route…).
     */
    public function ancillaryOptions(Request $request)
    {
        try {
            $bd = json_decode(decrypt((string) $request->input('booking_data')), true);
        } catch (\Throwable $e) {
            $bd = null;
        }
        $partner = TravelPartner::where('status', 'active')->where('supplier_type', 'flight')->get()
            ->first(fn ($p) => $p->apiSlug() === 'pkfare');
        if (!is_array($bd) || empty($bd['priced']) || !$partner) {
            return response('', 204);
        }
        try {
            $rep = Http::withHeaders(['Accept' => 'application/json'])->timeout(60)
                ->post(url('/') . '/api/pkfare/ancillary_pricing', $this->supplierCredentials($partner) + ['booking_data' => json_encode($bd)])
                ->json() ?? [];
        } catch (\Throwable $e) {
            $rep = [];
        }
        $baggage = $rep['data']['baggage'] ?? [];
        $seats = collect($rep['data']['seats'] ?? [])->filter(fn ($s) => !empty($s['seatMaps']))->values()->all();
        if (empty($rep['success']) || (!$baggage && !$seats)) {
            return response('', 204)->header('X-Ancillary-Status', (string) ($rep['data']['code'] ?? 'none'));
        }
        $search = session('flight_search', []);
        return response()->view('flight.ancillary', [
            'baggage'  => $baggage,
            'seats'    => $seats,
            'adults'   => (int) ($search['adults'] ?? $bd['adults'] ?? 1),
            'children' => (int) ($search['children'] ?? $bd['children'] ?? 0),
        ])->header('Cache-Control', 'no-store');
    }

    /**
     * Seats / bags chosen on the booking page (anc_seat[p][seg], anc_bag[p][journey] = tokens
     * from ancillaryOptions) → validated list + total in the booking currency.
     */
    protected function chosenAncillaries(Request $request, string $currency, int $paxWithSeat): array
    {
        $out = [];
        $total = 0.0;
        $usedSeats = [];
        foreach (['seat' => 'anc_seat', 'baggage' => 'anc_bag'] as $kind => $field) {
            foreach ((array) $request->input($field, []) as $pax => $list) {
                $pax = (int) $pax;
                if ($pax < 1 || $pax > $paxWithSeat) continue;
                foreach ((array) $list as $slot => $token) {
                    if (!is_string($token) || $token === '') continue;
                    try {
                        $opt = json_decode(decrypt($token), true);
                    } catch (\Throwable $e) {
                        continue;
                    }
                    if (($opt['kind'] ?? '') !== $kind || empty($opt['item']['ancillaryKey'])) continue;
                    if ($kind === 'seat') {
                        $seatId = ($opt['slot'] ?? '') . '|' . $opt['item']['ancillaryKey'];
                        if (isset($usedSeats[$seatId])) continue; // one traveller per seat
                        $usedSeats[$seatId] = true;
                    }
                    $price = (float) ($opt['price'] ?? 0);
                    $from = strtoupper((string) ($opt['currency'] ?? $currency)) ?: $currency;
                    $inBooking = $from !== $currency ? (float) convertCurrency($price, $from, $currency) : $price;
                    $total += $inBooking;
                    $out[] = [
                        'kind' => $kind, 'passenger' => $pax, 'label' => $opt['label'] ?? '',
                        'price' => number_format($price, 2, '.', ''), 'currency' => $from, 'price_in_booking' => number_format($inBooking, 2, '.', ''),
                        'item' => $opt['item'],
                    ];
                }
            }
        }
        return [$out, round($total, 2)];
    }

    public function datePrice(Request $request)
    {
        $v = $request->validate([
            'origin' => 'required|alpha|size:3', 'destination' => 'required|alpha|size:3',
            'trip' => 'required|in:oneway,round', 'class' => 'required|string|max:20',
            'date' => 'required|date_format:d-m-Y', 'return_date' => 'nullable|date_format:d-m-Y',
            'adults' => 'required|integer|min:1|max:9', 'children' => 'nullable|integer|min:0|max:9', 'infants' => 'nullable|integer|min:0|max:9',
        ]);
        $date = \Carbon\Carbon::createFromFormat('d-m-Y', $v['date'])->startOfDay();
        if ($date->lt(\Carbon\Carbon::today()) || $date->gt(\Carbon\Carbon::today()->addYear())) {
            return response()->json(['price' => null]);
        }
        $isB2B = auth()->check() && auth()->user()->isAgent();
        $currency = activeCurrency();
        // live every time (nothing stored)
        $min = (function () use ($v, $isB2B, $currency) {
            $creds = TravelPartner::where('status', 'active')->where('supplier_type', 'flight')->get();
            if ($creds->isEmpty()) return null;
            $flights = $this->supplierFlights($creds, [
                'origin' => strtolower($v['origin']), 'destination' => strtolower($v['destination']), 'trip' => $v['trip'], 'class' => $v['class'],
                'departure_date' => $v['date'], 'return_date' => $v['trip'] === 'round' ? ($v['return_date'] ?? '') : '',
                'adults' => (int) $v['adults'], 'children' => (int) ($v['children'] ?? 0), 'infants' => (int) ($v['infants'] ?? 0),
            ], $currency, $isB2B);
            $to = $currency->currency_name;
            return $flights->map(function ($f) use ($to) {
                $seg = $f['segments'][0][0] ?? null;
                if (!$seg || !isset($seg['price'])) return null;
                $amount = (float) str_replace(',', '', (string) $seg['price']);
                $from = $seg['currency'] ?? $to;
                return $from === $to ? $amount : convertCurrency($amount, $from, $to);
            })->filter(fn ($x) => $x !== null && $x > 0)->min();
        })();

        if ($min !== null && $isB2B) {
            $min += auth()->user()->agentMarkupIn($currency->currency_name); // same as the results page
        }

        return response()->json([
            'price'    => $min !== null ? round($min, 2) : null,
            'currency' => $currency->currency_name,
            'label'    => $min !== null ? number_format($min, 0) : null,
        ]);
    }

    /**
     * Direct cURL call to a supplier's flight search endpoint.
     * Returns decoded JSON array, or null on failure.
     */
    /**
     * Direct cURL call to a supplier's flight search endpoint.
     * Returns decoded JSON array, or null on failure.
     */
    private function call_api_curl($url, $payload)
    {
        $curl = curl_init();

        curl_setopt_array($curl, [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_ENCODING => '',
            CURLOPT_MAXREDIRS => 10,
            CURLOPT_TIMEOUT => 60,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
            CURLOPT_CUSTOMREQUEST => 'POST',
            CURLOPT_POSTFIELDS => $payload, // array, NOT json_encode
            CURLOPT_SSL_VERIFYPEER => true,
        ]);

        $response  = curl_exec($curl);
        $http_code = curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $error     = curl_error($curl);

        curl_close($curl);

        if ($error || $http_code < 200 || $http_code >= 300 || !$response) {
            return null;
        }

        return json_decode($response, true);
    }

    /**
     * Normalize and clean parameters from URL
     *
     * @param mixed ...$params
     * @return array
     */

    private function normalize_parameters($origin, $destination, $trip, $flight_type, $departure_date, $returndate, $adults, $child, $infant): array
{
    // Clean parameters
    $origin = urldecode(trim($origin));
    $destination = urldecode(trim($destination));
    $trip = strtolower(trim($trip));
    $flight_type = strtolower(trim($flight_type));

    //  Convert departure date to Y-m-d
    $departure_date = $this->toYmdFormat($departure_date);

    //  Convert return date only if round trip
    if ($trip === 'oneway' || empty($returndate)) {
        $return_date = null;
    } else {
        $return_date = $this->toYmdFormat($returndate);
    }

    // Passenger counts
    $adult = (int) ($adults ?: 1);
    $child = (int) ($child ?: 0);
    $infant = (int) ($infant ?: 0);

    return [
        'origin' => $origin,
        'destination' => $destination,
        'trip_type' => $trip,
        'flight_type' => $flight_type,
        'departure_date' => $departure_date,
        'return_date' => $return_date,
        'adults' => $adult,
        'children' => $child,
        'infants' => $infant,
    ];
}


private function toYmdFormat($date)
{
    if (empty($date)) {
        return null;
    }

    try {
        $parsed = new \DateTime($date);
        return $parsed->format('Y-m-d'); // Force Y-m-d format
    } catch (\Exception $e) {
        return null; // Invalid date → null
    }
}


    /**
     * Validate search parameters
     *
     * @param array $params
     * @return \Illuminate\Validation\Validator
     */
    private function validate_parameters(array $params)
    {
        $rules = [
            'origin' => 'required|string|min:3|max:100',
            'destination' => 'required|string|min:3|max:100|different:origin',
            'trip_type' => 'required|in:oneway,round',
            'flight_type' => 'required|in:economy,premium_economy,business,first',
            'departure_date' => 'required|date_format:Y-m-d|after_or_equal:today',
            'return_date' => 'nullable|date_format:Y-m-d|after:departure_date',
            'adults' => 'required|integer|min:1|max:9',
            'children' => 'integer|min:0|max:9',
            'infants' => 'integer|min:0|max:9',
        ];

        $messages = [
            'origin.required' => 'Origin is required',
            'destination.required' => 'Destination is required',
            'destination.different' => 'Destination must be different from origin',
            'trip_type.in' => 'Trip type must be oneway or round',
            'flight_type.in' => 'Flight type must be economy, business, or first',
            'departure_date.required' => 'Departure date is required',
            'departure_date.date_format' => 'Departure date must be in Y-m-d format',
            'departure_date.after_or_equal' => 'Departure date cannot be in the past',
            'return_date.date_format' => 'Return date must be in Y-m-d format',
            'return_date.after' => 'Return date must be after departure date',
            'adults.min' => 'At least 1 adult passenger is required',
            'adults.max' => 'Maximum 9 adult passengers allowed',
            'children.max' => 'Maximum 9 child passengers allowed',
            'infants.max' => 'Maximum 9 infant passengers allowed',
        ];

        $validator = Validator::make($params, $rules, $messages);

        // Add custom validation
        $validator->after(function ($validator) use ($params) {
            $this->show_message($validator, $params);
        });

        return $validator;
    }

    /**
     * Add custom validation rules
     *
     * @param \Illuminate\Validation\Validator $validator
     * @param array $params
     */
    private function show_message($validator, array $params): void
    {
        // Infants cannot exceed adults
        if ($params['infants'] > $params['adults']) {
            $validator->errors()->add('infants', 'Number of infants cannot exceed number of adults');
        }

        // Total passengers limit
        $total_passengers = $params['adults'] + $params['children'] + $params['infants'];
        if ($total_passengers > 9) {
            $validator->errors()->add('passengers', 'Total passengers cannot exceed 9');
        }

        // Return date validation for return trips
        if ($params['trip_type'] === 'round' && empty($params['return_date'])) {
            $validator->errors()->add('return_date', 'Return date is required for return trips');
        }

        // Validate airport codes (if needed)
        if (!$this->valid_airport_code($params['origin'])) {
            $validator->errors()->add('origin', 'Invalid origin airport code');
        }

        if (!$this->valid_airport_code($params['destination'])) {
            $validator->errors()->add('destination', 'Invalid destination airport code');
        }
    }

    /**
     * Validate airport code format (basic validation)
     *
     * @param string $code
     * @return bool
     */
    private function valid_airport_code(string $code): bool
    {
        // Basic validation - 3 letter IATA code or city name
        return strlen($code) >= 3 && strlen($code) <= 50 && preg_match('/^[a-zA-Z\s]+$/', $code);
    }

    /**
     * Prepare session data
     *
     * @param array $params
     * @return array
     */
    private function prepare_session_data(array $params): array
    {
        $totalPassengers = $params['adults'] + $params['children'] + $params['infants'];

        return [
            'origin' => strtoupper((string) $params['origin']),
            'destination' => strtoupper((string) $params['destination']),
            'origin_name' => $this->get_airport_name($params['origin']),
            'destination_name' => $this->get_airport_name($params['destination']),
            'trip_type' => $params['trip_type'],
            'flight_type' => $params['flight_type'],
            'departure_date' => $params['departure_date'],
            'return_date' => $params['return_date'],
            'adults' => $params['adults'],
            'children' => $params['children'],
            'infants' => $params['infants'],
            'passenger_count' => $totalPassengers,
            'search_timestamp' => now()->toDateTimeString(),
        ];
    }

    /**
     * Get airport name from code (placeholder - implement as needed)
     *
     * @param string $code
     * @return string
     */
    private function get_airport_name(string $code): string
    {
        $flights_airports = DB::table("flights_airports")->where("code", $code)->get();
        return $flights_airports[0]->city;
    }

    /**
     * Show flight search error page
     *
     * @param string $error_type
     * @param array $data
     * @return \Illuminate\Http\Response
     */
    public function show_error($error_type = 'general', $data = [])
    {
        $errorData = $this->get_error_data($error_type, $data);
        return view('error', $errorData);
    }

    /**
     * Get error data based on error type
     *
     * @param string $error_type
     * @param array $data
     * @return array
     */
    private function get_error_data($error_type, $data = []): array
    {
        $errorConfigs = [
            'validation' => [
                'error_code' => 'VALIDATION_ERROR',
                'error_title' => 'Invalid Search Parameters',
                'error_message' => 'Please check your search parameters and try again.',
                'error_details' => 'One or more search parameters are invalid or missing.'
            ],
            'general' => [
                'error_code' => 'FLIGHT_SEARCH_ERROR',
                'error_title' => 'Flight Search Error',
                'error_message' => 'We encountered an issue while processing your flight search.',
                'error_details' => 'Please try again or contact support if the problem persists.'
            ],
            'not_found' => [
                'error_code' => 'NO_FLIGHTS_FOUND',
                'error_title' => 'No Flights Found',
                'error_message' => 'We couldnt find any flights matching your search criteria.',
                'error_details' => 'Try adjusting your search parameters like dates, destinations, or passenger count.'
            ],
            'api_error' => [
                'error_code' => 'API_CONNECTION_ERROR',
                'error_title' => 'Service Unavailable',
                'error_message' => 'Our flight search service is temporarily unavailable.',
                'error_details' => 'Please try again in a few minutes or contact support.'
            ],
            'timeout' => [
                'error_code' => 'SEARCH_TIMEOUT',
                'error_title' => 'Search Timeout',
                'error_message' => 'Your search request timed out.',
                'error_details' => 'Please try again with a more specific search or contact support.'
            ]
        ];

        $config = $errorConfigs[$error_type] ?? $errorConfigs['general'];

        // Merge with provided data
        return array_merge($config, $data);
    }


    /**
     * Display the booking page with decrypted route and booking data.
     *
     * This method securely decrypts and decodes the 'routes' and 'booking_data'
     * parameters passed via the request. It also includes error handling to
     * gracefully manage decryption failures or invalid data.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\View\View|\Illuminate\Http\Response
     */

    public function booking(Request $request)
    {
        try {
            $encrypted_routes = $request->input('routes');
            $encrypted_booking_data = $request->input('booking_data');

            $payment_gateways = PaymentGateways::all()->where('status', '1');
            $route = json_decode(decrypt($encrypted_routes));
            $booking_data = json_decode(decrypt($encrypted_booking_data), true);

            // AQC: confirm the offer live (pricing API) before the customer fills in the form,
            // and continue with the offer the API returns — nothing is reused from earlier.
            $supplier = $route->segments[0][0]->supplier ?? '';
            if (FlightBooking::supportsReserve($supplier) && is_array($booking_data)) {
                $api_cred = TravelPartner::where('status', 'active')->where('supplier_type', 'flight')->get()
                    ->first(fn ($p) => $p->apiSlug() === 'amadeus_quick_connect');
                if ($api_cred) {
                    try {
                        $rep = Http::withHeaders(['Accept' => 'application/json'])->timeout(60)
                            ->post(url('/') . '/api/' . $api_cred->apiSlug() . '/flight_price', $this->supplierCredentials($api_cred) + ['flight_offers' => [$booking_data]])
                            ->json() ?? [];
                    } catch (\Throwable $e) {
                        $rep = ['success' => false, 'message' => $e->getMessage()];
                    }
                    $priced = $rep['data']['data']['flightOffers'][0] ?? null;
                    if (empty($rep['success']) || !$priced) {
                        $err = $rep['data']['errors'][0]['detail'] ?? $rep['message'] ?? '';
                        return $this->show_error('general', [
                            'error_details' => 'This fare is no longer available with the airline' . ($err ? ' (' . $err . ')' : '') . '. Please go back, search again and choose another flight.',
                        ]);
                    }
                    $booking_data = $priced;
                }
            }

            // PKFARE: PrecisePricing confirms the fare live; the checkout then shows and charges
            // the priced total (it can differ from the search price).
            if ($supplier === 'pkfare' && is_array($booking_data)) {
                $api_cred = TravelPartner::where('status', 'active')->where('supplier_type', 'flight')->get()
                    ->first(fn ($p) => $p->apiSlug() === 'pkfare');
                try {
                    $rep = $api_cred ? (Http::withHeaders(['Accept' => 'application/json'])->timeout(70)
                        ->post(url('/') . '/api/pkfare/flight_price', $this->supplierCredentials($api_cred) + ['booking_data' => json_encode($booking_data)])
                        ->json() ?? []) : ['message' => 'PKFARE is not active.'];
                } catch (\Throwable $e) {
                    $rep = ['success' => false, 'message' => $e->getMessage()];
                }
                if (empty($rep['success']) || empty($rep['data']['priced'])) {
                    return $this->show_error('general', [
                        'error_details' => 'This fare is no longer available with the airline' . (!empty($rep['message']) ? ' (' . $rep['message'] . ')' : '') . '. Please go back, search again and choose another flight.',
                    ]);
                }
                $booking_data = $rep['data'];
                foreach ($route->segments as $leg) {
                    foreach ($leg as $seg) {
                        $seg->price = $booking_data['amount'];
                        $seg->currency = $booking_data['currency'] ?? $seg->currency;
                    }
                }
            }

            $countries = Location::select('country', 'country_code')->distinct()->orderBy('country', 'asc')->get();

            $agentWallet = auth()->check() && auth()->user()->isAgent() ? auth()->user()->wallet : null;

            // Shown converted into the site's active currency (same pattern
            // as the agent's own wallet pages), not the wallet's own PKR/SAR/etc.
            $walletDisplayCurrency = null;
            $walletDisplayBalance  = null;
            if ($agentWallet) {
                $activeCurrency        = activeCurrency();
                $walletDisplayCurrency = $activeCurrency->currency_name ?? walletCurrency($agentWallet);
                $walletDisplayBalance  = $activeCurrency
                    ? convertCurrency($agentWallet->balance, walletCurrency($agentWallet), $walletDisplayCurrency)
                    : $agentWallet->balance;
            }

            return view('flight.booking', [
                'routes' => $route,
                'booking_data' => $booking_data,
                'payment' => $payment_gateways,
                'countries' => $countries,
                'session_data' => session('flight_search'),
                'agentWallet' => $agentWallet,
                'walletDisplayCurrency' => $walletDisplayCurrency,
                'walletDisplayBalance' => $walletDisplayBalance,
            ]);
        } catch (\Exception $e) {
            return $this->show_error('decryption_or_other_error', [
                'error_details' => $e->getMessage(),
            ]);
        }
    }


    /**
     * Handle the flight booking process with decrypted data and save it to the database.
     *
     * This method decrypts the input payloads, structures user and guest data,
     * and creates a new booking record. On success, redirects to the invoice page.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\RedirectResponse|\Illuminate\Http\Response
     */
    public function flight_booking(Request $request)
    {

        // ===============================
        // Decrypt & Decode Booking Inputs
        // ===============================
        $bookingPayload = json_decode(decrypt($request->input('booking_data')), true);
        $flightSegment  = json_decode(decrypt($request->input('flight_segment')), true);
        $currency       = decrypt($request->input('currency'));
        $price          = decrypt($request->input('price'));
        $partnerName    = decrypt($request->input('partner_name'));
        $payment        = $request->input('accept_payment');
        $reserve        = $request->boolean('reserve') && FlightBooking::supportsReserve($partnerName) && auth()->check() && auth()->user()->isAgent(); // "Reserve" (AQC, B2B only): PNR now, pay later

        $get_traveller = session('flight_search');

        // PKFARE seats / paid bags chosen on the booking page: checked from their tokens,
        // added to the amount paid and sent with the supplier booking (booking_data).
        if ($partnerName === 'pkfare' && is_array($bookingPayload)) {
            [$ancSel, $ancTotal] = $this->chosenAncillaries($request, (string) $currency, (int) ($get_traveller['adults'] ?? 0) + (int) ($get_traveller['children'] ?? 0));
            if ($ancSel) {
                $bookingPayload['ancillary_selection'] = $ancSel;
                $bookingPayload['ancillary_total'] = number_format($ancTotal, 2, '.', '');
                $bookingPayload['ancillary_currency'] = $currency;
                $price = number_format((float) str_replace(',', '', (string) $price) + $ancTotal, 2, '.', '');
            }
        }

        // ====================
        // Capture User Details
        // ====================
        // An agent books on their own account — the "Personal Information"
        // form section is hidden for them (see flight.booking view), so their
        // contact details are taken from their own profile instead of the
        // request, rather than requiring them to re-type it on every booking.
        $authUserForContact = auth()->user();
        if ($authUserForContact && $authUserForContact->isAgent()) {
            $user = (object) [
                'first_name'   => $authUserForContact->first_name,
                'last_name'    => $authUserForContact->last_name,
                'user_email'   => $authUserForContact->email,
                'user_phone'   => preg_replace('/\D/', '', (string) $authUserForContact->phone),
                'user_address' => $authUserForContact->address,
            ];
        } else {
            $user = (object) [
                'first_name'   => $request->input('user.first_name'),
                'last_name'    => $request->input('user.last_name'),
                'user_email'   => $request->input('user.email'),
                'user_phone'   => preg_replace('/\D/', '', (string) $request->input('user.phone')),
                'user_address' => $request->input('user.address'),
            ];
        }

        // =============================
        // Capture Guest Traveler Detail
        // =============================
        $guestData = [];

        for ($i = 1; $i <= $get_traveller['adults']; $i++) {
            $guestData[] = (object) [
                'traveller_type'          => $request->input("traveller_type_$i"),
                'title'                   => $request->input("title_$i"),
                'first_name'              => $request->input("first_name_$i"),
                'last_name'               => $request->input("last_name_$i"),
                'nationality'             => $request->input("nationality_$i"),
                'dob_day'                 => $request->input("dob_day_$i"),
                'dob_month'               => $request->input("dob_month_$i"),
                'dob_year'                => $request->input("dob_year_$i"),
                'passport'                => $request->input("passport_$i"),
                'passport_day_expiry'     => $request->input("passport_day_expiry_$i"),
                'passport_month_expiry'   => $request->input("passport_month_expiry_$i"),
                'passport_year_expiry'    => $request->input("passport_year_expiry_$i"),
                'passport_issuance_day'   => $request->input("passport_issuance_day_$i"),
                'passport_issuance_month' => $request->input("passport_issuance_month_$i"),
                'passport_issuance_year'  => $request->input("passport_issuance_year_$i"),
                'gender'                  => $request->input("gender_$i"),
                'email'                   => $request->input("email_$i"),
                'phone'                   => preg_replace('/\D/', '', $request->input("phone_$i")),
            ];
        }

        for ($i = 1; $i <= $get_traveller['children']; $i++) {
            $guestData[] = (object) [
                'traveller_type'          => $request->input("children_traveller_type_$i"),
                'title'                   => $request->input("children_title_$i"),
                'first_name'              => $request->input("children_first_name_$i"),
                'last_name'               => $request->input("children_last_name_$i"),
                'dob_day'                 => $request->input("children_dob_day_$i"),
                'dob_month'               => $request->input("children_dob_month_$i"),
                'dob_year'                => $request->input("children_dob_year_$i"),
                'gender'                  => $request->input("children_gender_$i"),
                'email'                   => $request->input("children_email_$i"),
                'phone'                   => $request->input("children_phone_$i"),
                'passport'                => $request->input("children_passport_$i"),
                'passport_day_expiry'     => $request->input("children_passport_day_expiry_$i"),
                'passport_month_expiry'   => $request->input("children_passport_month_expiry_$i"),
                'passport_year_expiry'    => $request->input("children_passport_year_expiry_$i"),
                'passport_issuance_day'   => $request->input("children_passport_issuance_day_$i"),
                'passport_issuance_month' => $request->input("children_passport_issuance_month_$i"),
                'passport_issuance_year'  => $request->input("children_passport_issuance_year_$i"),
                'nationality'             => $request->input("children_nationality_$i") ?: $request->input("nchildren_ationality_$i"),
            ];
        }

        for ($i = 1; $i <= $get_traveller['infants']; $i++) {
            $guestData[] = (object) [
                'traveller_type'          => $request->input("infant_traveller_type_$i"),
                'title'                   => $request->input("infant_title_$i"),
                'first_name'              => $request->input("infant_first_name_$i"),
                'last_name'               => $request->input("infant_last_name_$i"),
                'dob_day'                 => $request->input("infant_dob_day_$i"),
                'dob_month'               => $request->input("infant_dob_month_$i"),
                'dob_year'                => $request->input("infant_dob_year_$i"),
                'gender'                  => $request->input("infant_gender_$i"),
                'email'                   => $request->input("infant_email_$i"),
                'phone'                   => $request->input("infant_phone_$i"),
            ];
        }

        $guest = json_encode($guestData);

        // ============================
        // Save Booking to the Database
        // ============================
        $userId    = null;
        $agentId   = null;
        $bookedVia = 'guest';
        if (auth()->check()) {
            $authUser = auth()->user();
            if ($authUser->isAgent()) {
                $agentId   = $authUser->id;
                $bookedVia = 'agent';
            } elseif ($authUser->isCustomer()) {
                $userId    = $authUser->id;
                $bookedVia = 'user';
            }
        }

        // Wallet payment validation — the wallet keeps its own balance in its
        // own currency (PKR/SAR/etc, see AgentWallet), which rarely matches
        // the booking's currency, so both sides must be converted onto the
        // same currency before comparing or debiting. Comparing the raw
        // numbers directly (the old behavior) could pass or fail based on
        // which currencies happened to be involved, not actual affordability.
        $agentWallet = null;
        $walletDebitAmount = null;
        if ($payment === 'agent_wallet' && !$reserve) {
            if (!$agentId) {
                return back()->withInput()->with('error', 'Wallet payment is only available for agents.');
            }
            $bookingAmount = (float) str_replace(',', '', $price);
            $agentWallet   = AgentWallet::where('agent_id', $agentId)->first();
            $walletCurrency = walletCurrency($agentWallet);

            $bookingAmountInWalletCurrency = $walletCurrency !== $currency
                ? convertCurrency($bookingAmount, $currency, $walletCurrency)
                : $bookingAmount;

            if (!$agentWallet || !$agentWallet->hasSufficientBalance($bookingAmountInWalletCurrency)) {
                $activeCurrency  = activeCurrency();
                $displayCurrency = $activeCurrency->currency_name ?? $walletCurrency;
                $availableDisplay = $agentWallet
                    ? number_format(convertCurrency($agentWallet->balance, $walletCurrency, $displayCurrency), 2)
                    : '0.00';
                return back()->withInput()->with('error', "Insufficient wallet balance. Available: {$displayCurrency} {$availableDisplay}. Please top up your wallet first.");
            }

            $walletDebitAmount = $bookingAmountInWalletCurrency;
        }

        $booking_payload = [
            'booking_code_ref'         => date('YmdHis'),
            'booking_status_flag'      => 'pending',
            'booking_fare_base'        => str_replace(",", "", $price),
            'agent_fee'                => $agentId ? auth()->user()->agentMarkupIn($currency) : null,
            'booking_adult_count'      => $get_traveller['adults'],
            'booking_child_count'      => $get_traveller['children'],
            'booking_infant_count'     => $get_traveller['infants'],
            'booking_currency_origin'  => $currency,
            'booking_payment_state'    => 'unpaid',
            'booking_data'             => json_encode($bookingPayload),
            'booking_supplier_name'    => $partnerName,
            'booking_user_data'        => json_encode($user),
            'booking_guest'            => $guest,
            'booking_nationality_code' => $request->input('p_nationality') ?? "US",
            'booking_flight_segment'   => json_encode($flightSegment),
            'booking_payment_gateway'  => $payment,
            'agent_id'                 => $agentId,
            'user_id'                  => $userId,
            'booked_via'               => $bookedVia,
        ];

        $booking = FlightBooking::create($booking_payload);

        // =====================
        // Redirect or Show Error
        // =====================
        if ($booking) {
            // Debit agent wallet if selected
            if ($payment === 'agent_wallet' && $agentId && !$reserve) {
                $agentWallet = $agentWallet ?? AgentWallet::where('agent_id', $agentId)->first();
                $agentWallet->debit(
                    amount:      $walletDebitAmount ?? (float) str_replace(',', '', $price),
                    note:        'Flight booking #' . $booking->booking_code_ref,
                    performedBy: $agentId,
                    bookingType: 'flight',
                    bookingId:   $booking->id,
                    reference:   $booking->booking_code_ref,
                );
                $booking->update(['booking_payment_state' => 'paid']);
            }

            $invoice_url = route('flight.invoice', ['booking_ref' => $booking->booking_code_ref]);

            try {

                $customerEmail = $user->user_email;

                if (!empty($customerEmail)) {


                    $senderEmail  = getSetting('sender_email', 'email', 'noreply@travelbookingpanel.com');
                    $senderName   = getSetting('sender_name', 'email', 'Travel Booking Panel');
                    $businessName = getSetting('business_name', 'main', 'Travel Booking Panel');

                    $invoiceUrl = route('flight.invoice', [
                        'booking_ref' => $booking->booking_code_ref
                    ]);

                    MailService::send([
                        'from'    => "{$senderName} <{$senderEmail}>",
                        'to'      => [$customerEmail],
                        'subject' => "Your Flight Booking Invoice - {$booking->booking_code_ref}",
                        'html'    => $this->getInvoiceEmailHtml(
                            $booking,
                            $businessName,
                            $invoiceUrl
                        ),
                    ]);

                    \Log::info('Invoice email sent on booking creation', [
                        'email' => $customerEmail,
                        'booking' => $booking->booking_code_ref
                    ]);
                }

            } catch (\Exception $e) {
                \Log::error('Invoice email failed on booking creation', [
                    'error' => $e->getMessage()
                ]);
            }

            if ($reserve) {
                // create the PNR now (skeleton page → supplier booking → invoice), no payment
                session(['flight_reserve_' . $booking->booking_code_ref => true]);
                return redirect()->route('flight.reserve', ['booking_ref' => $booking->booking_code_ref]);
            }

            return redirect($invoice_url);
        }

        return $this->show_error('booking_failed', [
            'error_details' => 'Unable to save booking to the database.',
        ]);
    }


    /**
     * Display the invoice page for a given booking reference.
     *
     * This method fetches the flight booking using the booking reference.
     * If not found, it returns a custom error response.
     *
     * @param  string  $booking_ref
     * @return \Illuminate\View\View|\Illuminate\Http\Response
     */


    public function invoice($booking_ref)
{
    $booking = FlightBooking::with('agent')->where('booking_code_ref', $booking_ref)->first();

    if (!$booking) {
        return $this->show_error('invoice', [
            'error_details' => 'Please provide a valid invoice URL.',
        ]);
    }

    // PKFARE ticket still being issued → ask the supplier now (live, at most once a minute)
    if ($booking->ticketPending() && $booking->updated_at->lt(now()->subMinute())) {
        $this->syncSupplierTicket($booking);
        $booking->refresh();
    }

    // Pay Now only while the booking can still be paid through its own gateway
    $gateway = strtolower((string) $booking->booking_payment_gateway);
    $canPay = !in_array($booking->booking_status_flag, ['confirmed', 'cancelled'], true)
        && !in_array($booking->booking_payment_state, ['paid', 'refunded'], true)
        && $gateway !== '' && view()->exists("gateways.$gateway");

    // B2B: a reserved booking made with the agent wallet → Issue Ticket pays from the wallet
    $walletIssue = $booking->isReserved() && $gateway === 'agent_wallet'
        && auth()->check() && auth()->user()->isAgent() && (int) $booking->agent_id === (int) auth()->id();

    // Issue Ticket is only possible when the wallet covers the fare (both in the wallet's currency)
    $walletShort = null;
    if ($walletIssue) {
        $wallet = AgentWallet::where('agent_id', auth()->id())->first();
        $walletCurrency = walletCurrency($wallet);
        $fareCurrency = $booking->booking_currency_origin ?: 'USD';
        $fare = (float) str_replace(',', '', (string) $booking->booking_fare_base);
        $need = $walletCurrency !== $fareCurrency ? convertCurrency($fare, $fareCurrency, $walletCurrency) : $fare;
        if (!$wallet || !$wallet->hasSufficientBalance($need)) {
            $show = activeCurrency()->currency_name ?? $walletCurrency;
            $walletShort = [
                'currency' => $show,
                'balance'  => $wallet ? convertCurrency((float) $wallet->balance, $walletCurrency, $show) : 0,
                'required' => convertCurrency($fare, $fareCurrency, $show),
            ];
        }
    }

    return view('flight.invoice', compact('booking', 'canPay', 'walletIssue', 'walletShort'));
}

/**
 * Printable e-ticket / itinerary (A4), branded with the booking agent's
 * agency when an agent made the booking. Same access as the invoice
 * (anyone with the booking reference). ?print=1 opens the print dialog.
 */
public function ticket($booking_ref)
{
    $booking = FlightBooking::with('agent')->where('booking_code_ref', $booking_ref)->first();

    if (!$booking) {
        return $this->show_error('invoice', [
            'error_details' => 'Please provide a valid ticket URL.',
        ]);
    }
    // AQC: the e-ticket exists only after it is issued → until then show the invoice
    if (!$booking->ticketAvailable()) {
        return redirect()->route('flight.invoice', $booking->booking_code_ref);
    }

    return view('flight.ticket', compact('booking'));
}


    /**
     * Send invoice email to customer
     *
     * @param  string  $booking_ref
     * @return \Illuminate\Http\JsonResponse
     */

    public function sendInvoiceEmail($booking_ref)
    {
        try {
            $booking = FlightBooking::where('booking_code_ref', $booking_ref)->first();

            if (!$booking) {
                return response()->json([
                    'success' => false,
                    'message' => 'Booking not found.'
                ], 404);
            }

            $customerEmail = $booking->customer_email;

            if (empty($customerEmail) || $customerEmail === 'N/A') {
                return response()->json([
                    'success' => false,
                    'message' => 'Customer email not found.'
                ], 400);
            }



            $senderEmail = getSetting('sender_email', 'email', 'noreply@travelbookingpanel.com');
            $senderName  = getSetting('sender_name', 'email', 'Travel Booking Panel');
            $businessName = getSetting('business_name', 'main', 'Travel Booking Panel');

            $invoiceUrl = route('flight.invoice', [
                'booking_ref' => $booking->booking_code_ref
            ]);

            $result = MailService::send([
                'from'    => "{$senderName} <{$senderEmail}>",
                'to'      => [$customerEmail],
                'subject' => "Your Flight Booking Invoice - {$booking->booking_code_ref}",
                'html'    => $this->getInvoiceEmailHtml($booking, $businessName, $invoiceUrl),
            ]);

            \Log::info('Invoice email sent via Resend', [
                'email' => $customerEmail,
                'id' => $result['id'] ?? null
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Invoice email sent successfully.'
            ]);

        } catch (\Exception $e) {
            \Log::error('Invoice email failed', [
                'error' => $e->getMessage()
            ]);

            return response()->json([
                'success' => false,
                'message' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get the HTML content for invoice email
     */

    private function getInvoiceEmailHtml($booking, $businessName, $invoiceUrl)
{

    $businessLogo    = getSettingImage('business_logo_white', 'branding');
    $businessAddress = getSetting('business_address', 'contact', '');
    $contactPhone    = getSetting('contact_phone', 'contact', '+92 21 1234 5678');
    $contactEmail    = getSetting('contact_email', 'contact', 'support@travelbookingpanel.com');

    $customerName = $booking->customer_name;
    $firstName = explode(' ', $customerName)[0] ?? 'Customer';

    return '
    <!DOCTYPE html>
    <html>
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>' . t('invoice_email_template.title') . '</title>
    </head>
    <body style="margin:0;padding:0;font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,Arial,sans-serif;background:#f8f9fa;line-height:1.6;">

    <div style="max-width:600px;margin:0 auto;background:#fff;box-shadow:0 10px 30px rgba(0,0,0,.1);">

        <div style="background:linear-gradient(135deg,#0077BE,#005a8d);color:#fff;padding:40px 30px;text-align:center;">
            ' . ($businessLogo ? '<img src="'.$businessLogo.'" style="max-height:60px;margin-bottom:20px;">' : '') . '
            <h1 style="margin:0;font-size:32px;">' . t('invoice_email_template.title') . '</h1>
            <p style="margin-top:10px;">
                ' . t('invoice_email_template.booking_reference') . ':
                ' . htmlspecialchars($booking->booking_code_ref) . '
            </p>
        </div>

        <div style="padding:40px 30px;">

            <p>' . t('invoice_email_template.dear'). htmlspecialchars($firstName) . '</p>

            <p>' . t('invoice_email_template.intro'). htmlspecialchars($businessName) . '</p>

            <p>' . t('invoice_email_template.invoice_instruction') . '</p>

            <div style="text-align:center;margin:30px 0;">
                <a href="'.$invoiceUrl.'" style="background:#0077BE;color:#fff;padding:16px 40px;border-radius:30px;text-decoration:none;font-weight:700;">
                    📄 ' . t('invoice_email_template.view_invoice') . '
                </a>
            </div>

            <div style="background:#f8f9fa;padding:20px;text-align:center;">
                <p><strong>' . t('invoice_email_template.copy_link') . '</strong></p>
                <a href="'.$invoiceUrl.'" style="color:#0077BE;">'.$invoiceUrl.'</a>
            </div>

            <div style="background:#fff3cd;padding:20px;margin:30px 0;">
                <h4>⚠️ ' . t('invoice_email_template.important_title') . '</h4>
                <ul>
                    <li>' . t('invoice_email_template.important_1') . '</li>
                    <li>' . t('invoice_email_template.important_2') . '</li>
                    <li>' . t('invoice_email_template.important_3') . '</li>
                </ul>
            </div>

            <div style="background:#f8f9fa;padding:20px;">
                <h4>📞 ' . t('invoice_email_template.need_help') . '</h4>
                <p>
                    ' . t('invoice_email_template.help_text') . '<br><br>
                    <strong>Email:</strong> '.$contactEmail.'<br>
                    <strong>Phone:</strong> '.$contactPhone.'<br>
                    <strong>' . t('invoice_email_template.support') . '</strong>
                </p>
            </div>

            <p>' . t('invoice_email_template.thank_you'). htmlspecialchars($businessName) . '</p>

            <p>
                ' . t('invoice_email_template.regards') . '<br>
                <strong>' . t('invoice_email_template.team') . htmlspecialchars($businessName) . '</strong>
            </p>
        </div>

        <div style="background:#343a40;color:#fff;padding:25px;text-align:center;">
            <p>' . t('invoice_email_template.trusted_partner') . '</p>
            <p>© '.date('Y').' '.$businessName.'. ' . t('invoice_email_template.rights') . '</p>
        </div>

    </div>
    </body>
    </html>';
}



    /**
     * Show the payment page for a given booking reference and gateway.
     *
     * @param  string  $getway_name
     * @param  string  $booking_ref
     * @return \Illuminate\View\View
     */
    public function payment($getway_name,$booking_ref)
    {
        $rand =date('Ymdhis').rand();
        session(['bookingkey' => $rand]);
        $booking = FlightBooking::where('booking_code_ref', $booking_ref)->first();
        $payment_gatway = PaymentGateways::where('name', $booking->booking_payment_gateway)->first();
        return view("gateways.$getway_name", get_defined_vars());
    }


    /**
     * Handle the successful payment response.
     *
     * This method is called after the payment is completed successfully.
     * You can use it to update the booking/payment status, clear session values,
     * and redirect the user to a confirmation or invoice page.
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function payment_success()
    {
        if (empty(Session::get('bookingkey'))) {
            return abort(404, 'Booking not found');
        }
        $booking = FlightBooking::where('booking_code_ref', request()->get('token'))->first();
        if (!$booking) {
            abort(404, 'Booking not found');
        }

        return $this->confirmWithSupplier($booking, false, request()->get('gateway'));
    }

    /**
     * "Reserve" on the booking page: create the PNR with the airline now, without payment.
     * The booking stays pending + unpaid; the customer can pay later from the invoice.
     */
    public function reserve($booking_ref)
    {
        $booking = FlightBooking::where('booking_code_ref', $booking_ref)->first();
        // only the visitor who just made this booking can trigger its reservation
        if (!$booking || !session('flight_reserve_' . $booking_ref)) {
            abort(404, 'Booking not found');
        }

        return $this->confirmWithSupplier($booking, true);
    }

    /**
     * Book the PNR with the supplier — after payment ($reserve = false) or as a reservation ($reserve = true).
     * First request shows the invoice skeleton (flight.confirming); the page calls back with ?_load=1,
     * which books with the supplier and answers with the invoice URL. Never books the same reference twice.
     */
    protected function confirmWithSupplier(FlightBooking $booking, bool $reserve, ?string $gateway = null)
    {
        $token      = $booking->booking_code_ref;
        $invoiceUrl = route('flight.invoice', ['booking_ref' => $token]);
        $isLoad     = request()->boolean('_load');
        $paid       = !$reserve ? array_filter(['booking_payment_state' => 'paid', 'booking_payment_gateway' => $gateway]) : [];
        $done       = fn () => $isLoad ? response()->json(['redirect' => $invoiceUrl]) : redirect($invoiceUrl);

        $api_cred = $this->flightSupplierFor($booking);
        $canTicket = $api_cred && $this->supplierCanIssueTicket($api_cred);
        $needsPnr = empty($booking->booking_air_pnr);
        $needsTicket = !$reserve && $canTicket && empty($booking->booking_ticket_numbers) && !$booking->ticketPending();

        // Nothing left to do with the supplier (refresh / second request) → never book or ticket twice
        if (!$needsPnr && !$needsTicket) {
            if ($paid && $booking->booking_payment_state !== 'paid') {
                $booking->update($paid + ['booking_status_flag' => 'confirmed']);
            }
            return $done();
        }

        if (!$isLoad) {
            return view('flight.confirming', ['booking' => $booking, 'reserve' => $reserve, 'ticketing' => !$needsPnr]);
        }

        // One supplier call at a time per reference
        $lock = \Illuminate\Support\Facades\Cache::store('file')->lock('flight_book_' . $token, 240);
        if (!$lock->block(230)) {
            return response()->json(['redirect' => $invoiceUrl]);
        }

        try {
            $booking->refresh();
            if (!$api_cred) {
                $booking->update(['booking_response_error' => 'Flight supplier "' . $booking->booking_supplier_name . '" is not active.'] + $paid);
                return response()->json(['redirect' => $invoiceUrl]);
            }

            // 1) PNR (order) with the supplier
            if (empty($booking->booking_air_pnr)) {
                $rep = Http::withHeaders(['Accept' => 'application/json'])->timeout(150)
                    ->post(url('/') . '/api/' . $api_cred->apiSlug() . '/booking', $this->supplierCredentials($api_cred) + [
                        'booking_data' => $booking->booking_data,
                        'guest'        => $booking->booking_guest,
                        'user_data'    => $booking->booking_user_data,
                    ])->json();
                $row = $rep['data'][0] ?? [];
                $booking->update([
                    'booking_air_pnr'        => $row['Prn'] ?? null,
                    'booking_order_id'       => $row['order_id'] ?? ($row['response']['data']['id'] ?? null),
                    'booking_response_json'  => $row['response'] ?? null,
                    'booking_response_error' => $row['response_error'] ?? ($rep['message'] ?? null),
                ]);
            }

            if (!$reserve) {
                $booking->update($paid);
                // 2) Payment taken → issue the ticket(s) for the PNR
                if ($canTicket && !empty($booking->booking_air_pnr) && empty($booking->booking_ticket_numbers) && !$booking->ticketPending()) {
                    $this->issueTickets($booking, $api_cred);
                } elseif (!$canTicket && !empty($booking->booking_air_pnr)) {
                    $booking->update(['booking_status_flag' => 'confirmed']); // supplier without a ticketing call
                }
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Flight supplier booking/ticketing failed', ['ref' => $token, 'reserve' => $reserve, 'error' => $e->getMessage()]);
            $booking->update(['booking_response_error' => $e->getMessage()] + $paid);
        } finally {
            $lock->release();
        }

        return response()->json(['redirect' => $invoiceUrl]);
    }

    /** Active supplier row for a booking ("amadeus_quick_connect" also matches "amadeus_quick_connect_(AQC)"). */
    /**
     * Cancel a reserved (PNR, unpaid, not ticketed) Amadeus Quick Connect booking:
     * DELETE the supplier order, then mark the booking cancelled.
     */
    /**
     * B2B "Issue Ticket" on a reserved booking: debit the agent wallet, then issue the ticket.
     */
    public function walletIssueTicket($booking_ref)
    {
        $booking = FlightBooking::where('booking_code_ref', $booking_ref)->firstOrFail();
        $back = redirect()->route('flight.invoice', ['booking_ref' => $booking_ref]);
        $user = auth()->user();

        if (!$user || !$user->isAgent() || (int) $booking->agent_id !== (int) $user->id) {
            abort(403);
        }
        if (!$booking->isReserved()) {
            return $back->with('error', 'This booking is not a reservation waiting for a ticket.');
        }

        $lock = \Illuminate\Support\Facades\Cache::store('file')->lock('flight_wallet_issue_' . $booking_ref, 60);
        if (!$lock->get()) {
            return $back;
        }
        try {
            $booking->refresh();
            if ($booking->booking_payment_state !== 'paid') {
                $wallet   = AgentWallet::where('agent_id', $user->id)->first();
                $currency = $booking->booking_currency_origin ?: 'USD';
                $amount   = (float) str_replace(',', '', (string) $booking->booking_fare_base);
                $walletCurrency = walletCurrency($wallet);
                $debit = $walletCurrency !== $currency ? convertCurrency($amount, $currency, $walletCurrency) : $amount;

                if (!$wallet || !$wallet->hasSufficientBalance($debit)) {
                    return $back->with('error', 'Insufficient wallet balance to issue this ticket. Please top up your wallet first.');
                }
                $wallet->debit(
                    amount:      $debit,
                    note:        'Flight ticket #' . $booking->booking_code_ref,
                    performedBy: $user->id,
                    bookingType: 'flight',
                    bookingId:   $booking->id,
                    reference:   $booking->booking_code_ref,
                );
                $booking->update(['booking_payment_state' => 'paid', 'booking_payment_gateway' => 'agent_wallet']);
            }
        } finally {
            $lock->release();
        }

        session(['flight_issue_' . $booking_ref => true]);
        return redirect()->route('flight.reservation.issue', ['booking_ref' => $booking_ref]);
    }

    /** Skeleton page + ticket issuance after the wallet payment above. */
    public function issueReserved($booking_ref)
    {
        $booking = FlightBooking::where('booking_code_ref', $booking_ref)->first();
        if (!$booking || !session('flight_issue_' . $booking_ref)) {
            abort(404, 'Booking not found');
        }
        return $this->confirmWithSupplier($booking, false, 'agent_wallet');
    }

    public function cancelReservation($booking_ref)
    {
        $booking = FlightBooking::where('booking_code_ref', $booking_ref)->first();
        if (!$booking) {
            abort(404);
        }
        [$ok, $msg] = $this->cancelSupplierReservation($booking);
        return redirect()->route('flight.invoice', ['booking_ref' => $booking_ref])->with($ok ? 'success' : 'error', $msg);
    }

    /**
     * DELETE the AQC order of a reserved booking and mark it cancelled.
     * Shared by the invoice button and the admin panel. Returns [ok, message].
     */
    public function cancelSupplierReservation(FlightBooking $booking): array
    {
        if (!$booking->canSupplierCancel()) {
            return [false, 'Only a booking that is not ticketed yet can be cancelled.'];
        }
        $api_cred = $this->flightSupplierFor($booking);
        $orderId  = $booking->booking_order_id ?: ($booking->booking_response_json['data']['id'] ?? null);
        if (!$api_cred || !$orderId) {
            return [false, 'This reservation cannot be cancelled online. Please contact support.'];
        }

        try {
            $rep = Http::withHeaders(['Accept' => 'application/json'])->timeout(90)
                ->post(url('/') . '/api/' . $api_cred->apiSlug() . '/cancel_order', $this->supplierCredentials($api_cred) + ['order_id' => $orderId, 'pnr' => $booking->booking_air_pnr])
                ->json() ?? [];
        } catch (\Throwable $e) {
            $rep = ['success' => false, 'message' => $e->getMessage()];
        }

        if (empty($rep['success'])) {
            $err = $rep['data']['errors'][0]['detail'] ?? $rep['data']['errors'][0]['title'] ?? $rep['message'] ?? 'unknown error';
            $booking->update(['booking_response_error' => 'Reservation cancel failed: ' . $err]);
            return [false, 'Cancellation failed: ' . $err];
        }

        $booking->update([
            'booking_status_flag'     => 'cancelled',
            'booking_response_error'  => '',
            'booking_ticket_response' => ['cancel' => $rep, 'cancelled_at' => now()->toDateTimeString()],
        ]);
        return [true, 'Booking (PNR ' . $booking->booking_air_pnr . ') has been cancelled with the airline.'];
    }

    protected function flightSupplierFor(FlightBooking $booking): ?TravelPartner
    {
        $name = strtolower((string) $booking->booking_supplier_name);
        return TravelPartner::where('status', 'active')->where('supplier_type', 'flight')->get()
            ->first(fn ($p) => strtolower($p->company_name) === $name || $p->apiSlug() === $name);
    }

    protected function supplierCredentials(TravelPartner $api_cred): array
    {
        return [
            'api_credential_1' => $api_cred->api_credential_1,
            'api_credential_2' => $api_cred->api_credential_2,
            'api_credential_3' => $api_cred->api_credential_3,
            'api_credential_4' => '',
            'api_credential_5' => '',
            'api_credential_6' => '',
            'env'              => $api_cred->apiEnv(), // development mode → test API, off → live API
        ];
    }

    /** Suppliers whose API has a ticket issuance endpoint (api/{supplier}/issue_ticket). */
    protected function supplierCanIssueTicket(TravelPartner $api_cred): bool
    {
        $uri = 'api/' . $api_cred->apiSlug() . '/issue_ticket';
        return collect(\Illuminate\Support\Facades\Route::getRoutes()->getRoutes())->contains(fn ($r) => $r->uri() === $uri);
    }

    /**
     * Ticket sent to the supplier but numbers not in yet (PKFARE tickets in the background):
     * read the order and save the ticket numbers + airline PNR, or the failure. Used by the
     * invoice page and the flights:sync-tickets command. Returns true when tickets were saved.
     */
    public function syncSupplierTicket(FlightBooking $booking, bool $force = false): bool
    {
        // $force: re-read an already ticketed order too (supplier webhook: reissue / ticket number change)
        if (!$booking->booking_order_id || (!$force && !$booking->ticketPending())) return false;
        $api_cred = $this->flightSupplierFor($booking);
        if (!$api_cred) return false;
        $uri = 'api/' . $api_cred->apiSlug() . '/order_detail';
        if (!collect(\Illuminate\Support\Facades\Route::getRoutes()->getRoutes())->contains(fn ($r) => $r->uri() === $uri)) return false;
        try {
            $rep = Http::withHeaders(['Accept' => 'application/json'])->timeout(60)
                ->post(url('/') . '/' . $uri, $this->supplierCredentials($api_cred) + ['order_id' => $booking->booking_order_id])
                ->json() ?? [];
        } catch (\Throwable $e) {
            return false;
        }
        $order = $rep['data'] ?? [];
        if (!($rep['success'] ?? false)) { $booking->touch(); return false; }

        $names = collect($order['travelers'] ?? [])->mapWithKeys(fn ($t) => [(string) ($t['id'] ?? '') => trim(($t['name']['firstName'] ?? '') . ' ' . ($t['name']['lastName'] ?? ''))]);
        $tickets = collect($order['tickets'] ?? [])->filter(fn ($t) => !empty($t['documentNumber']))->map(fn ($t) => [
            'traveler_id' => (string) ($t['travelerId'] ?? ''),
            'name'        => $names[(string) ($t['travelerId'] ?? '')] ?? null,
            'ticket'      => $t['documentNumber'],
            'type'        => $t['documentType'] ?? 'ETICKET',
            'status'      => $t['documentStatus'] ?? null,
        ])->values()->all();

        $prev = $booking->booking_ticket_response;
        while (is_string($prev)) { $prev = json_decode($prev, true); }
        if ($tickets) {
            $booking->update([
                'booking_ticket_response' => ['issue' => $prev, 'order' => $rep],
                'booking_ticket_numbers'  => $tickets,
                'booking_ticketed_at'     => now(),
                'booking_status_flag'     => 'confirmed',
                'booking_response_error'  => '',
            ]);
            return true;
        }
        if (!empty($order['failed'])) {
            // ticketing ended without a ticket (e.g. cancelled and reimbursed by the supplier)
            $booking->update([
                'booking_ticket_response' => ['issue' => $prev, 'order' => $rep],
                'booking_response_error'  => 'Ticket issuance failed with the supplier (order status: ' . ($order['status'] ?? '?') . '). Please contact support.',
            ]);
            return false;
        }
        $booking->touch(); // still being issued — checked again later
        return false;
    }

    /**
     * Issue ticket(s) for the booking's order and save the response + ticket number per traveller.
     * Marks the booking confirmed once tickets are issued.
     */
    protected function issueTickets(FlightBooking $booking, TravelPartner $api_cred): void
    {
        $orderId = $booking->booking_order_id ?: ($booking->booking_response_json['data']['id'] ?? null);
        if (!$orderId) {
            $booking->update(['booking_response_error' => 'Ticket not issued: the supplier order id is missing.']);
            return;
        }

        // contact for the supplier's payment / reimbursement notices (PKFARE); AQC ignores it
        $user = $booking->booking_user_data;
        while (is_string($user)) { $user = json_decode($user, true); }
        $user = is_array($user) ? $user : [];
        $rep = Http::withHeaders(['Accept' => 'application/json'])->timeout(150)
            ->post(url('/') . '/api/' . $api_cred->apiSlug() . '/issue_ticket', $this->supplierCredentials($api_cred) + array_filter([
                'order_id' => $orderId,
                'pnr'      => $booking->booking_air_pnr,
                'email'    => $user['user_email'] ?? null,
                'name'     => trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? '')) ?: null,
                'phone'    => $user['user_phone'] ?? null,
            ]))
            ->json() ?? [];

        $order   = $rep['data']['data'] ?? $rep['data'] ?? [];

        // PKFARE tickets in the background: paid, numbers not out yet → "being issued", checked again later
        if (($rep['success'] ?? false) && !empty($order['pending'])) {
            $booking->update([
                'booking_order_id'        => $orderId,
                'booking_ticket_response' => $rep,
                'booking_response_error'  => '',
            ]);
            return;
        }
        $names   = collect($order['travelers'] ?? [])->mapWithKeys(fn ($t) => [
            (string) ($t['id'] ?? '') => trim(($t['name']['firstName'] ?? '') . ' ' . ($t['name']['lastName'] ?? '')),
        ]);
        $tickets = collect($order['tickets'] ?? [])
            ->filter(fn ($t) => !empty($t['documentNumber']))
            ->map(fn ($t) => [
                'traveler_id' => (string) ($t['travelerId'] ?? ''),
                'name'        => $names[(string) ($t['travelerId'] ?? '')] ?? null,
                'ticket'      => $t['documentNumber'],
                'type'        => $t['documentType'] ?? 'ETICKET',
                'status'      => $t['documentStatus'] ?? null,
            ])->values()->all();

        $ok = ($rep['success'] ?? false) && $tickets;

        // Office may not ticket this validating carrier → remember it so its fares stop showing in search
        $errText = strtoupper(json_encode($rep['data']['errors'] ?? $rep['message'] ?? ''));
        if (!$ok && str_contains($errText, 'PROHIBITED TICKETING CARRIER')) {
            $resp = $booking->booking_response_json;
            while (is_string($resp)) { $resp = json_decode($resp, true); }
            $offer = $resp['data']['flightOffers'][0] ?? (is_string($booking->booking_data) ? json_decode($booking->booking_data, true) : (array) $booking->booking_data);
            \App\Http\Controllers\API\Flights\AmadeusQuickConnectController::addProhibitedCarrier($offer['validatingAirlineCodes'][0] ?? null);
        }

        $booking->update([
            'booking_order_id'        => $orderId,
            'booking_ticket_response' => $rep,
            'booking_ticket_numbers'  => $tickets ?: null,
            'booking_ticketed_at'     => $ok ? now() : null,
            'booking_status_flag'     => $ok ? 'confirmed' : $booking->booking_status_flag,
            'booking_response_error'  => $ok ? '' : ('Ticket issuance failed: ' . ($rep['message'] ?? 'no ticket returned')
                . (isset($rep['data']['errors'][0]) ? ' — ' . trim(($rep['data']['errors'][0]['title'] ?? '') . ' ' . ($rep['data']['errors'][0]['detail'] ?? '')) : '')),
        ]);
    }

}
