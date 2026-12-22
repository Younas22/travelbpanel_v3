@extends('admin-nova.layouts.app')

@section('title', 'Reports — Booking logs')

@section('content')
<div class="tbp-bookings-page rp-page">
    @include('admin-nova.reports._head', [
        'title' => 'Booking logs', 'subtitle' => 'Every booking event: created, paid, PNR, ticketed, confirmed, cancelled and refunded',
        'filters' => [
            'subject_type' => ['Service', 'bi-grid', ['' => 'All services', 'flight' => 'Flights', 'hotel' => 'Hotels', 'tour' => 'Tours', 'umrah' => 'Umrah']],
            'user_type' => ['By', 'bi-person', ['' => 'Everyone', 'guest' => 'Guests', 'customer' => 'Customers', 'agent' => 'Agents', 'admin' => 'Admins', 'system' => 'System']],
        ],
        'searchPlaceholder' => 'Booking reference, PNR, name, IP…',
    ])
    @include('admin-nova.reports._log-table', ['listTitle' => 'Booking events'])
</div>
@endsection

@push('scripts')
    @include('admin-nova.reports._scripts')
@endpush
