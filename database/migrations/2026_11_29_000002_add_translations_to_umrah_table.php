<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Per-language Description / Policy for Umrah packages: {"en": {"desc": "...", "policy": "..."}, "ar": {...}}
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('umrah', 'translations')) {
            // Old rows use zero-date timestamp defaults, which strict mode rejects on ALTER
            DB::statement("SET SESSION sql_mode = REPLACE(REPLACE(@@SESSION.sql_mode, 'NO_ZERO_DATE', ''), 'NO_ZERO_IN_DATE', '')");
            Schema::table('umrah', function (Blueprint $table) {
                $table->json('translations')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('umrah', 'translations')) {
            Schema::table('umrah', fn (Blueprint $table) => $table->dropColumn('translations'));
        }
    }
};
