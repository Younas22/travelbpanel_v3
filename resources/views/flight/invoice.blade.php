@php
    // The booked flight as saved at checkout (stored JSON-encoded, sometimes twice)
    $segmentData = $booking->booking_flight_segment;
    while (is_string($segmentData)) {
        $segmentData = json_decode($segmentData, true);
    }
    $legs = array_values(array_filter((array) ($segmentData['segments'] ?? []), 'is_array'));
    $first = $legs[0][0] ?? [];
    $outLast = $legs ? end($legs[0]) : [];
    $isRound = count($legs) > 1;

    $guestData = $booking->booking_guest;
    while (is_string($guestData)) {
        $guestData = json_decode($guestData, true);
    }
    $guestData = is_array($guestData) ? array_values($guestData) : [];
    $responseError = $booking->booking_response_error;
    if (is_string($responseError)) {
        $responseError = json_decode($responseError, true) ?? $responseError;
    }

    $status = $booking->booking_status_flag ?: 'pending';
    $payState = $booking->booking_payment_state ?: 'unpaid';
    $gateway = strtolower((string) $booking->booking_payment_gateway);
    $isPaid = $payState === 'paid';
    $isCancelled = $status === 'cancelled';
    $isConfirmed = $status === 'confirmed';

    // When an agent made this booking, the invoice is branded with the
    // agent's own agency (company name, logo, phone, address) instead of the
    // platform's — this invoice represents the agent's business to their client.
    $bookingAgent = $booking->booked_via === 'agent' ? $booking->agent : null;
    $logo = ($bookingAgent && $bookingAgent->company_logo)
        ? url('public/assets/images/settings/branding/' . $bookingAgent->company_logo)
        : getSettingImage('business_logo', 'branding');
    $businessName = ($bookingAgent && $bookingAgent->company_name) ? $bookingAgent->company_name : getSetting('business_name', 'main', 'Travel Booking Panel');
    $contactPhone = ($bookingAgent && $bookingAgent->company_phone) ? $bookingAgent->company_phone : getSetting('contact_phone', 'contact', '');
    $contactEmail = $bookingAgent ? $bookingAgent->email : getSetting('contact_email', 'contact', '');
    $agencyAddress = $bookingAgent ? $bookingAgent->company_address : null;

    // Price shown in the site's active currency (admin/currencies rates)
    $__activeCurrency = activeCurrency();
    $fareCurrency = $first['currency'] ?? ($booking->booking_currency_origin ?: 'USD');
    $farePrice = (float) str_replace(',', '', $first['price'] ?? $booking->booking_fare_base ?? 0);
    $currency = $__activeCurrency->currency_name ?? $fareCurrency;
    $fare = $__activeCurrency ? convertCurrency($farePrice, $fareCurrency, $currency) : $farePrice;
    $money = fn($v) => $currency . ' ' . number_format((float) $v, 2);
    // Agent's own fee (stored per booking in the booking currency): fare + fee = total
    $agentFee = (float) ($booking->agent_fee ?? 0) > 0 ? $booking->amountsIn($currency)['fee'] : 0;
    // PKFARE seats / extra baggage chosen at booking (paid with the fare, see FlightsController::chosenAncillaries)
    $__bd = $booking->booking_data;
    while (is_string($__bd)) { $__bd = json_decode($__bd, true); }
    $ancItems = collect($__bd['ancillary_selection'] ?? []);
    $ancFrom = $__bd['ancillary_currency'] ?? $fareCurrency;
    // each item in the shown currency: its own price when it is already in that currency (no round trip)
    $ancShow = fn ($a) => strtoupper((string) ($a['currency'] ?? '')) === $currency ? (float) ($a['price'] ?? 0)
        : ($__activeCurrency ? (float) convertCurrency((float) ($a['price_in_booking'] ?? 0), $ancFrom, $currency) : (float) ($a['price_in_booking'] ?? 0));
    $ancTotal = round($ancItems->sum(fn ($a) => $ancShow($a)), 2);
    $grandTotal = $fare + $agentFee + $ancTotal;

    $logoUrl = fn($code) => 'https://assets.duffel.com/img/airlines/for-light-background/full-color-logo/' . $code . '.svg';
    $bagText = fn($raw) => ($raw === null || $raw === '') ? '—' : (is_numeric($raw) ? (int) $raw . ' PC' : (string) $raw);
    $pnr = $booking->booking_air_pnr;
    // Reserved = PNR created (Reserve button) but not paid yet → "Issue Ticket" pays and tickets it
    $isReserved = $booking->isReserved();
    $aqcLimits = $booking->aqcLimits();
    $tickets = collect($booking->booking_ticket_numbers ?? []);
    $ticketsByName = $tickets->keyBy(fn ($t) => strtoupper(preg_replace('/\s+/', ' ', trim((string) ($t['name'] ?? '')))));
    $ticketFor = function ($guest, $index) use ($tickets, $ticketsByName) {
        $name = strtoupper(preg_replace('/\s+/', ' ', trim(($guest['first_name'] ?? '') . ' ' . ($guest['last_name'] ?? ''))));
        return $ticketsByName[$name]['ticket'] ?? ($tickets[$index]['ticket'] ?? null);
    };
    $adultCount = (int) $booking->booking_adult_count;
    $childCount = (int) $booking->booking_child_count;
    $infantCount = (int) $booking->booking_infant_count;
    $travellerCount = count($guestData) ?: $adultCount + $childCount + $infantCount;

    // Header message follows the real state, never "confirmed" before it is
    [$headState, $headIcon, $headMsg] = match (true) {
        $isCancelled => ['is-cancelled', 'fa-circle-xmark', t('hotelinvoice.msgCancelled')],
        $isReserved => ['is-pending', 'fa-calendar-check', 'Your seats are reserved (PNR ' . $pnr . '). Pay to issue your e-ticket.'],
        $booking->ticketPending() => ['is-pending', 'fa-hourglass-half', 'Payment received. Your e-ticket is being issued by the airline — this usually takes a few minutes. Refresh this page to see your ticket number.'],
        $isConfirmed => ['is-confirmed', 'fa-check', t('flightinvoice.msgConfirmed')],
        $isPaid => ['is-pending', 'fa-check', t('flightinvoice.msgPaidPending')],
        $gateway === 'after_pay' => ['is-pending', 'fa-check', t('flightinvoice.msgPayLater')],
        default => ['is-pending', 'fa-check', t('flightinvoice.msgCreated')],
    };

    $steps = [
        ['icon' => 'fa-plane', 'label' => t('flightinvoice.stepFlight'), 'state' => 'is-done'],
        ['icon' => 'fa-users', 'label' => t('flightinvoice.stepTravellers'), 'state' => count($guestData) ? 'is-done' : 'is-current'],
        ['icon' => 'fa-credit-card', 'label' => t('hotelinvoice.stepPayment'), 'state' => $isPaid ? 'is-done' : ($isCancelled ? '' : 'is-current')],
        ['icon' => 'fa-circle-check', 'label' => t('hotelinvoice.stepConfirmation'), 'state' => $isConfirmed ? 'is-done' : ($isCancelled ? 'is-cancelled' : ($isPaid ? 'is-current' : ''))],
    ];

    $badge = fn($value) => match ($value) {
        'confirmed', 'paid' => 'is-success',
        'cancelled' => 'is-danger',
        'refunded' => 'is-info',
        default => 'is-warning',
    };
    $stateText = function ($value) {
        $text = t('hotelinvoice.' . $value);
        return $text === 'hotelinvoice.' . $value ? ucfirst($value) : $text;
    };
    $gatewayName = $gateway === 'agent_wallet' ? t('hotelinvoice.agentWallet') : ucwords(str_replace('_', ' ', $gateway));
    $gatewayLogo = $gateway && file_exists(public_path('assets/images/settings/payment/' . $gateway . '.png'))
        ? url('public/assets/images/settings/payment/' . $gateway . '.png') : null;
    $gatewayDesc = t('hotelinvoice.gw_' . $gateway);
    $gatewayDesc = $gatewayDesc === 'hotelinvoice.gw_' . $gateway ? null : $gatewayDesc;

    // traveller rows: type, title, dates as "02 Oct 2026"
    $guestType = fn($type) => match ($type) {
        'children', 'child' => t('flightinvoice.child'),
        'infant' => t('flightinvoice.infant'),
        default => t('flightinvoice.adult'),
    };
    $title = fn($g) => match ($g) { 'm' => t('flightinvoice.mr'), 'f' => t('flightinvoice.miss'), default => t('flightinvoice.mx') };
    $date = function ($d, $m, $y) {
        if (!$d || !$m || !$y || !checkdate((int) $m, (int) $d, (int) $y)) {
            return '—';
        }
        return \Carbon\Carbon::create((int) $y, (int) $m, (int) $d)->format('d M Y');
    };

    $isRtl = app()->getLocale() === 'ar';
    $siteCss = $isRtl ? 'rtlstyle.css' : 'style.css';
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ $isRtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ t('flightinvoice.title') }} #INV-{{ $booking->booking_code_ref }}</title>
    <link rel="icon" href="{{ getSettingImage('favicon', 'branding') }}" type="image/png">
    <script src="{{ url('public/assets/libs/tailwind/tailwind.min.js') }}"></script>
    <link rel="stylesheet" href="{{ url('public/assets/libs/font-awesome/css/all.min.css') }}">
    <link rel="stylesheet" type="text/css" href="{{ url('public/assets/css/' . $siteCss) }}?v={{ filemtime(public_path('assets/css/' . $siteCss)) }}">
</head>
<body class="view-standalone view-invoice">

<!-- Top action bar (not printed / not in the PDF) -->
<header class="inv-bar" data-html2canvas-ignore>
    <div class="inv-bar-inner">
        <a href="{{ url('/') }}" class="inv-bar-logo"><img src="{{ $logo }}" alt="{{ $businessName }}"></a>
        <div class="inv-bar-actions">
            @if(!$isCancelled && $booking->ticketAvailable())
                <a href="{{ route('flight.ticket', $booking->booking_code_ref) }}" target="_blank" rel="noopener" class="inv-btn"><i class="fas fa-ticket"></i> <span>{{ t('flightticket.view_ticket') }}</span></a>
                <a href="{{ route('flight.ticket', $booking->booking_code_ref) }}?print=1" target="_blank" rel="noopener" class="inv-btn"><i class="fas fa-print"></i> <span>{{ t('flightticket.print_ticket') }}</span></a>
            @endif
            <button type="button" class="inv-btn" id="invPrint"><i class="fas fa-print"></i> <span>{{ t('flightinvoice.print') }}</span></button>
            <button type="button" class="inv-btn" id="invPdf"><i class="fas fa-download"></i> <span>{{ t('flightinvoice.downloadPdf') }}</span></button>
            <button type="button" class="inv-btn is-primary" id="invEmail" data-url="{{ route('flight.send-invoice-email', $booking->booking_code_ref) }}"><i class="fas fa-envelope"></i> <span>{{ t('flightinvoice.sendEmail') }}</span></button>
        </div>
    </div>
    <div class="inv-toast" id="invToast" role="status" aria-live="polite" hidden></div>
</header>

<main class="inv-page" id="invDoc">
    <!-- Document logo (print / PDF only) -->
    <div class="inv-doc-logo"><img src="{{ $logo }}" alt="{{ $businessName }}"></div>

    <!-- Heading: reflects the real booking state -->
    <section class="inv-head {{ $headState }}">
        <span class="inv-head-icon"><i class="fas {{ $headIcon }}"></i></span>
        <div class="inv-head-text">
            <h1>{{ t('hotelinvoice.confirmationTitle') }}</h1>
            <p>{{ $headMsg }}</p>
        </div>
        <div class="inv-head-route" aria-hidden="true"><span></span><i class="fas fa-plane"></i></div>
    </section>

    <!-- Invoice no. / PNR / date / statuses -->
    <section class="inv-status">
        <div class="inv-status-item">
            <span class="inv-status-icon"><i class="fas fa-file-invoice"></i></span>
            <div><small>{{ t('hotelinvoice.invoiceNumber') }}</small><b dir="ltr">#INV-{{ $booking->booking_code_ref }}</b></div>
        </div>
        @if($pnr)
            <div class="inv-status-item">
                <span class="inv-status-icon"><i class="fas fa-plane"></i></span>
                <div><small>{{ t('flightinvoice.bookingpnr') }}</small><b dir="ltr">{{ $pnr }}</b></div>
            </div>
        @endif
        @if($tickets->isNotEmpty())
            <div class="inv-status-item">
                <span class="inv-status-icon"><i class="fas fa-ticket"></i></span>
                <div><small>E-ticket</small><b class="inv-badge is-success"><i class="fas fa-check"></i> Issued{{ $booking->booking_ticketed_at ? ' · ' . $booking->booking_ticketed_at->format('d M Y') : '' }}</b></div>
            </div>
        @endif
        <div class="inv-status-item">
            <span class="inv-status-icon"><i class="far fa-calendar"></i></span>
            <div><small>{{ t('hotelinvoice.invoiceDate') }}</small><b dir="ltr">{{ $booking->created_at->format('d M Y') }}</b></div>
        </div>
        <div class="inv-status-item">
            <span class="inv-status-icon"><i class="fas fa-clipboard-check"></i></span>
            <div><small>{{ t('hotelinvoice.bookingStatus') }}</small>
                @if($isReserved)<b class="inv-badge is-info"><i class="far fa-calendar-check"></i> Reserved</b>
                @else<b class="inv-badge {{ $badge($status) }}">{{ $stateText($status) }}</b>@endif
            </div>
        </div>
        <div class="inv-status-item">
            <span class="inv-status-icon"><i class="fas fa-wallet"></i></span>
            <div><small>{{ t('hotelinvoice.paymentStatus') }}</small><b class="inv-badge {{ $badge($payState) }}">{{ $stateText($payState) }}</b></div>
        </div>
    </section>

    <!-- Progress -->
    <ol class="inv-steps">
        @foreach($steps as $step)
            <li class="inv-step {{ $step['state'] }}">
                <span class="inv-step-icon">
                    @if($step['state'] === 'is-done')<i class="fas fa-check"></i>
                    @elseif($step['state'] === 'is-cancelled')<i class="fas fa-xmark"></i>
                    @else<i class="fas {{ $step['icon'] }}"></i>@endif
                </span>
                <span class="inv-step-label">{{ $step['state'] === 'is-cancelled' ? t('hotelinvoice.cancelled') : $step['label'] }}</span>
            </li>
        @endforeach
    </ol>

    @if(!empty($responseError) && !$isConfirmed)
        <div class="inv-alert"><i class="fas fa-triangle-exclamation"></i>
            <span>{{ is_array($responseError) ? trim(($responseError[0]['title'] ?? '') . ' ' . ($responseError[0]['detail'] ?? '')) ?: json_encode($responseError) : $responseError }}</span>
        </div>
    @endif

    @if(session('success'))
        <div class="inv-alert is-success" data-html2canvas-ignore><i class="fas fa-circle-check"></i><span>{{ session('success') }}</span></div>
    @elseif(session('error'))
        <div class="inv-alert" data-html2canvas-ignore><i class="fas fa-triangle-exclamation"></i><span>{{ session('error') }}</span></div>
    @endif

    <div class="inv-layout">
        <div class="inv-main">
            <!-- Trip at a glance -->
            <section class="inv-card">
                <h2 class="inv-card-title"><i class="fas fa-plane-departure"></i> {{ t('flightinvoice.tripDetails') }}</h2>
                <div class="inv-stay is-flight">
                    <div class="inv-stay-item"><i class="fas fa-plane-departure"></i><small>{{ t('flightinvoice.departure') }}</small><b dir="ltr">{{ $first['departure']['date_convert'] ?? '—' }}</b><em dir="ltr">{{ $first['departure']['time'] ?? '' }} {{ $first['departure']['airport'] ?? '' }}</em></div>
                    @if($isRound && isset($legs[1][0]))
                        <div class="inv-stay-item"><i class="fas fa-plane-arrival"></i><small>{{ t('flightinvoice.return') }}</small><b dir="ltr">{{ $legs[1][0]['departure']['date_convert'] ?? '—' }}</b><em dir="ltr">{{ $legs[1][0]['departure']['time'] ?? '' }} {{ $legs[1][0]['departure']['airport'] ?? '' }}</em></div>
                    @endif
                    <div class="inv-stay-item"><i class="fas fa-user-group"></i><small>{{ t('flightinvoice.passengers') }}</small><b>{{ $travellerCount }}</b>
                        <em>{{ $adultCount }} {{ t('hotelinvoice.adultsLabel') }}@if($childCount), {{ $childCount }} {{ t('hotelinvoice.childrenLabel') }}@endif @if($infantCount), {{ $infantCount }} {{ t('flightinvoice.infant') }}@endif</em></div>
                    @if(!empty($first['class']))
                        <div class="inv-stay-item"><i class="fas fa-couch"></i><small>{{ t('flightbooking.cabin_class') }}</small><b>{{ ucwords(str_replace('_', ' ', $first['class'])) }}</b></div>
                    @endif
                    <div class="inv-stay-item"><i class="fas fa-suitcase-rolling"></i><small>{{ t('flightbooking.baggage') }}</small><b>{{ $bagText($first['baggage'] ?? null) }}</b><em>{{ t('flightlist.cabin_bag') }} {{ $bagText($first['cabin_baggage'] ?? null) }}</em></div>
                </div>
            </section>

            <!-- The booked flight, segment by segment -->
            @if($legs)
                <section class="inv-card">
                    <h2 class="inv-card-title"><i class="fas fa-route"></i> {{ t('flightinvoice.flightDetails') }}</h2>
                    @include('flight.itinerary', ['legs' => $legs])
                </section>
            @endif

            <!-- Payment method -->
            @if($gateway)
                <section class="inv-card">
                    <h2 class="inv-card-title"><i class="far fa-credit-card"></i> {{ t('hotelinvoice.paymentMethod') }}</h2>
                    <div class="inv-pay-method">
                        <span class="inv-pay-logo">
                            @if($gatewayLogo)<img src="{{ $gatewayLogo }}" alt="">@else<i class="fas fa-wallet"></i>@endif
                        </span>
                        <div class="inv-pay-text">
                            <b>{{ $gatewayName }}</b>
                            @if($gatewayDesc)<small>{{ $gatewayDesc }}</small>@endif
                            @if($booking->booking_txn_id)<small>{{ t('hotelinvoice.transactionId') }}: <span dir="ltr">{{ $booking->booking_txn_id }}</span></small>@endif
                        </div>
                        <span class="inv-badge {{ $badge($payState) }}">{{ $isPaid ? t('hotelinvoice.paymentReceived') : ($payState === 'refunded' ? t('hotelinvoice.refunded') : t('hotelinvoice.awaitingPayment')) }}</span>
                    </div>
                </section>
            @endif

            @if(!$isCancelled && ($aqcLimits['price_until'] || $aqcLimits['ticket_limit']))
                <section class="inv-card">
                    @if($aqcLimits['price_until'])
                        <p class="inv-guarantee"><i class="fas fa-shield-halved"></i> <span>Price guaranteed until: <b dir="ltr">{{ $aqcLimits['price_until'] }}</b></span></p>
                    @endif
                    @if($aqcLimits['ticket_limit'])
                        <p class="inv-guarantee is-limit"><i class="far fa-clock"></i> <span>Ticket time limit: <b dir="ltr">{{ $aqcLimits['ticket_limit'] }}</b></span></p>
                    @endif
                </section>
            @endif

        </div>

        <!-- Booking summary -->
        <aside class="inv-side">
            <div class="inv-summary">
                <div class="inv-summary-img is-logo">
                    <i class="fas fa-plane"></i>
                    @if(!empty($first['carrier']))<img src="{{ $logoUrl($first['carrier']['operating'] ?? $first['carrier']['marketing'] ?? '') }}" alt="" onerror="this.remove()">@endif
                </div>
                <div class="inv-summary-body">
                    <h2 class="inv-card-title"><i class="fas fa-bookmark"></i> {{ t('hotelinvoice.bookingSummary') }}</h2>
                    <div class="inv-summary-hotel">
                        <h3><bdi>{{ $first['departure']['city_name'] ?? ($first['departure']['airport'] ?? '') }}</bdi> <i class="fas {{ $isRound ? 'fa-arrow-right-arrow-left' : 'fa-arrow-right' }} fb-sum-arrow"></i> <bdi>{{ $outLast['arrival']['city_name'] ?? ($outLast['arrival']['airport'] ?? '') }}</bdi></h3>
                        <div class="inv-summary-meta">
                            <span class="inv-chip">{{ $isRound ? t('flightbooking.round_trip') : t('flightbooking.one_way') }}</span>
                            @if(!empty($first['class']))<span class="inv-chip is-muted">{{ ucwords(str_replace('_', ' ', $first['class'])) }}</span>@endif
                        </div>
                        @if(!empty($first['airline_name']))<p dir="auto"><i class="fas fa-plane"></i> {{ $first['airline_name'] }}</p>@endif
                    </div>

                    <div class="inv-rows">
                        @if($pnr)
                            <div class="inv-row"><span><i class="fas fa-plane"></i> {{ t('flightinvoice.bookingpnr') }}</span><b dir="ltr">{{ $pnr }}</b></div>
                        @endif
                        <div class="inv-row"><span><i class="fas fa-hashtag"></i> {{ t('flightinvoice.bookingRef') }}</span><b dir="ltr">{{ $booking->booking_code_ref }}</b></div>
                        <div class="inv-row"><span><i class="fas fa-plane-departure"></i> {{ t('flightinvoice.departure') }}</span><b dir="ltr">{{ $first['departure']['date_convert'] ?? '—' }}</b></div>
                        @if($isRound && isset($legs[1][0]))
                            <div class="inv-row"><span><i class="fas fa-plane-arrival"></i> {{ t('flightinvoice.return') }}</span><b dir="ltr">{{ $legs[1][0]['departure']['date_convert'] ?? '—' }}</b></div>
                        @endif
                        <div class="inv-row"><span><i class="fas fa-user-group"></i> {{ t('flightinvoice.passengers') }}</span><b>{{ $travellerCount }}</b></div>
                    </div>

                    <div class="inv-rows is-price">
                        <div class="inv-row"><span>{{ $agentFee > 0 ? t('flightinvoice.ticketAmount') : t('flightinvoice.flightCharges') }}</span><b>{{ $money($fare) }}</b></div>
                        <div class="inv-row is-sub"><span>{{ t('flightinvoice.taxesFees') }} <em>({{ t('hoteldetails.included_in_price') }})</em></span><b>{{ $money(0) }}</b></div>
                        @if($ancTotal > 0)
                            <div class="inv-row"><span>Seats &amp; extra baggage</span><b>+ {{ $money($ancTotal) }}</b></div>
                            @foreach($ancItems as $anc)
                                <div class="inv-row is-sub"><span>{{ $anc['label'] ?? '' }} · Traveller {{ $anc['passenger'] ?? '' }}</span><b>{{ $money($ancShow($anc)) }}</b></div>
                            @endforeach
                        @endif
                        @if($agentFee > 0)
                            <div class="inv-row"><span>{{ t('flightinvoice.serviceFee') }}</span><b>+ {{ $money($agentFee) }}</b></div>
                        @endif
                    </div>

                    <div class="inv-total">
                        <span>{{ t('hotelinvoice.totalAmount') }}</span>
                        <b>{{ $money($grandTotal) }}</b>
                    </div>

                    <!-- Pay Now only while the booking can still be paid through its gateway -->
                    <div class="inv-pay" data-html2canvas-ignore>
                        @if($walletIssue)
                            <form method="post" action="{{ route('flight.reservation.wallet_issue', ['booking_ref' => $booking->booking_code_ref]) }}" id="invPayForm">
                                @csrf
                                <button type="submit" class="inv-pay-btn" @if($walletShort) disabled aria-disabled="true" @endif><i class="fas fa-ticket"></i> <span>Issue Ticket</span></button>
                            </form>
                            @if($walletShort)
                                <div class="inv-wallet-low" role="alert">
                                    <i class="fas fa-wallet"></i>
                                    <div>
                                        <b>Insufficient wallet balance</b>
                                        <span>Your wallet has {{ $walletShort['currency'] }} {{ number_format($walletShort['balance'], 2) }}, the ticket needs {{ $walletShort['currency'] }} {{ number_format($walletShort['required'], 2) }}. Please top up your wallet to issue the ticket.</span>
                                    </div>
                                </div>
                            @else
                                <p class="inv-secure"><i class="fas fa-wallet"></i> The fare is paid from your agent wallet, then the e-ticket for PNR <b dir="ltr">{{ $pnr }}</b> is issued.</p>
                            @endif
                        @endif
                        @if($canPay || $walletIssue)
                            @unless($walletIssue)
                            <form method="get" action="{{ route('payment', ['gateway_name' => $gateway, 'booking_ref' => $booking->booking_code_ref]) }}" id="invPayForm">
                                @if($isReserved)
                                    <button type="submit" class="inv-pay-btn"><i class="fas fa-ticket"></i> <span>Issue Ticket</span></button>
                                @else
                                    <button type="submit" class="inv-pay-btn"><i class="fas fa-lock"></i> <span>{{ t('flightinvoice.payNow') }}</span></button>
                                @endif
                            </form>
                            @if($isReserved)<p class="inv-secure"><i class="far fa-calendar-check"></i> Pay to issue the e-ticket for PNR <b dir="ltr">{{ $pnr }}</b>.</p>@endif
                            @endunless
                            @unless($walletIssue)<p class="inv-secure"><i class="fas fa-shield-halved"></i> {{ t('flightinvoice.securePayment') }} · {{ $gatewayName }}</p>@endunless
                        @elseif($isPaid)
                            <div class="inv-paid"><i class="fas fa-circle-check"></i> {{ t('hotelinvoice.paymentCompleted') }}</div>
                        @elseif($isCancelled)
                            <div class="inv-paid is-muted"><i class="fas fa-ban"></i> {{ t('hotelinvoice.payUnavailable') }}</div>
                        @endif
                            @if($booking->canSupplierCancel())
                                <form method="post" action="{{ route('flight.reservation.cancel', ['booking_ref' => $booking->booking_code_ref]) }}" id="invCancelForm">
                                    @csrf
                                    <button type="button" class="inv-cancel-btn" id="invCancelOpen"><i class="fas fa-ban"></i> <span>Cancel Booking</span></button>
                                </form>
                                <div class="inv-modal" id="invCancelModal" hidden role="dialog" aria-modal="true" aria-labelledby="invCancelTitle">
                                    <div class="inv-modal-box">
                                        <span class="inv-modal-icon"><i class="fas fa-triangle-exclamation"></i></span>
                                        <h3 id="invCancelTitle">Cancel this booking?</h3>
                                        <p>Your booking for PNR <b dir="ltr">{{ $pnr }}</b> will be cancelled with the airline. This cannot be undone.</p>
                                        <div class="inv-modal-actions">
                                            <button type="button" class="inv-modal-btn" data-close>Keep Booking</button>
                                            <button type="button" class="inv-modal-btn is-danger" id="invCancelConfirm"><i class="fas fa-ban"></i> <span>Yes, Cancel</span></button>
                                        </div>
                                    </div>
                                </div>
                                <script>
                                (function () {
                                    var modal = document.getElementById('invCancelModal');
                                    var form = document.getElementById('invCancelForm');
                                    if (!modal || !form) return;
                                    document.body.appendChild(modal); // escape the scaled sheet
                                    var open = function () { modal.hidden = false; document.body.style.overflow = 'hidden'; };
                                    var close = function () { modal.hidden = true; document.body.style.overflow = ''; };
                                    document.getElementById('invCancelOpen').addEventListener('click', open);
                                    modal.addEventListener('click', function (e) { if (e.target === modal || e.target.closest('[data-close]')) close(); });
                                    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !modal.hidden) close(); });
                                    document.getElementById('invCancelConfirm').addEventListener('click', function () {
                                        this.disabled = true;
                                        modal.querySelector('[data-close]').disabled = true;
                                        this.querySelector('span').textContent = 'Cancelling…';
                                        form.submit();
                                    });
                                })();
                                </script>
                            @endif
                    </div>
                </div>
            </div>
        </aside>
    </div>

    <div class="inv-full">
            <!-- Travellers -->
            <section class="inv-card">
                <h2 class="inv-card-title"><i class="fas fa-users"></i> {{ t('flightinvoice.travellersInfo') }}</h2>
                @if(count($guestData))
                    <table class="inv-table">
                        <thead>
                            <tr>
                                <th>{{ t('flightinvoice.no') }}</th>
                                <th>{{ t('flightinvoice.name') }}</th>
                                <th>{{ t('flightinvoice.dateOfBirth') }}</th>
                                <th>{{ t('flightinvoice.passportNo') }}</th>
                                <th>{{ t('flightinvoice.passportExpiry') }}</th>
                                @if($pnr)<th>PNR</th>@endif
                                @if($tickets->isNotEmpty())<th>Ticket No.</th>@endif
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($guestData as $index => $guest)
                                @php $type = $guest['traveller_type'] ?? 'adults'; @endphp
                                <tr>
                                    <td data-label="{{ t('flightinvoice.no') }}">{{ $index + 1 }}</td>
                                    <td data-label="{{ t('flightinvoice.name') }}" dir="auto">
                                        <span><b>{{ $title($guest['gender'] ?? '') }} {{ trim(($guest['first_name'] ?? '') . ' ' . ($guest['last_name'] ?? '')) ?: '—' }}</b>
                                        <span class="inv-chip {{ $type === 'adults' ? '' : 'is-muted' }}">{{ $guestType($type) }}</span></span>
                                    </td>
                                    <td data-label="{{ t('flightinvoice.dateOfBirth') }}" dir="ltr">{{ $date($guest['dob_day'] ?? null, $guest['dob_month'] ?? null, $guest['dob_year'] ?? null) }}</td>
                                    <td data-label="{{ t('flightinvoice.passportNo') }}" dir="ltr">
                                        <span>{{ $guest['passport'] ?? '' ?: '—' }}
                                        @if(!empty($guest['nationality']))<small>{{ t('flightinvoice.nationality') }}: {{ strtoupper($guest['nationality']) }}</small>@endif</span>
                                    </td>
                                    <td data-label="{{ t('flightinvoice.passportExpiry') }}" dir="ltr">{{ $date($guest['passport_day_expiry'] ?? null, $guest['passport_month_expiry'] ?? null, $guest['passport_year_expiry'] ?? null) }}</td>
                                    @if($pnr)
                                        <td data-label="PNR" dir="ltr" class="inv-ticket-cell"><b>{{ $pnr }}</b></td>
                                    @endif
                                    @if($tickets->isNotEmpty())
                                        <td data-label="Ticket No." dir="ltr" class="inv-ticket-cell"><b>{{ $ticketFor($guest, $index) ?: '—' }}</b></td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @else
                    <p class="inv-empty">—</p>
                @endif
            </section>
            <!-- Important information -->
            <section class="inv-card inv-notes">
                <h2 class="inv-card-title"><i class="fas fa-circle-info"></i> {{ t('flightinvoice.importantInfo') }}</h2>
                <ul>
                    @foreach(['info1', 'info2', 'info3', 'info4'] as $info)
                        <li>{{ t('flightinvoice.' . $info) }}</li>
                    @endforeach
                </ul>
            </section>
    </div>

    <!-- Document footer strip -->
    <footer class="inv-foot">
        <div><b>{{ $businessName }}</b>@if($agencyAddress) · {{ $agencyAddress }}@endif · {{ t('hotelinvoice.generated') }}</div>
        <div>
            @if($contactEmail)<span><i class="far fa-envelope"></i> {{ $contactEmail }}</span>@endif
            @if($contactPhone)<span><i class="fas fa-phone"></i> <span dir="ltr">{{ $contactPhone }}</span></span>@endif
        </div>
    </footer>
</main>

@include('common.invoice-script', ['invoiceRef' => $booking->booking_code_ref])
</body>
</html>
