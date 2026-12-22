@extends('admin-nova.layouts.app')

@section('title', 'Reports — Overview')

@section('content')
@php
    $typeIcon = ['flight' => 'bi-airplane', 'hotel' => 'bi-building', 'tour' => 'bi-map', 'umrah' => 'bi-moon-stars'];
    $catIcon = ['booking' => 'bi-journal-text', 'auth' => 'bi-box-arrow-in-right', 'admin' => 'bi-gear', 'user' => 'bi-person'];
@endphp
<div class="tbp-bookings-page rp-page">
    @include('admin-nova.reports._head', ['title' => 'Reports', 'subtitle' => 'Business overview across bookings, agents, users and searches', 'noExport' => true])

    @include('admin-nova.reports._kpis')

    <div class="rp-grid">
        <section class="tbp-bookings-card rp-span-2">
            <div class="tbp-bookings-list-head"><h2>Bookings by service</h2>
                <a href="{{ route('admin.reports.bookings', request()->only('range', 'from', 'to')) }}" class="rp-link">Booking report <i class="bi bi-arrow-right"></i></a></div>
            <div class="tbp-bookings-table-wrap">
                <table class="tbp-bookings-table">
                    <thead><tr><th>Service</th><th>Total</th><th>Confirmed</th><th>Pending</th><th>Cancelled</th><th class="rp-num">Revenue ({{ $baseCurrency }})</th></tr></thead>
                    <tbody>
                    @foreach($byModule as $m)
                        <tr>
                            <td><span class="tbp-bookings-type is-{{ $m['type'] }}"><i class="bi {{ $typeIcon[$m['type']] ?? 'bi-journal' }}"></i> {{ ucfirst($m['type']) }}</span></td>
                            <td>{{ number_format($m['total']) }}</td>
                            <td>{{ number_format($m['confirmed']) }}</td>
                            <td>{{ number_format($m['pending']) }}</td>
                            <td>{{ number_format($m['cancelled']) }}</td>
                            <td class="rp-num"><b>{{ number_format($m['revenue'], 2) }}</b></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </section>

        <section class="tbp-bookings-card">
            <div class="tbp-bookings-list-head"><h2>Top agents</h2>
                <a href="{{ route('admin.reports.agents', request()->only('range', 'from', 'to')) }}" class="rp-link">Agent report <i class="bi bi-arrow-right"></i></a></div>
            <ul class="rp-rank">
                @forelse($topAgents as $i => $a)
                    <li><span class="rp-rank-no">{{ $i + 1 }}</span><span class="rp-rank-name">{{ $a['name'] }}<small>{{ $a['bookings'] }} booking{{ $a['bookings'] == 1 ? '' : 's' }}</small></span><b>{{ $baseCurrency }} {{ number_format($a['revenue'], 2) }}</b></li>
                @empty
                    <li class="rp-empty">No agent bookings in this period.</li>
                @endforelse
            </ul>
        </section>

        <section class="tbp-bookings-card">
            <div class="tbp-bookings-list-head"><h2>Most searched</h2>
                <a href="{{ route('admin.reports.search-logs', request()->only('range', 'from', 'to')) }}" class="rp-link">Search logs <i class="bi bi-arrow-right"></i></a></div>
            <ul class="rp-rank">
                @forelse($topRoutes as $i => $r)
                    <li><span class="rp-rank-no">{{ $i + 1 }}</span><span class="rp-rank-name">{{ $r->origin ? $r->origin . ' → ' : '' }}{{ $r->destination ?: '—' }}<small>{{ ucfirst($r->module) }}</small></span><b>{{ number_format($r->total) }}</b></li>
                @empty
                    <li class="rp-empty">No searches logged in this period.</li>
                @endforelse
            </ul>
        </section>

        <section class="tbp-bookings-card rp-span-2">
            <div class="tbp-bookings-list-head"><h2>Recent activity</h2>
                <a href="{{ route('admin.reports.activity-logs') }}" class="rp-link">Activity logs <i class="bi bi-arrow-right"></i></a></div>
            <ul class="rp-feed">
                @forelse($recent as $r)
                    <li>
                        <span class="rp-feed-icon is-{{ $r->category }}"><i class="bi {{ $catIcon[$r->category] ?? 'bi-dot' }}"></i></span>
                        <span class="rp-feed-text">{{ $r->description }}<small>{{ $r->user_name ?: ucfirst($r->user_type ?? 'guest') }} · {{ \Illuminate\Support\Carbon::parse($r->created_at)->diffForHumans() }}</small></span>
                    </li>
                @empty
                    <li class="rp-empty">No activity logged yet. New bookings, sign-ins and admin changes will appear here.</li>
                @endforelse
            </ul>
        </section>
    </div>
</div>
@endsection

@push('scripts')
    @include('admin-nova.reports._scripts')
@endpush
