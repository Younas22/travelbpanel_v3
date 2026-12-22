@extends('admin-nova.layouts.app')

@section('title', 'Reports — Users')

@section('content')
<div class="tbp-bookings-page rp-page">
    @include('admin-nova.reports._head', [
        'title' => 'User report', 'subtitle' => 'Customers and agents: registrations, bookings and spend',
        'filters' => [
            'type' => ['Users', 'bi-people', ['customer' => 'Customers', 'agent' => 'Agents']],
            'joined' => ['Registered', 'bi-person-plus', ['' => 'Any time', 'range' => 'In the date range']],
            'status' => ['Account', 'bi-toggle-on', ['' => 'All accounts', 'active' => 'Active', 'inactive' => 'Inactive']],
        ],
        'searchPlaceholder' => 'Name, email, phone…',
    ])

    @include('admin-nova.reports._kpis', ['kpis' => [
        ['label' => 'Customers', 'icon' => 'bi-people', 'value' => number_format($summary['customers']), 'note' => number_format($summary['new_customers']) . ' new in range'],
        ['label' => 'Agents', 'icon' => 'bi-briefcase', 'value' => number_format($summary['agents']), 'note' => number_format($summary['new_agents']) . ' new in range'],
        ['label' => 'Booked in range', 'icon' => 'bi-journal-check', 'value' => number_format($summary['booked']), 'note' => 'of ' . number_format($summary['listed']) . ' listed'],
    ]])

    <section class="tbp-bookings-card">
        <div class="tbp-bookings-list-head"><h2>{{ $type === 'agent' ? 'Agents' : 'Customers' }} <span>{{ number_format($rows->total()) }} total</span></h2></div>
        <div class="tbp-bookings-table-wrap">
            <table class="tbp-bookings-table">
                <thead><tr><th>Name</th><th>Contact</th><th>Country</th><th>Account</th><th>Bookings</th><th>Confirmed</th><th class="rp-num">Spent ({{ $baseCurrency }})</th><th>Joined</th><th>Last active</th></tr></thead>
                <tbody>
                @forelse($rows as $r)
                    <tr>
                        <td><b>{{ $r['name'] ?: '—' }}</b>@if($r['tier'])<small class="rp-sub">{{ ucfirst($r['tier']) }}</small>@endif</td>
                        <td>{{ $r['email'] }}<small class="rp-sub">{{ $r['phone'] }}</small></td>
                        <td>{{ $r['country'] ?: '—' }}</td>
                        <td><span class="tbp-bookings-status is-{{ $r['status'] === 'active' ? 'confirmed' : 'cancelled' }}">{{ ucfirst($r['status'] ?: '—') }}</span></td>
                        <td>{{ number_format($r['bookings']) }}</td>
                        <td>{{ number_format($r['confirmed']) }}</td>
                        <td class="rp-num"><b>{{ number_format($r['spent'], 2) }}</b></td>
                        <td>{{ optional($r['joined'])->format('M j, Y') }}</td>
                        <td>{{ $r['last_activity'] ? \Illuminate\Support\Carbon::parse($r['last_activity'])->diffForHumans() : '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="rp-empty">No users found.</td></tr>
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
