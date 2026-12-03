@extends('common.layout')
@section('page_class', 'view-flight-results')
@section('content')
{{-- Skeleton shown while the flight search runs (see FlightsController::search) --}}
@php
    $fmt = function ($d) { try { return \Carbon\Carbon::createFromFormat('d-m-Y', $d)->format('D, d M Y'); } catch (\Throwable $e) { try { return \Carbon\Carbon::parse($d)->format('D, d M Y'); } catch (\Throwable $e) { return $d; } } };
@endphp
<div class="tl-page fl-page fl-skel-page" id="flSkeleton" aria-busy="true">
    <div class="fl-skel-search"><span class="sk sk-field"></span><span class="sk sk-field"></span><span class="sk sk-field"></span><span class="sk sk-field"></span><span class="sk sk-btn"></span></div>

    <div class="tl-head">
        <div>
            <h1 class="tl-title">
                {{ $origin }} <i class="fas {{ $isRound ? 'fa-arrow-right-arrow-left' : 'fa-arrow-right' }} tl-title-arrow"></i> {{ $destination }}
            </h1>
            <p class="tl-subtitle">{{ $fmt($departure) }}@if($returnDate) – {{ $fmt($returnDate) }}@endif</p>
        </div>
    </div>

    <div class="fl-skel-status" role="status">
        <span class="fl-skel-plane"><i class="fas fa-plane"></i></span>
        <div>
            <b id="flSkelMsg">Searching the best flights for you…</b>
            <div class="fl-skel-progress"><span id="flSkelBar"></span></div>
        </div>
    </div>

    <div class="tl-main">
        <aside class="tl-sidebar fl-skel-side" aria-hidden="true">
            @for($g = 0; $g < 4; $g++)
                <div class="fl-skel-group">
                    <span class="sk sk-title"></span>
                    <span class="sk sk-line"></span><span class="sk sk-line is-short"></span><span class="sk sk-line"></span>
                </div>
            @endfor
        </aside>

        <div class="tl-results-col" aria-hidden="true">
            <div class="fl-results">
                @for($c = 0; $c < 5; $c++)
                    <article class="fl-card fl-skel-card" style="--i: {{ $c }}">
                        <div class="fl-skel-main">
                            <div class="fl-skel-airline"><span class="sk sk-logo"></span><span class="sk sk-name"></span><span class="sk sk-chip"></span></div>
                            @for($l = 0; $l < ($isRound ? 2 : 1); $l++)
                                <div class="fl-skel-leg">
                                    <div><span class="sk sk-time"></span><span class="sk sk-small"></span></div>
                                    <span class="sk sk-track"></span>
                                    <div class="is-end"><span class="sk sk-time"></span><span class="sk sk-small"></span></div>
                                </div>
                            @endfor
                            <div class="fl-skel-extras"><span class="sk sk-chip"></span><span class="sk sk-chip"></span><span class="sk sk-chip is-wide"></span></div>
                        </div>
                        <div class="fl-skel-price"><span class="sk sk-small"></span><span class="sk sk-amount"></span><span class="sk sk-book"></span></div>
                    </article>
                @endfor
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    var msgs = ['Searching the best flights for you…', 'Checking airlines and fares…', 'Comparing prices across suppliers…', 'Almost there, preparing your results…'];
    var i = 0, pct = 8, bar = document.getElementById('flSkelBar'), msg = document.getElementById('flSkelMsg');
    var tick = setInterval(function () {
        pct = Math.min(92, pct + (92 - pct) * 0.08);
        bar.style.width = pct + '%';
    }, 400);
    var rotate = setInterval(function () { i = (i + 1) % msgs.length; msg.textContent = msgs[i]; }, 3500);

    var url = new URL(window.location.href);
    url.searchParams.set('_load', '1');
    function done() {
        clearInterval(tick); clearInterval(rotate);
        bar.style.width = '100%';
        setTimeout(function () { window.location.replace(window.location.href); }, 150);
    }
    fetch(url.toString(), { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
        .then(done)
        .catch(function () { msg.textContent = 'Connection problem — retrying…'; setTimeout(function () { window.location.reload(); }, 2000); });
})();
</script>
@endsection
