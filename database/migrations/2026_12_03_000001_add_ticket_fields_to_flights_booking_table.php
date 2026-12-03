<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Ticket issuance after payment: supplier order id, ticket numbers per traveller, raw issue response. */
return new class extends Migration
{
    public function up(): void
    {
        // old zero-date defaults on this table make ALTER fail in strict mode
        DB::statement("SET SESSION sql_mode = REPLACE(REPLACE(@@sql_mode, 'NO_ZERO_DATE', ''), 'NO_ZERO_IN_DATE', '')");

        Schema::table('flights_booking', function (Blueprint $table) {
            if (!Schema::hasColumn('flights_booking', 'booking_order_id')) {
                $table->string('booking_order_id', 255)->nullable()->after('booking_air_pnr');
            }
            if (!Schema::hasColumn('flights_booking', 'booking_ticket_numbers')) {
                $table->text('booking_ticket_numbers')->nullable()->after('booking_order_id');
            }
            if (!Schema::hasColumn('flights_booking', 'booking_ticket_response')) {
                $table->longText('booking_ticket_response')->nullable()->after('booking_ticket_numbers');
            }
            if (!Schema::hasColumn('flights_booking', 'booking_ticketed_at')) {
                $table->timestamp('booking_ticketed_at')->nullable()->after('booking_ticket_response');
            }
        });
    }

    public function down(): void
    {
        DB::statement("SET SESSION sql_mode = REPLACE(REPLACE(@@sql_mode, 'NO_ZERO_DATE', ''), 'NO_ZERO_IN_DATE', '')");

        Schema::table('flights_booking', function (Blueprint $table) {
            foreach (['booking_ticketed_at', 'booking_ticket_response', 'booking_ticket_numbers', 'booking_order_id'] as $col) {
                if (Schema::hasColumn('flights_booking', $col)) $table->dropColumn($col);
            }
        });
    }
};
