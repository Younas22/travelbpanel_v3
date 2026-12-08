<?php

namespace App\Http\Controllers\Agent;

use App\Http\Controllers\Controller;
use App\Models\AgentTopupRequest;
use App\Models\AgentWalletTransaction;
use App\Models\User;
use App\Services\MailService;
use Illuminate\Http\Request;

class WalletController extends Controller
{
    public function index()
    {
        $agent  = auth()->user();
        $wallet = $agent->wallet;
        $recentTransactions = AgentWalletTransaction::byAgent($agent->id)->latest()->take(10)->get();

        return view('agent.wallet.index', compact('agent', 'wallet', 'recentTransactions'));
    }

    public function transactions(Request $request)
    {
        $agent = auth()->user();
        $query = AgentWalletTransaction::byAgent($agent->id);

        if ($request->filled('type')) {
            $query->where('type', $request->type);
        }

        // Booking = debited/credited for an actual flight/hotel/tour/umrah
        // booking (booking_type is set); Others = everything else (manual
        // admin credit/debit, zero-outs, approved top-ups).
        if ($request->filled('category')) {
            if ($request->category === 'booking') {
                $query->whereNotNull('booking_type');
            } elseif ($request->category === 'others') {
                $query->whereNull('booking_type');
            }
        }

        if ($request->filled('month') && $request->filled('year')) {
            $query->whereMonth('created_at', $request->month)->whereYear('created_at', $request->year);
        } elseif ($request->filled('year')) {
            $query->whereYear('created_at', $request->year);
        }

        if ($request->filled('from') && $request->filled('to')) {
            $query->byDateRange($request->from, $request->to . ' 23:59:59');
        }

        $query->latest();

        // A "Download PDF" request prints the full filtered list (not just
        // one page) via the browser's print-to-PDF, same pattern already
        // used on the invoice pages elsewhere in this app.
        $isPrint = $request->boolean('print');
        $transactions = $isPrint ? $query->get() : $query->paginate(20);

        $wallet = $agent->wallet;
        $currentYear = now()->year;
        $years = range($currentYear, $currentYear + 10);

        return view('agent.wallet.transactions', compact('agent', 'wallet', 'transactions', 'years', 'isPrint'));
    }

    public function topupForm()
    {
        $agent = auth()->user();
        $wallet = $agent->wallet;
        $pendingRequest = AgentTopupRequest::byAgent($agent->id)->pending()->latest()->first();

        return view('agent.wallet.topup', compact('agent', 'wallet', 'pendingRequest'));
    }

    public function topupSubmit(Request $request)
    {
        $request->validate([
            'amount'         => 'required|numeric|min:100',
            'payment_method' => 'required|string|max:100',
            'note'           => 'nullable|string|max:500',
            'payment_proof'  => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:2048',
        ]);

        $agent = auth()->user();

        if (AgentTopupRequest::byAgent($agent->id)->pending()->exists()) {
            return back()->with('error', 'You already have a pending top-up request. Please wait for it to be reviewed.');
        }

        $proofPath = null;
        if ($request->hasFile('payment_proof')) {
            $proofPath = $request->file('payment_proof')->store('topup-proofs', 'public');
        }

        // The form collects the amount in whatever currency the site is
        // currently showing (activeCurrency()), but the wallet itself — and
        // admin's approve flow, which credits $topupRequest->amount as-is —
        // always deals in the wallet's own currency. Convert once here so
        // storage stays consistent no matter what currency was on screen.
        $walletCurrency  = walletCurrency($agent->wallet);
        $activeCurrency  = activeCurrency();
        $enteredCurrency = $activeCurrency->currency_name ?? $walletCurrency;
        $amount = $enteredCurrency !== $walletCurrency
            ? convertCurrency($request->amount, $enteredCurrency, $walletCurrency)
            : (float) $request->amount;

        $topup = AgentTopupRequest::create([
            'agent_id'       => $agent->id,
            'amount'         => $amount,
            'payment_method' => $request->payment_method,
            'payment_proof'  => $proofPath,
            'note'           => $request->note,
            'status'         => 'pending',
        ]);

        $this->notifyAdminOfTopup($topup, $agent, (float) $request->amount, $enteredCurrency, $walletCurrency);

        return redirect()->route('agent.wallet.index')
                         ->with('success', 'Top-up request submitted. Admin will review shortly.');
    }

    /**
     * Email the admin that an agent asked for a top-up: who, how much, how paid.
     * Goes to the site's contact email (as other admin notices do), else to the
     * admin accounts. A mail failure never blocks the request itself.
     */
    private function notifyAdminOfTopup(AgentTopupRequest $topup, User $agent, float $enteredAmount, string $enteredCurrency, string $walletCurrency): void
    {
        try {
            $to = array_filter([getSetting('contact_email', 'contact', '')]);
            if (! $to) {
                $to = User::admins()->pluck('email')->filter()->all();
            }
            if (! $to) {
                return;
            }

            $e = fn ($v) => e((string) $v);
            $businessName = getSetting('business_name', 'main', 'Travel Booking Panel');
            $agentName    = trim($agent->first_name . ' ' . $agent->last_name);
            $walletAmount = $walletCurrency . ' ' . number_format($topup->amount, 2);
            $amountLine   = $enteredCurrency !== $walletCurrency
                ? $enteredCurrency . ' ' . number_format($enteredAmount, 2) . " (≈ {$walletAmount})"
                : $walletAmount;
            $reviewUrl = route('admin.topup.show', $topup);

            $rows = [
                'Agent'          => $agentName ?: $agent->email,
                'Agent Code'     => $agent->agent_code ?: '—',
                'Company'        => $agent->company_name ?: '—',
                'Email'          => $agent->email,
                'Amount'         => $amountLine,
                'Payment Method' => $topup->payment_method,
                'Note'           => $topup->note ?: '—',
                'Payment Proof'  => $topup->payment_proof ? 'Attached (view in admin panel)' : 'Not attached',
                'Submitted'      => $topup->created_at->format('d M Y, h:i A'),
            ];
            $rowsHtml = '';
            foreach ($rows as $label => $value) {
                $rowsHtml .= "<tr><td style='padding:8px 12px;color:#666;font-size:14px;border-bottom:1px solid #eee;width:40%;'>{$label}</td>"
                    . "<td style='padding:8px 12px;color:#222;font-size:14px;border-bottom:1px solid #eee;font-weight:600;'>{$e($value)}</td></tr>";
            }

            $html = "
            <div style='font-family:Arial,sans-serif;max-width:600px;margin:0 auto;border:1px solid #e0e0e0;border-radius:8px;overflow:hidden;'>
                <div style='background:#0077BE;padding:20px 32px;'>
                    <h2 style='color:#fff;margin:0;font-size:20px;'>New Wallet Top-up Request</h2>
                </div>
                <div style='padding:28px 32px;'>
                    <p style='font-size:15px;color:#333;margin-top:0;'><strong>{$e($agentName ?: $agent->email)}</strong> has requested a wallet top-up of <strong>{$e($amountLine)}</strong>.</p>
                    <table style='width:100%;border-collapse:collapse;margin:16px 0;'>{$rowsHtml}</table>
                    <div style='text-align:center;margin:28px 0 8px;'>
                        <a href='{$e($reviewUrl)}' style='background:#0077BE;color:#fff;padding:12px 32px;border-radius:6px;text-decoration:none;font-weight:bold;font-size:15px;'>Review Request</a>
                    </div>
                </div>
                <div style='background:#f5f5f5;padding:16px 32px;text-align:center;'>
                    <p style='font-size:12px;color:#999;margin:0;'>© " . date('Y') . " {$e($businessName)}</p>
                </div>
            </div>";

            MailService::send([
                'to'       => array_values($to),
                'reply_to' => [$agent->email],
                'subject'  => "Top-up request: {$amountLine} from " . ($agentName ?: $agent->email),
                'html'     => $html,
            ]);
        } catch (\Throwable $ex) {
            \Log::error('Top-up admin notification failed: ' . $ex->getMessage(), ['topup_id' => $topup->id]);
        }
    }

    public function dismissZeroNotice(AgentWalletTransaction $transaction)
    {
        abort_unless($transaction->agent_id === auth()->id(), 403);

        $transaction->update(['seen_by_agent' => now()]);

        return back();
    }
}
