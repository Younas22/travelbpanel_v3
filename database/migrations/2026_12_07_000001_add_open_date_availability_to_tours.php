<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Open Date (daily available) tours. Existing tours stay "fixed" and keep
 * checkin_date / checkout_date as their schedule; open tours use the fields
 * below and every booking keeps the customer's own date in
 * tours_booking.departure_date (plus the chosen departure time).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tours', function (Blueprint $table) {
            if (!Schema::hasColumn('tours', 'availability_type')) {
                $table->enum('availability_type', ['fixed', 'open'])->default('fixed')->after('checkout_date');
                $table->date('availability_start_date')->nullable()->after('availability_type');
                $table->date('availability_end_date')->nullable()->after('availability_start_date');
                $table->string('available_days', 50)->nullable()->after('availability_end_date'); // JSON list of ISO weekdays 1 (Mon) – 7 (Sun)
                $table->string('departure_time', 255)->nullable()->after('available_days');      // JSON list of HH:MM
                $table->unsignedInteger('daily_capacity')->nullable()->after('departure_time');
                $table->unsignedInteger('min_participants')->nullable()->after('daily_capacity');
            }
        });

        Schema::table('tours_booking', function (Blueprint $table) {
            if (!Schema::hasColumn('tours_booking', 'departure_time')) {
                $table->string('departure_time', 10)->nullable()->after('return_date');
            }
        });
    }

    public function down(): void
    {
        Schema::table('tours', function (Blueprint $table) {
            $table->dropColumn(['availability_type', 'availability_start_date', 'availability_end_date', 'available_days', 'departure_time', 'daily_capacity', 'min_participants']);
        });
        Schema::table('tours_booking', function (Blueprint $table) {
            $table->dropColumn('departure_time');
        });
    }
};
