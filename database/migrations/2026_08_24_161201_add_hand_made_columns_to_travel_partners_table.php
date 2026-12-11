<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Columns that were added to travel_partners by hand in MySQL. They must exist
 * before 2026_08_24_161202 (which adds the *_type columns after them).
 * Skipped where the columns already exist.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('travel_partners', 'discount_rate')) {
            return;
        }

        Schema::table('travel_partners', function (Blueprint $table) {
            $table->unsignedBigInteger('module_id')->nullable()->after('company_name');
            $table->enum('supplier_type', ['flight', 'hotel', 'tour', 'visa', 'umrah', 'manual'])->nullable()->default('hotel')->after('profile_image');
            $table->decimal('discount_rate', 5, 2)->default(0)->after('commission_rate');
            $table->decimal('b2c_markup', 5, 2)->default(0)->after('discount_rate');
            $table->decimal('b2b_markup', 5, 2)->default(0)->after('b2c_markup');

            $table->index('module_id', 'travel_partners_module_id_foreign');
        });
    }

    public function down(): void
    {
        Schema::table('travel_partners', function (Blueprint $table) {
            $table->dropIndex('travel_partners_module_id_foreign');
            $table->dropColumn(['module_id', 'supplier_type', 'discount_rate', 'b2c_markup', 'b2b_markup']);
        });
    }
};
