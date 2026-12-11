<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Columns that were added to languages by hand in MySQL (text direction and
 * the default-language flag, used e.g. by 2026_10_29_000001). Skipped where
 * they already exist, so existing data is untouched.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('languages', 'is_default')) {
            return;
        }

        Schema::table('languages', function (Blueprint $table) {
            $table->enum('direction', ['ltr', 'rtl'])->default('ltr')->after('native_name');
            $table->boolean('is_default')->default(false)->after('direction');
        });

        DB::statement('ALTER TABLE `languages` MODIFY `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP');
        DB::statement('ALTER TABLE `languages` MODIFY `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP');

        // New database: English is the default language
        if (!DB::table('languages')->where('is_default', 1)->exists()) {
            DB::table('languages')->where('code', 'en')->update(['is_default' => 1]);
        }
    }

    public function down(): void
    {
        Schema::table('languages', function (Blueprint $table) {
            $table->dropColumn(['direction', 'is_default']);
        });
    }
};
