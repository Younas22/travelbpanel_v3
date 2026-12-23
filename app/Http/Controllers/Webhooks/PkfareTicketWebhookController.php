<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Http\Controllers\FlightsController;
use App\Models\FlightBooking;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * PKFARE TicketIssuanceNotify_V4: PKFARE POSTs here when a ticket is issued (ISSUED),
 * reissued / changed (CHANGED, Ticket_Reissued, Ticket_Change) or ticketing is REJECTED.
 *
 * The push is not signed, so its content is never trusted: only orderNum is used to find
 * our booking, and the real status + ticket numbers are read back from PKFARE OrderDetail
 * (same code as the 5-minute flights:sync-tickets job). A fake call can therefore change nothing.
 *
 * PKFARE expects {"errorCode":0,"errorMsg":"ok"} for every received notice, otherwise it retries.
 */
class PkfareTicketWebhookController extends Controller
{
    public function __invoke(Request $request)
    {
        $orderNum = trim((string) $request->input('orderNum', ''));
        $status   = (string) $request->input('status', '');
        $inform   = (string) $request->input('informType', '');

        // log only identifiers — the payload holds passport numbers and birthdays
        Log::info('PKFARE ticket notify', ['orderNum' => $orderNum, 'status' => $status, 'informType' => $inform, 'orderStatus' => $request->input('orderStatus')]);

        if ($orderNum !== '' && preg_match('/^\d{6,30}$/', $orderNum)) {
            $booking = FlightBooking::where('booking_order_id', $orderNum)->latest('id')->first();
            if ($booking && strtolower((string) $booking->booking_supplier_name) === 'pkfare') {
                try {
                    // already ticketed + a change / reissue notice → refresh the ticket numbers too
                    $force = $booking->booking_ticketed_at !== null && (strtoupper($status) === 'CHANGED' || in_array($inform, ['Ticket_Reissued', 'Ticket_Change'], true));
                    app(FlightsController::class)->syncSupplierTicket($booking, $force);
                } catch (\Throwable $e) {
                    Log::warning('PKFARE ticket notify: sync failed', ['orderNum' => $orderNum, 'error' => $e->getMessage()]);
                }
            }
        }

        return response()->json(['errorCode' => 0, 'errorMsg' => 'ok']);
    }
}
