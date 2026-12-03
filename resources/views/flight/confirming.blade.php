@extends('common.layout')
@section('page_class', 'view-flight-invoice')
@section('content')
@php
    $reserve = $reserve ?? false;
    $ticketing = $ticketing ?? false;
    $skelMsgs = $ticketing && !$reserve
        ? ['Payment received — issuing your e-ticket…', 'Issuing tickets with the airline…', 'Preparing your ticket and invoice…']
        : ($reserve
        ? ['Reserving your seats with the airline…', 'Creating your PNR…', 'Preparing your reservation…']
        : ['Payment received — confirming your booking with the airline…', 'Reserving your seats…', 'Generating your PNR and invoice…']);
@endphp
{{-- Shown right after payment while the booking is confirmed with the airline (FlightsController::payment_success) --}}
<div class="fl-skel-page fl-skel-inv" aria-busy="true">
    <div class="fl-skel-status" role="status">
        <span class="fl-skel-plane"><i class="fas fa-plane"></i></span>
        <div>
            <b id="flSkelMsg">{{ $skelMsgs[0] }}</b>
            <div class="fl-skel-progress"><span id="flSkelBar"></span></div>
            <small class="fl-skel-note">Please don't close or refresh this page. Booking ref <b>{{ $booking->booking_code_ref }}</b></small>
        </div>
    </div>

    <div class="fl-skel-inv-card" aria-hidden="true">
        <div class="fl-skel-inv-head">
            <span class="sk sk-logo-lg"></span>
            <div class="fl-skel-inv-ref"><span class="sk sk-title"></span><span class="sk sk-small"></span></div>
        </div>
        <div class="fl-skel-inv-grid">
            @for($b = 0; $b < 3; $b++)
                <div class="fl-skel-inv-box"><span class="sk sk-title"></span><span class="sk sk-line"></span><span class="sk sk-line is-short"></span><span class="sk sk-line"></span></div>
            @endfor
        </div>
        <div class="fl-skel-inv-sec"><span class="sk sk-title"></span>
            @for($l = 0; $l < 2; $l++)
                <div class="fl-skel-leg"><div><span class="sk sk-time"></span><span class="sk sk-small"></span></div><span class="sk sk-track"></span><div class="is-end"><span class="sk sk-time"></span><span class="sk sk-small"></span></div></div>
            @endfor
        </div>
        <div class="fl-skel-inv-sec"><span class="sk sk-title"></span>
            @for($r = 0; $r < 3; $r++)<div class="fl-skel-inv-row"><span class="sk"></span><span class="sk"></span><span class="sk"></span><span class="sk"></span></div>@endfor
        </div>
        <div class="fl-skel-inv-total"><span class="sk sk-line is-short"></span><span class="sk sk-amount"></span></div>
    </div>
</div>
<script>
(function () {
    var msgs = @json($skelMsgs);
    var i = 0, pct = 8, bar = document.getElementById('flSkelBar'), msg = document.getElementById('flSkelMsg');
    var tick = setInterval(function () { pct = Math.min(92, pct + (92 - pct) * 0.06); bar.style.width = pct + '%'; }, 400);
    var rotate = setInterval(function () { i = (i + 1) % msgs.length; msg.textContent = msgs[i]; }, 4000);
    var url = new URL(window.location.href);
    url.searchParams.set('_load', '1');
    var fallback = @json(route('flight.invoice', ['booking_ref' => $booking->booking_code_ref]));
    fetch(url.toString(), { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (d) { finish(d && d.redirect ? d.redirect : fallback); })
        .catch(function () { finish(fallback); });
    function finish(to) {
        clearInterval(tick); clearInterval(rotate); bar.style.width = '100%';
        setTimeout(function () { window.location.replace(to); }, 200);
    }
})();
</script>
@endsection
