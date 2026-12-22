@extends('admin-nova.layouts.app')

@section('title', 'Reports — Activity logs')

@section('content')
<div class="tbp-bookings-page rp-page">
    @include('admin-nova.reports._head', [
        'title' => 'Activity logs', 'subtitle' => 'Sign-ins, failed sign-ins, registrations and admin panel changes',
        'filters' => [
            'category' => ['Type', 'bi-grid', ['' => 'All activity', 'auth' => 'Sign-in / sign-out', 'admin' => 'Admin changes', 'user' => 'Registrations']],
            'user_type' => ['By', 'bi-person', ['' => 'Everyone', 'guest' => 'Guests', 'customer' => 'Customers', 'agent' => 'Agents', 'admin' => 'Admins']],
        ],
        'searchPlaceholder' => 'Name, email, page, IP…',
    ])
    @include('admin-nova.reports._log-table', ['listTitle' => 'Activity'])
</div>
@endsection

@push('scripts')
    @include('admin-nova.reports._scripts')
@endpush
