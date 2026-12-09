@extends('common.layout')
@section('page_class', 'view-hotel-list')
@section('content')
{{-- Skeleton shown while the hotel search runs (see HotelController::search) --}}
@php
    $fmt = function ($d) { try { return \Carbon\Carbon::createFromFormat('d-m-Y', $d)->format('D, d M Y'); } catch (\Throwable $e) { try { return \Carbon\Carbon::parse($d)->format('D, d M Y'); } catch (\Throwable $e) { return $d; } } };
@endphp
<div class="fl-skel-page sk-list-page" aria-busy="true">
    <div class="fl-skel-search"><span class="sk sk-field"></span><span class="sk sk-field"></span><span class="sk sk-field"></span><span class="sk sk-field"></span><span class="sk sk-btn"></span></div>

    <div class="sk-list-head">
        <h1>{{ $city }}</h1>
        <p>{{ $fmt($checkin) }} – {{ $fmt($checkout) }} · {{ $guests }} {{ $guests > 1 ? 'guests' : 'guest' }}@if($rooms > 1) · {{ $rooms }} rooms @endif</p>
    </div>

    @include('common.skeleton-status', ['icon' => 'fa-hotel', 'msgs' => ['Searching the best hotels for you…', 'Checking rooms and rates…', 'Comparing prices across suppliers…', 'Almost there, preparing your results…']])

    @include('common.skeleton-list')
</div>

<script>
(function () {
    var url = new URL(window.location.href);
    url.searchParams.set('_load', '1');
    function done() {
        if (window.skeletonStatusDone) window.skeletonStatusDone();
        setTimeout(function () { window.location.replace(window.location.href); }, 150);
    }
    fetch(url.toString(), { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
        .then(done)
        .catch(function () { setTimeout(function () { window.location.reload(); }, 2000); });
})();
</script>
@endsection
