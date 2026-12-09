@php
    // Printable e-ticket / itinerary (A4). Same stored data as the invoice.
    $segmentData = $booking->booking_flight_segment;
    while (is_string($segmentData)) {
        $segmentData = json_decode($segmentData, true);
    }
    $legs = array_values(array_filter((array) ($segmentData['segments'] ?? []), 'is_array'));
    $legs = array_map('array_values', $legs);

    $guestData = $booking->booking_guest;
    while (is_string($guestData)) {
        $guestData = json_decode($guestData, true);
    }
    $guestData = is_array($guestData) ? array_values($guestData) : [];

    // Agent bookings carry the agent's own agency (name, logo, address, contact);
    // other bookings carry the platform's.
    $bookingAgent = $booking->booked_via === 'agent' ? $booking->agent : null;
    if ($bookingAgent) {
        $logo = $bookingAgent->company_logo ? url('public/assets/images/settings/branding/' . $bookingAgent->company_logo) : null;
        $businessName = $bookingAgent->company_name ?: $bookingAgent->full_name;
        $address = $bookingAgent->company_address;
        $phone = $bookingAgent->company_phone ?: $bookingAgent->phone;
        $email = $bookingAgent->email;
    } else {
        $logo = getSettingImage('business_logo', 'branding');
        $businessName = getSetting('business_name', 'main', 'Travel Booking Panel');
        $address = getSetting('business_address', 'contact', '');
        $phone = getSetting('contact_phone', 'contact', '');
        $email = getSetting('contact_email', 'contact', '');
    }
    $address = trim(preg_replace('/\s*(\\\\n|\r?\n)+\s*/', ' · ', (string) $address), " ·");

    $pnr = $booking->booking_air_pnr;
    $reference = $pnr ?: $booking->booking_code_ref;

    // ticket numbers by passenger name (supplier order), else by position
    $tickets = collect($booking->booking_ticket_numbers ?? []);
    $ticketsByName = $tickets->keyBy(fn ($t) => strtoupper(preg_replace('/\s+/', ' ', trim((string) ($t['name'] ?? '')))));
    $ticketFor = function ($guest, $index) use ($tickets, $ticketsByName) {
        $name = strtoupper(preg_replace('/\s+/', ' ', trim(($guest['first_name'] ?? '') . ' ' . ($guest['last_name'] ?? ''))));
        return $ticketsByName[$name]['ticket'] ?? ($tickets[$index]['ticket'] ?? null);
    };

    $status = $booking->booking_status_flag ?: 'pending';
    $statusFor = function ($ticket) use ($status, $booking) {
        return match (true) {
            $status === 'cancelled' => ['is-cancelled', t('flightticket.cancelled')],
            $ticket || $status === 'confirmed' => ['is-confirmed', t('flightticket.confirmed')],
            $booking->isReserved() => ['is-reserved', t('flightticket.reserved')],
            default => ['is-pending', t('flightticket.pending')],
        };
    };

    // "TAYLOR / OMAR MR"
    $paxName = function ($g) {
        $type = $g['traveller_type'] ?? 'adults';
        $male = ($g['gender'] ?? '') === 'm';
        $title = match ($type) {
            'children', 'child', 'infant' => $male ? 'MSTR' : 'MISS',
            default => $male ? 'MR' : 'MS',
        };
        if ($type === 'infant') {
            $title .= ' INF';
        }
        return strtoupper(trim(($g['last_name'] ?? '') . ' / ' . ($g['first_name'] ?? '') . ' ' . $title));
    };

    $when = function ($place, $format) {
        try {
            return strtoupper(\Carbon\Carbon::parse($place['booking_time'] ?? $place['date'] ?? '')->format($format));
        } catch (\Throwable $e) {
            return '';
        }
    };
    $clock = function ($place) {
        try {
            return \Carbon\Carbon::parse($place['booking_time'] ?? '')->format('H:i');
        } catch (\Throwable $e) {
            return $place['time'] ?? '';
        }
    };
    $dur = fn ($d) => trim(str_replace(':', ' ', (string) $d));
    $layover = function ($arrival, $departure) {
        try {
            $mins = \Carbon\Carbon::parse($arrival)->diffInMinutes(\Carbon\Carbon::parse($departure));
        } catch (\Throwable $e) {
            return null;
        }
        return $mins > 0 ? str_pad(intdiv($mins, 60), 2, '0', STR_PAD_LEFT) . 'h ' . str_pad($mins % 60, 2, '0', STR_PAD_LEFT) . 'm' : null;
    };
    $bag = fn ($raw) => ($raw === null || $raw === '') ? null : (is_numeric($raw) ? ((int) $raw <= 0 ? null : (int) $raw . ' PC') : (string) $raw);
    $place = fn ($p) => trim(($p['city_name'] ?? $p['city'] ?? '') . ' (' . ($p['airport'] ?? '') . ')');

    $firstSeg = $legs[0][0] ?? [];
    $lastLeg = $legs ? end($legs) : [];
    $lastSeg = $lastLeg ? end($lastLeg) : [];

    $isRtl = app()->getLocale() === 'ar';
    $siteCss = $isRtl ? 'rtlstyle.css' : 'style.css';
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ $isRtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ t('flightticket.title') }} - {{ $reference }}</title>
    <link rel="icon" href="{{ getSettingImage('favicon', 'branding') }}" type="image/png">
    <link rel="stylesheet" href="{{ url('public/assets/libs/font-awesome/css/all.min.css') }}">
    <link rel="stylesheet" type="text/css" href="{{ url('public/assets/css/' . $siteCss) }}?v={{ filemtime(public_path('assets/css/' . $siteCss)) }}">
</head>
<body class="view-standalone view-ticket">

<div class="tk-bar">
    <a href="{{ route('flight.invoice', $booking->booking_code_ref) }}" class="tk-bar-btn"><i class="fas fa-arrow-left"></i> <span>{{ t('flightticket.back') }}</span></a>
    <button type="button" class="tk-bar-btn is-primary" id="tkPrint"><i class="fas fa-print"></i> <span>{{ t('flightticket.print') }}</span></button>
</div>

<main class="tk-page">
    <div class="tk-head">
        <div class="tk-brand">
            @if($logo)
                <img src="{{ $logo }}" alt="{{ $businessName }}" class="tk-logo">
            @endif
            <div>
                <h1>{{ $businessName }}</h1>
                @if($address)<p>{{ $address }}</p>@endif
                <p>
                    @if($phone){{ t('flightticket.tel') }}: <bdi>{{ $phone }}</bdi>@endif
                    @if($phone && $email) · @endif
                    @if($email){{ t('flightticket.email') }}: {{ $email }}@endif
                </p>
            </div>
        </div>
        <div class="tk-ref">
            <small>{{ t('flightticket.booking_reference') }}</small>
            <b dir="ltr">{{ $reference }}</b>
            <span>{{ t('flightticket.date') }}: <b dir="ltr">{{ strtoupper($booking->created_at?->format('d M Y')) }}</b></span>
        </div>
    </div>

    <h2 class="tk-title"><span>{{ t('flightticket.passenger_info') }}</span></h2>
    <div class="tk-box">
        <table class="tk-pax">
            <thead>
                <tr>
                    <th>{{ t('flightticket.passenger_name') }}</th>
                    <th>{{ t('flightticket.eticket') }}</th>
                    <th>{{ t('flightticket.airline_ref') }}</th>
                    <th>{{ t('flightticket.status') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse($guestData as $i => $g)
                    @php $ticket = $ticketFor($g, $i); [$stClass, $stText] = $statusFor($ticket); @endphp
                    <tr>
                        <td class="is-name">{{ $paxName($g) }}</td>
                        <td class="is-mono" dir="ltr">{{ $ticket ?: '—' }}</td>
                        <td class="is-ref" dir="ltr">{{ ($firstSeg['carrier']['marketing'] ?? '') ? $firstSeg['carrier']['marketing'] . '/' : '' }}{{ $reference }}</td>
                        <td class="tk-status {{ $stClass }}">{{ $stText }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4">—</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <h2 class="tk-title">
        <span>{{ t('flightticket.itinerary') }}@if($firstSeg) — <bdi>{{ $when($firstSeg['departure'] ?? [], 'd M Y') }}</bdi>@if($lastSeg && $when($lastSeg['arrival'] ?? [], 'd M Y') !== $when($firstSeg['departure'] ?? [], 'd M Y')) – <bdi>{{ $when($lastSeg['arrival'] ?? [], 'd M Y') }}</bdi>@endif @endif</span>
    </h2>

    @foreach($legs as $leg)
        @foreach($leg as $i => $seg)
            @php
                $code = $seg['carrier']['marketing'] ?? ($seg['carrier']['operating'] ?? '');
                $flightNo = trim((string) ($seg['flight_number'] ?? ''));
                $flightNo = $flightNo !== '' && !str_starts_with($flightNo, $code) ? $code . ' ' . $flightNo : $flightNo;
                $dep = $seg['departure'] ?? [];
                $arr = $seg['arrival'] ?? [];
                $cabin = ucwords(strtolower(str_replace('_', ' ', (string) ($seg['class'] ?? ''))));
                $classBag = trim($cabin . (!empty($seg['booking_class']) ? ' (' . $seg['booking_class'] . ')' : '') . ($bag($seg['baggage'] ?? null) ? ' · ' . $bag($seg['baggage']) : ''), ' ·');
            @endphp
            <section class="tk-seg">
                <div class="tk-seg-head">
                    <b>{{ $flightNo }} — {{ $seg['airline_name'] ?? $code }}</b>
                    <span>Ref: <b dir="ltr">{{ $code ? $code . '/' : '' }}{{ $reference }}</b></span>
                    <span class="is-date">{{ $when($dep, 'D, d M Y') }}</span>
                </div>
                <div class="tk-seg-route">
                    <div class="tk-end">
                        <small>{{ t('flightticket.departure') }} · {{ $when($dep, 'd M') }}</small>
                        <strong class="is-dep" dir="ltr">{{ $clock($dep) }}</strong>
                        <b>{{ $place($dep) }}</b>
                        <span>{{ $dep['airport_name'] ?? '' }}@if(!empty($dep['terminal'])) · {{ t('flightticket.terminal') }} {{ $dep['terminal'] }}@endif</span>
                    </div>
                    <div class="tk-mid">
                        <span class="tk-pill" dir="ltr">{{ $dur($seg['duration'] ?? '') }}</span>
                        <i class="tk-line"></i>
                        <small>{{ t('flightticket.non_stop') }}</small>
                    </div>
                    <div class="tk-end is-arr">
                        <small>{{ t('flightticket.arrival') }} · {{ $when($arr, 'd M') }}</small>
                        <strong class="is-arr" dir="ltr">{{ $clock($arr) }}</strong>
                        <b>{{ $place($arr) }}</b>
                        <span>{{ $arr['airport_name'] ?? '' }}@if(!empty($arr['terminal'])) · {{ t('flightticket.terminal') }} {{ $arr['terminal'] }}@endif</span>
                    </div>
                </div>
                <dl class="tk-seg-info">
                    <div><dt>{{ t('flightticket.class_baggage') }}</dt><dd>{{ $classBag ?: '—' }}</dd></div>
                    <div><dt>{{ t('flightticket.cabin_baggage') }}</dt><dd>{{ $bag($seg['cabin_baggage'] ?? null) ?: '—' }}</dd></div>
                    <div><dt>{{ t('flightticket.fare') }}</dt><dd class="is-blue">{{ $seg['branded_fare'] ?? ($seg['fare_basis'] ?? '—') }}</dd></div>
                    <div><dt>{{ t('flightticket.aircraft') }}</dt><dd>{{ ucwords(strtolower((string) ($seg['equipment'] ?? ''))) ?: '—' }}</dd></div>
                </dl>
            </section>
            @if(isset($leg[$i + 1]))
                @php $wait = $layover($arr['booking_time'] ?? null, $leg[$i + 1]['departure']['booking_time'] ?? null); @endphp
                <p class="tk-layover"><span>{{ str_replace(':city', $place($arr), t('flightticket.layover')) }}@if(!empty($arr['terminal'])) · {{ t('flightticket.terminal') }} {{ $arr['terminal'] }}@endif @if($wait)· <bdi>{{ $wait }}</bdi>@endif</span></p>
            @endif
        @endforeach
    @endforeach

    <div class="tk-notes">
        <div><b>{{ t('flightticket.notice_title') }}</b><p>{{ t('flightticket.notice_text') }}</p></div>
        <div><b>{{ t('flightticket.privacy_title') }}</b><p>{{ t('flightticket.privacy_text') }}</p></div>
    </div>

    <p class="tk-thanks">{{ str_replace(':company', $businessName, t('flightticket.thanks')) }}</p>

    <div class="tk-foot">
        <span>{{ $businessName }} · {{ t('flightticket.official') }}</span>
        <span>{{ t('flightticket.booking_reference') }}: <b dir="ltr">{{ $reference }}</b></span>
    </div>
</main>

<script>
    document.getElementById('tkPrint').addEventListener('click', function () { window.print(); });
    if (new URLSearchParams(location.search).get('print') === '1') {
        window.addEventListener('load', function () { setTimeout(function () { window.print(); }, 300); });
    }
</script>
</body>
</html>
