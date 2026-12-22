<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('webbeds:import-cities {--seconds=50}', function () {
    $result = app(\App\Services\WebbedsCityImporter::class)->runBatch((int) $this->option('seconds'), 'console');
    $this->info($result['message'] ?? json_encode($result));
})->purpose('Import due WebBeds cities (hotels) into database/webbeds.db for a time-limited batch');

// PKFARE issues tickets in the background: pick up the ticket numbers of paid bookings still waiting
// (needs the scheduler cron: * * * * * php artisan schedule:run)
Artisan::command('flights:sync-tickets', function () {
    $ctrl = app(\App\Http\Controllers\FlightsController::class);
    $done = 0;
    \App\Models\FlightBooking::whereNull('booking_ticketed_at')->whereNotNull('booking_order_id')
        ->where('booking_status_flag', '!=', 'cancelled')->where('created_at', '>', now()->subDays(7))
        ->get()->filter->ticketPending()
        ->each(function ($b) use ($ctrl, &$done) { if ($ctrl->syncSupplierTicket($b)) $done++; });
    $this->info("Tickets received: $done");
})->purpose('Fetch ticket numbers for flight bookings whose ticket is still being issued (PKFARE)');

\Illuminate\Support\Facades\Schedule::command('flights:sync-tickets')->everyFiveMinutes()->withoutOverlapping();
