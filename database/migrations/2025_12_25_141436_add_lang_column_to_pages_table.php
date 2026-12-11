<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasColumn('pages', 'lang') || Schema::hasColumn('pages', 'en_content')) {
            return; // already added, or pages already restructured for multilang
        }

        Schema::table('pages', function (Blueprint $table) {
            $table->string('lang', 5)->default('en')->after('slug');
            $table->index('lang');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('pages', function (Blueprint $table) {
            $table->dropIndex(['lang']);
            $table->dropColumn('lang');
        });
    }
};
