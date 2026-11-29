<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Per-language Description / Policy for Tour packages: {"en": {"desc": "...", "policy": "..."}, ...}
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('tours', 'translations')) {
            DB::statement("SET SESSION sql_mode = REPLACE(REPLACE(@@SESSION.sql_mode, 'NO_ZERO_DATE', ''), 'NO_ZERO_IN_DATE', '')");
            Schema::table('tours', function (Blueprint $table) {
                $table->json('translations')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('tours', 'translations')) {
            DB::statement("SET SESSION sql_mode = REPLACE(REPLACE(@@SESSION.sql_mode, 'NO_ZERO_DATE', ''), 'NO_ZERO_IN_DATE', '')");
            Schema::table('tours', fn (Blueprint $table) => $table->dropColumn('translations'));
        }
    }
};
