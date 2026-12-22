@extends('admin-nova.layouts.app')

@section('title', 'Reports — Agents')

@section('content')
<div class="tbp-bookings-page rp-page">
    @include('admin-nova.reports._head', [
        'title' => 'Agent report', 'subtitle' => 'Bookings, revenue and wallet balance per agent',
        'filters' => ['status' => ['Approval', 'bi-patch-check', ['' => 'All agents', 'approved' => 'Approved', 'pending' => 'Pending', 'rejected' => 'Rejected']]],
        'searchPlaceholder' => 'Name, company, email, agent code…',
    ])

    @include('admin-nova.reports._kpis', ['kpis' => [
        ['label' => 'Agents', 'icon' => 'bi-briefcase', 'value' => number_format($totals['agents'])],
        ['label' => 'Agents with bookings', 'icon' => 'bi-person-check', 'value' => number_format($totals['active'])],
        ['label' => 'Agent bookings', 'icon' => 'bi-journal-text', 'value' => number_format($totals['bookings'])],
        ['label' => 'Agent revenue', 'icon' => 'bi-cash-stack', 'value' => $baseCurrency . ' ' . number_format($totals['revenue'], 2)],
    ]])

    <section class="tbp-bookings-card">
        <div class="tbp-bookings-list-head"><h2>Agents <span>{{ number_format($rows->total()) }} total</span></h2></div>
        <div class="tbp-bookings-table-wrap">
            <table class="tbp-bookings-table">
                <thead><tr><th>Agent</th><th>Status</th><th>Bookings</th><th>Confirmed</th><th>Cancelled</th><th class="rp-num">Revenue ({{ $baseCurrency }})</th><th class="rp-num">Wallet</th><th>Last booking</th></tr></thead>
                <tbody>
                @forelse($rows as $r)
                    <tr>
                        <td><b>{{ $r['name'] ?: '—' }}</b><small class="rp-sub">{{ $r['company'] }}{{ $r['code'] ? ' · ' . $r['code'] : '' }}</small><small class="rp-sub">{{ $r['email'] }}</small></td>
                        <td><span class="tbp-bookings-status is-{{ $r['status'] === 'approved' ? 'confirmed' : ($r['status'] === 'rejected' ? 'cancelled' : 'pending') }}">{{ ucfirst($r['status'] ?: '—') }}</span></td>
                        <td>{{ number_format($r['bookings']) }}</td>
                        <td>{{ number_format($r['confirmed']) }}</td>
                        <td>{{ number_format($r['cancelled']) }}</td>
                        <td class="rp-num"><b>{{ number_format($r['revenue'], 2) }}</b></td>
                        <td class="rp-num">{{ $r['wallet'] !== null ? $r['wallet_cur'] . ' ' . number_format($r['wallet'], 2) : '—' }}</td>
                        <td>{{ $r['last'] ? $r['last']->format('M j, Y') : '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="rp-empty">No agents found.</td></tr>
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
