<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The agent's own fee (User::agent_markup) was only shown on the flight
 * checkout and never stored, so invoices and booking lists could not show
 * fare + fee = total. Store it per booking, in the booking's currency
 * (booking_currency_origin), like booking_fare_base.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('flights_booking', 'agent_fee')) {
            // The table has a zero-date updated_at default that strict mode rejects on ALTER.
            $mode = DB::selectOne('SELECT @@SESSION.sql_mode AS m')->m;
            DB::statement("SET SESSION sql_mode = ''");
            try {
                DB::statement('ALTER TABLE `flights_booking` ADD COLUMN `agent_fee` DECIMAL(12,2) NULL DEFAULT NULL AFTER `booking_fare_base`');
            } finally {
                DB::statement('SET SESSION sql_mode = ?', [$mode]);
            }
        }

        // Best-effort backfill: agent bookings made since the fee feature
        // existed (2026-11-07) get the agent's current fee.
        $agents = User::where('user_type', User::TYPE_AGENT)->where('agent_markup', '>', 0)->get()->keyBy('id');
        if ($agents->isEmpty()) {
            return;
        }

        DB::table('flights_booking')
            ->whereIn('agent_id', $agents->keys())
            ->whereNull('agent_fee')
            ->where('created_at', '>=', '2026-11-07')
            ->orderBy('id')
            ->get(['id', 'agent_id', 'booking_currency_origin'])
            ->each(function ($b) use ($agents) {
                $fee = $agents[$b->agent_id]->agentMarkupIn($b->booking_currency_origin ?: 'USD');
                DB::table('flights_booking')->where('id', $b->id)->update(['agent_fee' => $fee]);
            });
    }

    public function down(): void
    {
        if (Schema::hasColumn('flights_booking', 'agent_fee')) {
            DB::statement("SET SESSION sql_mode = ''");
            DB::statement('ALTER TABLE `flights_booking` DROP COLUMN `agent_fee`');
        }
    }
};
