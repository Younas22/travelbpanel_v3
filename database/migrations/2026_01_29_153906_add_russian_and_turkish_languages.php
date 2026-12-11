<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $existing = DB::table('languages')->whereIn('code', ['ru', 'tr'])->pluck('code')->all();

        $rows = array_filter([
            [
                'code' => 'ru',
                'name' => 'Russian',
                'native_name' => 'Русский',
                'status' => 1,
                'sort_order' => 3,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'code' => 'tr',
                'name' => 'Turkish',
                'native_name' => 'Türkçe',
                'status' => 1,
                'sort_order' => 4,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ], fn ($row) => !in_array($row['code'], $existing, true));

        if ($rows) {
            DB::table('languages')->insert(array_values($rows));
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('languages')->whereIn('code', ['ru', 'tr'])->delete();
    }
};
