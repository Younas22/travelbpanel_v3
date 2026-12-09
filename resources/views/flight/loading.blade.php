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

    // one live search per supplier, side by side (nothing is stored): the first supplier with
    // flights becomes the results page, the others' flights are added to it as they answer
    var suppliers = @json($suppliers ?? []);
    var left = suppliers.length, shown = false, added = 0, lastHtml = '', queue = [];
    function show(html) {
        shown = true;
        clearInterval(tick); clearInterval(rotate);
        document.open(); document.write(html); document.close();
    }
    function flush() { // the new page defines flAppendCards once it has loaded
        if (!window.flAppendCards) { if (queue.length) setTimeout(flush, 200); return; }
        while (queue.length) added += window.flAppendCards(queue.shift());
        if (left <= 0) finish();
    }
    function finish() {
        var bar = document.getElementById('flMore');
        if (!bar) return;
        bar.classList.add('is-done');
        document.getElementById('flMoreText').textContent = added ? added + ' more flights added.' : 'All airlines checked.';
        setTimeout(function () { bar.hidden = true; }, 4000);
    }
    function answered(html, count) {
        left--;
        if (count > 0) {
            if (!shown) { show(html); }
            else { queue.push(new DOMParser().parseFromString(html, 'text/html')); }
        } else {
            lastHtml = html;
        }
        if (left <= 0) {
            if (!shown) {
                if (lastHtml || html) { show(lastHtml || html); return; } // no supplier has flights: its "not found" page
                clearInterval(tick); clearInterval(rotate);
                msg.textContent = 'Could not reach the airlines right now. Please try again.';
                return;
            }
            setTimeout(flush, 0);
        } else if (shown && queue.length) {
            setTimeout(flush, 0);
        }
    }
    suppliers.forEach(function (id) {
        var url = new URL(window.location.href);
        url.searchParams.set('_load', '1');
        url.searchParams.set('_supplier', id);
        fetch(url.toString(), { headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin', cache: 'no-store' })
            .then(function (r) { return r.text().then(function (t) { return [t, parseInt(r.headers.get('X-Flight-Count') || '0', 10)]; }); })
            .then(function (res) { answered(res[0], res[1]); })
            .catch(function () { answered('', 0); });
    });
})();
</script>
@endsection
