@extends('common.layout')
@section('page_class', 'view-hotel-details')
@section('content')
{{-- Skeleton shown while the hotel details load (see HotelController::details) --}}
@php
    $fmt = function ($d) { try { return \Carbon\Carbon::createFromFormat('d-m-Y', $d)->format('D, d M Y'); } catch (\Throwable $e) { try { return \Carbon\Carbon::parse($d)->format('D, d M Y'); } catch (\Throwable $e) { return $d; } } };
@endphp
<div class="fl-skel-page sk-list-page" aria-busy="true">
    <div class="sk-list-head">
        <h1 dir="auto">{{ $name }}</h1>
        <p>{{ $fmt($checkin) }} – {{ $fmt($checkout) }} · {{ $guests }} {{ $guests > 1 ? 'guests' : 'guest' }}</p>
    </div>

    @include('common.skeleton-status', ['icon' => 'fa-hotel', 'msgs' => ['Loading hotel details…', 'Checking available rooms and rates…', 'Almost there…']])

    <div aria-hidden="true">
        <div class="sk-det-gallery"><span class="sk sk-det-main"></span><span class="sk"></span><span class="sk"></span><span class="sk"></span><span class="sk"></span></div>
        <div class="sk-det-body">
            <div class="sk-det-info">
                <span class="sk sk-title"></span>
                <span class="sk sk-line"></span><span class="sk sk-line"></span><span class="sk sk-line is-short"></span>
                <div class="sk-list-chips"><span class="sk sk-chip"></span><span class="sk sk-chip"></span><span class="sk sk-chip"></span><span class="sk sk-chip"></span></div>
            </div>
            <aside class="fl-skel-panel sk-det-side"><span class="sk sk-title"></span><span class="sk sk-line"></span><span class="sk sk-line is-short"></span><span class="sk sk-book"></span></aside>
        </div>
        <div class="sk-list-cards">
            @for($r = 0; $r < 3; $r++)
                <article class="sk-list-card" style="--i: {{ $r }}">
                    <span class="sk sk-list-img"></span>
                    <div class="sk-list-body"><span class="sk sk-list-title"></span><span class="sk sk-line"></span><span class="sk sk-line is-short"></span><div class="sk-list-chips"><span class="sk sk-chip"></span><span class="sk sk-chip"></span></div></div>
                    <div class="sk-list-price"><span class="sk sk-small"></span><span class="sk sk-amount"></span><span class="sk sk-book"></span></div>
                </article>
            @endfor
        </div>
    </div>
</div>

<script>
(function () {
    var url = new URL(window.location.href);
    url.searchParams.set('_load', '1');
    fetch(url.toString(), { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
        .then(function () {
            if (window.skeletonStatusDone) window.skeletonStatusDone();
            setTimeout(function () { window.location.replace(window.location.href); }, 150);
        })
        .catch(function () { setTimeout(function () { window.location.reload(); }, 2000); });
})();
</script>
@endsection
