<?php

namespace App\Http\Controllers\Agent;

use App\Http\Controllers\Controller;
use App\Models\Hotel;
use App\Models\Tour;
use App\Models\Umrah;
use App\Models\HotelBooking;
use App\Models\FlightBooking;
use App\Models\TourBooking;
use App\Models\UmrahBooking;
use App\Models\AgentWalletTransaction;

class DashboardController extends Controller
{
    public function index()
    {
        $agent  = auth()->user();
        $wallet = $agent->wallet;
        $agentId = $agent->id;

        // Booking counts
        $stats = [
            'hotels'        => HotelBooking::where('agent_id', $agentId)->count(),
            'flights'       => FlightBooking::where('agent_id', $agentId)->count(),
            'tours'         => TourBooking::where('agent_id', $agentId)->count(),
            'umrah'         => UmrahBooking::where('agent_id', $agentId)->count(),
            'total_hotels'  => Hotel::where('agent_id', $agentId)->count(),
            'total_tours'   => Tour::where('agent_id', $agentId)->count(),
            'total_umrah'   => Umrah::where('agent_id', $agentId)->count(),
        ];

        $stats['total'] = $stats['hotels'] + $stats['flights'] + $stats['tours'] + $stats['umrah'];

        // Fees earned: the agent's own fee on paid, not-cancelled flight bookings,
        // in the currency the dashboard shows (bookings store it in their own currency).
        $feeCurrency = activeCurrency()->currency_name ?? walletCurrency($wallet);
        $stats['fees_currency'] = $feeCurrency;
        $stats['fees_earned'] = FlightBooking::where('agent_id', $agentId)
            ->where('agent_fee', '>', 0)
            ->where('booking_payment_state', 'paid')
            ->whereNotIn('booking_status_flag', ['cancelled', 'refunded'])
            ->get()
            ->sum(fn ($b) => $b->amountsIn($feeCurrency)['fee']);

        // Recent bookings (merge all types)
        $recentHotels  = HotelBooking::where('agent_id', $agentId)->latest()->take(3)->get()->map(fn($b) => \App\Http\Controllers\Agent\BookingController::formatBooking($b, 'hotel'));
        $recentFlights = FlightBooking::where('agent_id', $agentId)->latest()->take(3)->get()->map(fn($b) => \App\Http\Controllers\Agent\BookingController::formatBooking($b, 'flight'));
        $recentTours   = TourBooking::where('agent_id', $agentId)->latest()->take(3)->get()->map(fn($b) => \App\Http\Controllers\Agent\BookingController::formatBooking($b, 'tour'));

        $recentBookings = collect(array_merge($recentHotels->all(), $recentFlights->all(), $recentTours->all()))
            ->sortByDesc('created_at')
            ->take(5);

        // Recent wallet transactions
        $recentTransactions = AgentWalletTransaction::byAgent($agentId)->latest()->take(5)->get();

        // Admin "Zero Out Balance" actions the agent hasn't acknowledged yet
        $zeroOutNotice = AgentWalletTransaction::byAgent($agentId)->unseenZeroOutNotices()->latest()->first();

        return view('agent.dashboard', compact('agent', 'wallet', 'stats', 'recentBookings', 'recentTransactions', 'zeroOutNotice'));
    }
}
