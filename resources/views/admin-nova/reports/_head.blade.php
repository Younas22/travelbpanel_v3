{{-- Reports: title and the filter bar (date range + page filters + search + CSV).
     Expects: $title, $subtitle, $reportKey, $rangeFrom, $rangeTo; optional $filters =
     [name => [label, icon, [value => text]]], $searchPlaceholder, $noExport. --}}
@php
    $rpRange = request('range', request()->filled(['from', 'to']) ? 'custom' : '30');
    $rpPresets = ['1' => 'Today', '7' => 'Last 7 days', '30' => 'Last 30 days', '90' => 'Last 90 days', '365' => 'Last 12 months', 'all' => 'All time', 'custom' => 'Custom range'];
    $filters = $filters ?? [];
@endphp

<div class="tbp-bookings-top">
    <div class="tbp-bookings-title">
        <h1>{{ $title }}</h1>
        <p>{{ $subtitle }} <span class="rp-range-note"><i class="bi bi-calendar3"></i> {{ $rpRange === 'all' ? 'All time' : $rangeFrom->format('M j, Y') . ' – ' . $rangeTo->format('M j, Y') }}</span></p>
    </div>
</div>

<form method="GET" action="{{ url()->current() }}" class="rp-filters" data-rp-filters>
    <label class="tbp-bookings-field"><span>Date range</span>
        <span class="tbp-bookings-control"><i class="bi bi-calendar-range"></i>
            <select name="range" data-rp-range>
                @foreach($rpPresets as $v => $l)
                    <option value="{{ $v }}" @selected($rpRange === (string) $v)>{{ $l }}</option>
                @endforeach
            </select></span></label>
    <label class="tbp-bookings-field rp-custom" @if($rpRange !== 'custom') hidden @endif data-rp-custom><span>From</span>
        <span class="tbp-bookings-control"><i class="bi bi-calendar"></i><input type="date" name="from" value="{{ $rangeFrom->toDateString() }}"></span></label>
    <label class="tbp-bookings-field rp-custom" @if($rpRange !== 'custom') hidden @endif data-rp-custom><span>To</span>
        <span class="tbp-bookings-control"><i class="bi bi-calendar"></i><input type="date" name="to" value="{{ $rangeTo->toDateString() }}"></span></label>

    @foreach($filters as $name => [$label, $icon, $options])
        <label class="tbp-bookings-field"><span>{{ $label }}</span>
            <span class="tbp-bookings-control"><i class="bi {{ $icon }}"></i>
                <select name="{{ $name }}">
                    @foreach($options as $v => $l)
                        <option value="{{ $v }}" @selected((string) request($name, array_key_first($options)) === (string) $v)>{{ $l }}</option>
                    @endforeach
                </select></span></label>
    @endforeach

    @isset($searchPlaceholder)
        <label class="tbp-bookings-field rp-search"><span>Search</span>
            <span class="tbp-bookings-control"><i class="bi bi-search"></i>
                <input type="text" name="q" value="{{ request('q') }}" placeholder="{{ $searchPlaceholder }}"></span></label>
    @endisset

    <div class="rp-filter-actions">
        <button type="submit" class="tbp-bookings-btn is-primary"><i class="bi bi-funnel"></i> Apply</button>
        <a href="{{ url()->current() }}" class="tbp-bookings-btn"><i class="bi bi-arrow-counterclockwise"></i> Reset</a>
        @empty($noExport)
            <a href="{{ request()->fullUrlWithQuery(['export' => 'csv', 'page' => null]) }}" class="tbp-bookings-btn rp-export"><i class="bi bi-download"></i> Export CSV</a>
        @endempty
    </div>
</form>
