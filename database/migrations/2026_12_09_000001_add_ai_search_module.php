<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * "Search with AI" as a switch in Admin → Modules: active = shown on the homepage
 * (next to Track Booking), inactive = hidden and the endpoint refuses requests.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!DB::table('modules')->where('slug', 'ai_search')->exists()) {
            DB::table('modules')->insert([
                'name'        => 'AI Search',
                'slug'        => 'ai_search',
                'description' => 'Search with AI on the homepage: flights, hotels, tours, umrah and track booking from a free-text request.',
                'status'      => 'active',
                'sort_order'  => ((int) DB::table('modules')->max('sort_order')) + 1,
                'created_at'  => now(),
                'updated_at'  => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('modules')->where('slug', 'ai_search')->delete();
    }
};
