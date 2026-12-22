@extends('admin-nova.layouts.app')

@section('title', 'Reports — Search logs')

@section('content')
<div class="tbp-bookings-page rp-page">
    @include('admin-nova.reports._head', [
        'title' => 'Search logs', 'subtitle' => 'What visitors, customers and agents searched for (search form values only)',
        'filters' => [
            'module' => ['Service', 'bi-grid', ['' => 'All services', 'flight' => 'Flights', 'hotel' => 'Hotels', 'umrah' => 'Umrah']],
            'user_type' => ['Searched by', 'bi-person', ['' => 'Everyone', 'guest' => 'Guests', 'customer' => 'Customers', 'agent' => 'Agents', 'admin' => 'Admins']],
        ],
        'searchPlaceholder' => 'City / airport, email, IP…',
    ])

    @include('admin-nova.reports._kpis', ['kpis' => [
        ['label' => 'Total searches', 'icon' => 'bi-search', 'value' => number_format($summary['total'])],
        ['label' => 'Flight searches', 'icon' => 'bi-airplane', 'value' => number_format($summary['flight'])],
        ['label' => 'Hotel searches', 'icon' => 'bi-building', 'value' => number_format($summary['hotel'])],
        ['label' => 'Umrah searches', 'icon' => 'bi-moon-stars', 'value' => number_format($summary['umrah'])],
        ['label' => 'By guests', 'icon' => 'bi-person-dash', 'value' => number_format($summary['guests'])],
    ]])

    @if($topRoutes->isNotEmpty())
        <section class="tbp-bookings-card">
            <div class="tbp-bookings-list-head"><h2>Most searched</h2></div>
            <div class="rp-chips">
                @foreach($topRoutes as $r)
                    <span class="rp-chip"><i class="bi {{ ['flight' => 'bi-airplane', 'hotel' => 'bi-building', 'umrah' => 'bi-moon-stars'][$r->module] ?? 'bi-search' }}"></i>
                        {{ $r->origin ? $r->origin . ' → ' : '' }}{{ $r->destination ?: '—' }} <b>{{ number_format($r->total) }}</b></span>
                @endforeach
            </div>
        </section>
    @endif

    <section class="tbp-bookings-card">
        <div class="tbp-bookings-list-head"><h2>Searches <span>{{ number_format($rows->total()) }} total</span></h2></div>
        <div class="tbp-bookings-table-wrap">
            <table class="tbp-bookings-table">
                <thead><tr><th>Date</th><th>Service</th><th>Route / destination</th><th>Dates</th><th>Travellers</th><th>Details</th><th>Searched by</th><th>IP</th></tr></thead>
                <tbody>
                @forelse($rows as $r)
                    @php $p = json_decode($r->params ?? '', true) ?: []; @endphp
                    <tr>
                        <td>{{ \Illuminate\Support\Carbon::parse($r->created_at)->format('M j, Y H:i') }}</td>
                        <td><span class="tbp-bookings-type is-{{ $r->module }}">{{ ucfirst($r->module) }}</span></td>
                        <td><b>{{ $r->origin ? $r->origin . ' → ' : '' }}{{ $r->destination ?: '—' }}</b></td>
                        <td>{{ $r->date_from ? \Illuminate\Support\Carbon::parse($r->date_from)->format('M j, Y') : '—' }}@if($r->date_to)<small class="rp-sub">to {{ \Illuminate\Support\Carbon::parse($r->date_to)->format('M j, Y') }}</small>@endif</td>
                        <td>{{ $r->adults }} A @if($r->children) · {{ $r->children }} C @endif @if($r->infants) · {{ $r->infants }} I @endif</td>
                        <td>{{ collect([$r->trip_type ? ucfirst($r->trip_type) : null, $r->cabin ? ucwords(str_replace('_', ' ', $r->cabin)) : null])->filter()->implode(' · ') }}
                            @foreach($p as $k => $v)<small class="rp-sub">{{ ucwords(str_replace('_', ' ', $k)) }}: {{ is_array($v) ? implode(', ', $v) : $v }}</small>@endforeach</td>
                        <td>{{ trim($r->first_name . ' ' . $r->last_name) ?: ($r->email ?: 'Guest') }}<small class="rp-sub">{{ ucfirst($r->user_type) }}</small></td>
                        <td class="rp-mono">{{ $r->ip_address }}</td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="rp-empty">No searches logged in this period. Searches are recorded from now on.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @include('admin-nova.partials._tbp-pagination', ['paginator' => $rows])
    </section>
</div>
@endsection

@push('scripts')
    @include('admin-nova.reports._scripts')
@endpush
