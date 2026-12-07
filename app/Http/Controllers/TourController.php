<?php

namespace App\Http\Controllers;

use App\Models\Tour;
use App\Models\TravelPartner;
use App\Models\TourInclusion;
use App\Models\TourExclusion;
use App\Models\TourPackageType;
use App\Models\Location;
use App\Models\PaymentGateways;
use App\Models\AgentWallet;
use Illuminate\Http\Request;
use Resend\Laravel\Facades\Resend;
use App\Models\Setting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;

class TourController extends Controller
{
    /**
     * Show the tour home page.
     */
    public function index()
    {
        // Fetch featured and popular tours (status=1, featured first, limit to 8)
        // featured / popular list only while the tours Manual supplier is active
        $tours = TravelPartner::featuredEnabled('tours')
            ? Tour::with(['images', 'packageType'])
                ->where('status', '1')
                ->orderBy('featured', 'desc')
                ->limit(8)
                ->get()
            : collect();

        // Get all inclusions and exclusions for mapping
        $allInclusions = TourInclusion::pluck('name', 'id')->toArray();
        $allExclusions = TourExclusion::pluck('name', 'id')->toArray();

        // Transform tours to include inclusion/exclusion names
        $tours->transform(function ($tour) use ($allInclusions, $allExclusions) {
            // Map inclusion IDs to names
            if ($tour->inclusions) {
                $tour->highlights = collect($tour->inclusions)->map(function ($id) use ($allInclusions) {
                    return $allInclusions[$id] ?? null;
                })->filter()->values()->toArray();
            } else {
                $tour->highlights = [];
            }

            // Map exclusion IDs to names
            if ($tour->exclusions) {
                $tour->exclusion_names = collect($tour->exclusions)->map(function ($id) use ($allExclusions) {
                    return $allExclusions[$id] ?? null;
                })->filter()->values()->toArray();
            } else {
                $tour->exclusion_names = [];
            }

            // Get location name
            if ($tour->loaction) {
                $locationData = DB::table('locations')->where('id', $tour->loaction)->first();
                $tour->location_name = $locationData ? $locationData->city : '';
            } else {
                $tour->location_name = '';
            }

            return $tour;
        });

        return view('tour.tour', compact('tours'));
    }

    /**
     * Handle tour search with parameters.
     */
    public function list(Request $request, $location, $type, $startDate, $endDate, $adult, $child)
    {
        // Format dates from dd-mm-yyyy to Y-m-d for database queries
        $formattedStartDate = date('Y-m-d', strtotime($startDate));
        $formattedEndDate = date('Y-m-d', strtotime($endDate));

        // Get location ID from database
        $locationData = DB::table('locations')->where('city', 'like', '%' . $location . '%')->first();
        $locationId = $locationData ? $locationData->id : null;

        // Build query for tour packages (status=1 only, featured first)
        $query = Tour::with(['images', 'packageType'])
            ->where('status', '1')
            ->orderByRaw('CASE WHEN featured = 1 THEN 0 ELSE 1 END');

        // Filter by location if found
        if ($locationId) {
            $query->where('loaction', $locationId);
        }

        // Filter by package type if provided
        if ($type && $type !== 'all') {
            // Check if type is numeric (ID) or string (package name)
            if (is_numeric($type)) {
                // Get package type name from ID
                $packageType = DB::table('tour_package_type')->where('id', $type)->first();
                if ($packageType) {
                    $query->where('packege_type', $packageType->packege_type);
                }
            } else {
                $query->where('packege_type', $type);
            }
        }

        // Sorting
        $sortBy = $request->input('sort_by', 'popular');
        // An explicit sort replaces the default featured-first order; price and
        // rating are stored as strings, so compare them numerically.
        switch ($sortBy) {
            case 'price_low':
                $query->reorder()->orderByRaw('CAST(price AS DECIMAL(14,2)) asc');
                break;
            case 'price_high':
                $query->reorder()->orderByRaw('CAST(price AS DECIMAL(14,2)) desc');
                break;
            case 'duration':
                $query->reorder()->orderBy('days', 'asc');
                break;
            case 'rating':
                $query->reorder()->orderByRaw('CAST(rating AS DECIMAL(4,2)) desc');
                break;
            default:
                // popular - already ordered by featured
                break;
        }



        // Open Date tours: only those bookable on a day of the searched dates; each one
        // keeps its first free date so the card opens the details page on that date
        $pax = max(1, (int) $adult + (int) $child);
        $openDates = [];
        foreach ((clone $query)->reorder()->where('availability_type', 'open')->get() as $open) {
            $openDates[$open->id] = $open->nextOpenDate($formattedStartDate, max($formattedStartDate, $formattedEndDate), $pax);
        }
        $closed = array_keys(array_filter($openDates, fn ($d) => $d === null));
        if ($closed) {
            $query->whereNotIn('id', $closed);
        }

        // Paginate results (20 per page)
        $tours = $query->paginate(20);
        $tours->getCollection()->each(function ($t) use ($openDates) {
            $t->open_date = $openDates[$t->id] ?? null;
        });

        // Get all inclusions and exclusions for mapping
        $allInclusions = TourInclusion::pluck('name', 'id')->toArray();
        $allExclusions = TourExclusion::pluck('name', 'id')->toArray();

        // Location records for this page (the `loaction` column stores a locations.id)
        $tourLocations = DB::table('locations')
            ->whereIn('id', $tours->getCollection()->pluck('loaction')->filter()->unique()->values())
            ->get()->keyBy('id');

        // Transform tours to include inclusion/exclusion names
        $tours->getCollection()->transform(function ($tour) use ($allInclusions, $allExclusions, $tourLocations) {
            $tourLocation = $tourLocations[$tour->loaction] ?? null;
            if ($tourLocation) {
                $tour->location_name = $tourLocation->city;
                $tour->location_country = $tourLocation->country;
            }

            // Map inclusion IDs to names
            if ($tour->inclusions) {
                $tour->highlights = collect($tour->inclusions)->map(function ($id) use ($allInclusions) {
                    return $allInclusions[$id] ?? null;
                })->filter()->values()->toArray();
            } else {
                $tour->highlights = [];
            }

            // Map exclusion IDs to names
            if ($tour->exclusions) {
                $tour->exclusion_names = collect($tour->exclusions)->map(function ($id) use ($allExclusions) {
                    return $allExclusions[$id] ?? null;
                })->filter()->values()->toArray();
            } else {
                $tour->exclusion_names = [];
            }

            // Get location name
            $tour->location = $tour->location_name ?? $tour->loaction;

            return $tour;
        });

        // Get tour type name for session
        $typeName = 'All tour';
        if ($type && $type !== 'all') {
            if (is_numeric($type)) {
                $typeData = DB::table('tour_package_type')->where('id', $type)->first();
                $typeName = $typeData ? $typeData->packege_type : $type;
            } else {
                $typeName = $type;
            }
        }

        // Prepare search parameters
        $searchParams = [
            'location' => $location,
            'location_name' => $locationData ? $locationData->city : ucfirst($location),
            'location_country' => $locationData ? ($locationData->country ?? '') : '',
            'type' => $type,
            'type_name' => $typeName,
            'start_date' => $formattedStartDate,
            'end_date' => $formattedEndDate,
            'adult' => (int) $adult,
            'child' => (int) $child,
            'original_start_date' => $startDate,
            'original_end_date' => $endDate,
        ];

        // Store in session for later use
        session(['tour_search' => $searchParams]);

        return view('tour.list', compact(
            'tours',
            'searchParams',
            'sortBy',
            'locationData'
        ));
    }

    /**
     * Show the tour details page.
     */
    public function details($slug, $location, $type, $startDate, $endDate, $adult, $child)
    {
        // Find tour by slug (name with spaces replaced by dashes)
        $tour = Tour::with(['images', 'packageType'])
            ->where('status', '1')
            ->get()
            ->first(function ($t) use ($slug) {
                return \Str::slug($t->name) === $slug;
            });

        if (!$tour) {
            abort(404);
        }

        // Get all inclusions and exclusions for mapping
        $allInclusions = TourInclusion::pluck('name', 'id')->toArray();
        $allExclusions = TourExclusion::pluck('name', 'id')->toArray();

        // Map inclusion IDs to names
        if ($tour->inclusions) {
            $tour->inclusion_names = collect($tour->inclusions)->map(function ($id) use ($allInclusions) {
                return $allInclusions[$id] ?? null;
            })->filter()->values()->toArray();
        } else {
            $tour->inclusion_names = [];
        }

        // Map exclusion IDs to names
        if ($tour->exclusions) {
            $tour->exclusion_names = collect($tour->exclusions)->map(function ($id) use ($allExclusions) {
                return $allExclusions[$id] ?? null;
            })->filter()->values()->toArray();
        } else {
            $tour->exclusion_names = [];
        }

        // Get location name
        $locationData = DB::table('locations')->where('city', 'like', '%' . $location . '%')->first();

        // The tour's own location (the `loaction` column stores a locations.id)
        $tourLocation = $tour->loaction ? DB::table('locations')->where('id', $tour->loaction)->first() : null;
        $tour->location_name = $tourLocation ? $tourLocation->city : '';
        $tour->location_country = $tourLocation ? $tourLocation->country : '';
        $tour->location_lat = $tourLocation ? $tourLocation->latitude : '';
        $tour->location_lng = $tourLocation ? $tourLocation->longitude : '';

        // Prepare search parameters
        $searchParams = [
            'location' => $location,
            'type' => $type,
            'start_date' => date('Y-m-d', strtotime($startDate)),
            'end_date' => date('Y-m-d', strtotime($endDate)),
            'adult' => (int) $adult,
            'child' => (int) $child,
            'original_start_date' => $startDate,
            'original_end_date' => $endDate,
        ];

        return view('tour.details', [
            'tour' => $tour,
            'searchParams' => $searchParams,
            'locationData' => $locationData,
            'openDate' => $tour->isOpenDate() ? $this->openDateCalendar($tour, $searchParams['start_date']) : null,
        ]);
    }

    /**
     * Calendar settings for an Open Date tour's details page: the bookable
     * range and weekdays, departure times and seats already taken per date.
     */
    private function openDateCalendar(Tour $tour, ?string $wanted): array
    {
        $first = $tour->firstBookableDate();
        $booked = $tour->bookedPerDate();
        $isOpen = fn ($d) => !$tour->openDateError($d, 1, $tour->departureTimes()[0] ?? null);
        // the searched date if it can be booked, else the next bookable date (looked up a year ahead)
        $selected = $wanted && $isOpen($wanted) ? $wanted : null;
        for ($d = $first->copy(), $i = 0; !$selected && $i < 366; $d->addDay(), $i++) {
            if ($isOpen($d->toDateString())) $selected = $d->toDateString();
        }

        return [
            'min'      => $first->toDateString(),
            'max'      => $tour->availability_end_date?->toDateString(),
            'days'     => $tour->weekdays(),
            'times'    => $tour->departureTimes(),
            'capacity' => $tour->daily_capacity,
            'minPax'   => $tour->min_participants,
            'booked'   => $booked,
            'selected' => $selected,
        ];
    }

    /**
     * Show the tour booking page.
     */
    public function booking($slug, $location, $type, $startDate, $endDate, $adult, $child)
    {
        $countries = Location::select('country', 'country_code')->distinct()->orderBy('country', 'asc')->get();
        // Find tour by slug (name with spaces replaced by dashes)
        $tour = Tour::with(['images', 'packageType'])
            ->where('status', '1')
            ->get()
            ->first(function ($t) use ($slug) {
                return \Str::slug($t->name) === $slug;
            });

        if (!$tour) {
            abort(404);
        }

        // Get all inclusions and exclusions for mapping
        $allInclusions = TourInclusion::pluck('name', 'id')->toArray();
        $allExclusions = TourExclusion::pluck('name', 'id')->toArray();

        // Map inclusion IDs to names
        if ($tour->inclusions) {
            $tour->inclusion_names = collect($tour->inclusions)->map(function ($id) use ($allInclusions) {
                return $allInclusions[$id] ?? null;
            })->filter()->values()->toArray();
        } else {
            $tour->inclusion_names = [];
        }

        // Map exclusion IDs to names
        if ($tour->exclusions) {
            $tour->exclusion_names = collect($tour->exclusions)->map(function ($id) use ($allExclusions) {
                return $allExclusions[$id] ?? null;
            })->filter()->values()->toArray();
        } else {
            $tour->exclusion_names = [];
        }

        // Get location name
        if ($tour->loaction) {
            $locationData = DB::table('locations')->where('id', $tour->loaction)->first();
            $tour->location_name = $locationData ? $locationData->city : '';
        }

        // Prepare search parameters
        $searchParams = [
            'location' => $location,
            'type' => $type,
            'start_date' => date('Y-m-d', strtotime($startDate)),
            'end_date' => date('Y-m-d', strtotime($endDate)),
            'adult' => (int) $adult,
            'child' => (int) $child,
            'original_start_date' => $startDate,
            'original_end_date' => $endDate,
        ];

        // Open Date tour: the travel date (and time) the customer picked must be bookable
        if ($tour->isOpenDate()) {
            $time = request()->query('time') ?: null;
            $error = $tour->openDateError($searchParams['start_date'], (int) $adult + (int) $child, $time);
            if ($error) {
                return redirect()->route('tours.details', [\Str::slug($tour->name), $location, $type, $startDate, $endDate, $adult, $child])->with('error', $error);
            }
            $searchParams = $this->openDateParams($tour, $searchParams, $time);
        }

        $active_currency = activeCurrency();
        $tour_price = convertCurrency($tour->price, $tour->currency ?? 'USD', $active_currency->currency_name);
        // Prepare tour data for booking
        $tour_data = [
            'tour_id' => $tour->id,
            'tour_name' => $tour->name,
            'price' => $tour_price,
            // no child price set: 70% of the adult price (convertCurrency(null) would give 0)
            'child_price' => $tour->child_price !== null ? convertCurrency($tour->child_price, $tour->currency ?? 'USD', $active_currency->currency_name) : round($tour_price * 0.7, 2),
            'currency' => $active_currency->currency_name ?? 'USD',
            'duration' => $tour->duration,
            'days' => $tour->days,
            'availability_type' => $tour->availability_type ?: 'fixed',
        ];

        $payment_gateways = PaymentGateways::all()->where('status', '1');

        return view('tour.booking', [
            'countries' => $countries,
            'tour' => $tour,
            'searchParams' => $searchParams,
            'tour_data' => $tour_data,
            'payment' => $payment_gateways,
            'agentWallet' => auth()->check() && auth()->user()->isAgent() ? auth()->user()->wallet : null,
        ]);
    }

    /** Open Date booking: the picked date, its return date and departure time. */
    private function openDateParams(Tour $tour, array $params, ?string $time): array
    {
        $end = $tour->openReturnDate($params['start_date']);
        return array_merge($params, [
            'end_date' => $end,
            'original_start_date' => date('d-m-Y', strtotime($params['start_date'])),
            'original_end_date' => date('d-m-Y', strtotime($end)),
            'departure_time' => $time,
            'availability_type' => 'open',
        ]);
    }

    /**
     * Store the tour booking.
     */
    public function storeBooking(Request $request)
    {
        // Decrypt tour data and search params
        $tourData = json_decode(decrypt($request->tour_data), true);
        $searchParams = json_decode(decrypt($request->search_params), true);

        // Get user data
        $userData = $request->input('user');

        // Prepare travellers array
        $travellers = [];

        // Process adult travellers
        $adultCount = $searchParams['adult'] ?? 0;
        for ($i = 1; $i <= $adultCount; $i++) {
            $travellers[] = [
                'type' => 'adult',
                'gender' => $request->input("adult_gender_{$i}"),
                'first_name' => $request->input("adult_first_name_{$i}"),
                'last_name' => $request->input("adult_last_name_{$i}"),
            ];
        }

        // Process child travellers
        $childCount = $searchParams['child'] ?? 0;
        for ($i = 1; $i <= $childCount; $i++) {
            $travellers[] = [
                'type' => 'child',
                'gender' => $request->input("child_gender_{$i}"),
                'first_name' => $request->input("child_first_name_{$i}"),
                'last_name' => $request->input("child_last_name_{$i}"),
            ];
        }

        // Get tour details
        $tour = Tour::find($tourData['tour_id']);
        $locationData = null;
        if ($tour && $tour->loaction) {
            $locationData = DB::table('locations')->where('id', $tour->loaction)->first();
        }

        // Calculate prices
        $adultPrice = $tourData['price'];
        $childPrice = $tourData['child_price'] ?? ($adultPrice * 0.7);
        $totalPrice = ($adultPrice * $adultCount) + ($childPrice * $childCount);

        // Generate booking reference
        $bookingRef = 'TUR' . strtoupper(substr(md5(uniqid(mt_rand(), true)), 0, 8));

        // Prepare booking data for storage
        $bookingDataJson = json_encode([
            'tour_data' => $tourData,
            'search_params' => $searchParams,
        ]);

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

        // Wallet payment validation
        $agentWallet = null;
        if ($request->input('accept_payment') === 'agent_wallet') {
            if (!$agentId) {
                return back()->withInput()->with('error', 'Wallet payment is only available for agents.');
            }
            $agentWallet = AgentWallet::where('agent_id', $agentId)->first();
            if (!$agentWallet || !$agentWallet->hasSufficientBalance($totalPrice)) {
                $available = $agentWallet ? number_format($agentWallet->balance, 2) : '0.00';
                return back()->withInput()->with('error', "Insufficient wallet balance. Available: PKR {$available}. Please top up your wallet first.");
            }
        }

        // Open Date tour: date, weekday, time and capacity are checked again when the
        // booking is saved, with the tour row locked so two bookings can't overbook a date
        $openTour = $tour && $tour->isOpenDate();
        if ($openTour) {
            DB::beginTransaction();
            $locked = Tour::lockForUpdate()->find($tour->id);
            $error = $locked->openDateError($searchParams['start_date'] ?? null, $adultCount + $childCount, $searchParams['departure_time'] ?? null);
            if ($error) {
                DB::rollBack();
                return back()->withInput()->with('error', $error);
            }
        }

        // Insert into tours_booking table
        DB::table('tours_booking')->insert([
            'booking_code_ref' => $bookingRef,
            'booking_status_flag' => 'pending',
            'tour_id' => $tourData['tour_id'],
            'tour_name' => $tourData['tour_name'],
            'tour_location' => $locationData ? $locationData->city : ($searchParams['location'] ?? null),
            'tour_type' => $tour && $tour->packageType ? $tour->packageType->packege_type : null,
            'departure_date' => $searchParams['start_date'],
            'return_date' => $searchParams['end_date'],
            'departure_time' => $searchParams['departure_time'] ?? null,
            'tour_duration' => $tourData['duration'] ?? null,
            'tour_days' => $tourData['days'] ?? null,
            'booking_fare_base' => $totalPrice,
            'booking_adult_count' => $adultCount,
            'booking_child_count' => $childCount,
            'booking_adult_price' => $adultPrice,
            'booking_child_price' => $childPrice,
            'booking_total_price' => $totalPrice,
            'booking_currency_origin' => $tourData['currency'],
            'booking_data' => $bookingDataJson,
            'booking_payment_state' => 'unpaid',
            'booking_payment_gateway' => $request->input('accept_payment'),
            'booking_user_data' => json_encode($userData),
            'booking_guest' => json_encode($travellers),
            'booking_supplier_name' => "tour",
            'booking_nationality_code' => $userData['country'] ?? null,
            'agent_id' => $agentId,
            'user_id' => $userId,
            'booked_via' => $bookedVia,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        if ($openTour) {
            DB::commit();
        }

        // Debit agent wallet if selected
        if ($request->input('accept_payment') === 'agent_wallet' && $agentId) {
            $tourBooking = DB::table('tours_booking')->where('booking_code_ref', $bookingRef)->first();
            $agentWallet = $agentWallet ?? AgentWallet::where('agent_id', $agentId)->first();
            $agentWallet->debit(
                amount:      $totalPrice,
                note:        'Tour booking #' . $bookingRef,
                performedBy: $agentId,
                bookingType: 'tour',
                bookingId:   $tourBooking?->id,
                reference:   $bookingRef,
            );
            DB::table('tours_booking')->where('booking_code_ref', $bookingRef)
                ->update(['booking_payment_state' => 'paid']);
        }

        // Redirect to invoice page
        return redirect()->route('tour.invoice', ['booking_ref' => $bookingRef]);
    }

    /**
     * Show the tour invoice page.
     */
    public function invoice($bookingRef)
    {
        // Get booking from database
        $booking = DB::table('tours_booking')
            ->where('booking_code_ref', $bookingRef)
            ->first();

        if (!$booking) {
            abort(404, 'Booking not found');
        }

        // Convert to object with Carbon date
        $booking = (object) array_merge((array) $booking, [
            'created_at' => \Carbon\Carbon::parse($booking->created_at),
            'updated_at' => \Carbon\Carbon::parse($booking->updated_at),
        ]);

        // the booked tour (photo, inclusions / exclusions) as it is now
        $tour = Tour::with(['images', 'packageType'])->find($booking->tour_id);
        $inclusions = $tour ? array_values(array_filter(array_map(fn($id) => TourInclusion::find($id)?->name, (array) $tour->inclusions))) : [];
        $exclusions = $tour ? array_values(array_filter(array_map(fn($id) => TourExclusion::find($id)?->name, (array) $tour->exclusions))) : [];

        // Pay Now only while the booking can still be paid through its own gateway
        $gateway = strtolower((string) $booking->booking_payment_gateway);
        $canPay = !in_array($booking->booking_status_flag, ['confirmed', 'cancelled'], true)
            && !in_array($booking->booking_payment_state, ['paid', 'refunded'], true)
            && $gateway !== '' && view()->exists("gateways.$gateway");

        return view('tour.invoice', compact('booking', 'tour', 'inclusions', 'exclusions', 'canPay'));
    }

    /**
     * Email the invoice link to the booking contact, through the same Resend
     * setup the hotel and flight invoices use.
     */
    public function sendInvoiceEmail($bookingRef)
    {
        $booking = DB::table('tours_booking')->where('booking_code_ref', $bookingRef)->first();
        if (!$booking) {
            return response()->json(['success' => false, 'message' => t('hotelinvoice.emailFailed')], 404);
        }

        $contact = json_decode((string) $booking->booking_user_data, true) ?: [];
        $email = trim((string) ($contact['email'] ?? ''));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return response()->json(['success' => false, 'message' => t('hotelinvoice.emailMissing')], 422);
        }

        try {
            config(['services.resend.key' => Setting::getValue('resend_api_key', 'email')]);
            $senderEmail = getSetting('sender_email', 'email', 'noreply@travelbookingpanel.com');
            $senderName = getSetting('sender_name', 'email', 'Travel Booking Panel');
            $businessName = getSetting('business_name', 'main', 'Travel Booking Panel');

            $html = view('emails.booking_invoice', [
                'title'        => t('tourinvoice.title'),
                'intro'        => str_replace(':business', $businessName, t('tourinvoice.emailIntro')),
                'contactName'  => $contact['first_name'] ?? '',
                'businessName' => $businessName,
                'invoiceUrl'   => route('tour.invoice', ['booking_ref' => $booking->booking_code_ref]),
                'rows'         => [
                    t('hotelinvoice.invoiceNumber') => 'INV-' . $booking->booking_code_ref,
                    t('tourinvoice.packageDetails') => $booking->tour_name,
                    t('tourinvoice.departureDate') => \Carbon\Carbon::parse($booking->departure_date)->format('D, d M Y') . ($booking->departure_time ? ' ' . $booking->departure_time : ''),
                    t('hotelinvoice.bookingStatus') => t('hotelinvoice.' . ($booking->booking_status_flag ?: 'pending')),
                    t('hotelinvoice.paymentStatus') => t('hotelinvoice.' . ($booking->booking_payment_state ?: 'unpaid')),
                    t('hotelinvoice.totalAmount') => $booking->booking_currency_origin . ' ' . number_format((float) $booking->booking_total_price, 2),
                ],
            ])->render();

            $result = Resend::emails()->send([
                'from'    => "{$senderName} <{$senderEmail}>",
                'to'      => [$email],
                'subject' => t('tourinvoice.emailSubject') . ' - ' . $booking->booking_code_ref,
                'html'    => $html,
            ]);

            \Log::info('Tour invoice email sent', ['booking' => $booking->booking_code_ref, 'id' => $result['id'] ?? null]);

            return response()->json(['success' => true, 'message' => str_replace(':email', $email, t('hotelinvoice.emailSent'))]);
        } catch (\Throwable $e) {
            \Log::error('Tour invoice email failed', ['booking' => $booking->booking_code_ref, 'error' => $e->getMessage()]);

            return response()->json(['success' => false, 'message' => t('hotelinvoice.emailFailed')], 500);
        }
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
        $booking = DB::table('tours_booking')->where('booking_code_ref', $booking_ref)->first();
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
        $bookingKey = Session::get('bookingkey');
        if(!empty($bookingKey)){
            $booking =  DB::table('tours_booking')->where('booking_code_ref', request()->get('token'))->first();
            $params = [
                "booking_status_flag" => "confirmed",
                "booking_payment_state" => "paid",
                "booking_payment_gateway" => request()->get('gateway'),
                "booking_pnr" => strtoupper(uniqid()),
            ];
            DB::table('tours_booking')->where('booking_code_ref', request()->get('token'))->update($params);
            $invoice_url = route('tour.invoice', ['booking_ref' =>  request()->get('token')]);
            return redirect($invoice_url);
        }else{
            return abort(404, 'Booking not found');
        }

    }
}
