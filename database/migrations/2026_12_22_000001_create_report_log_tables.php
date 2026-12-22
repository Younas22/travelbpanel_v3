<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Admin reports: search logs (search form values only — never supplier results)
 * and activity logs (booking events + user / admin activity).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('search_logs')) {
            Schema::create('search_logs', function (Blueprint $table) {
                $table->id();
                $table->string('module', 20)->index();            // flight | hotel | umrah | tour
                $table->string('origin', 120)->nullable();
                $table->string('destination', 120)->nullable();
                $table->date('date_from')->nullable();
                $table->date('date_to')->nullable();
                $table->string('trip_type', 20)->nullable();
                $table->string('cabin', 30)->nullable();
                $table->unsignedSmallInteger('adults')->default(0);
                $table->unsignedSmallInteger('children')->default(0);
                $table->unsignedSmallInteger('infants')->default(0);
                $table->json('params')->nullable();                // other search form values
                $table->unsignedBigInteger('user_id')->nullable()->index();
                $table->string('user_type', 20)->default('guest'); // guest | customer | agent | admin
                $table->string('ip_address', 45)->nullable();
                $table->string('user_agent', 255)->nullable();
                $table->timestamp('created_at')->nullable()->index();
            });
        }

        if (!Schema::hasTable('activity_logs')) {
            Schema::create('activity_logs', function (Blueprint $table) {
                $table->id();
                $table->string('category', 20)->index();           // booking | auth | admin | user
                $table->string('action', 60)->index();             // created, status_changed, login, updated …
                $table->string('description', 500)->nullable();
                $table->string('subject_type', 30)->nullable();    // flight | hotel | tour | umrah | user …
                $table->unsignedBigInteger('subject_id')->nullable();
                $table->string('subject_ref', 80)->nullable()->index(); // booking reference, email …
                $table->json('properties')->nullable();            // old → new values (never passwords / card data)
                $table->unsignedBigInteger('user_id')->nullable()->index();
                $table->string('user_type', 20)->nullable();
                $table->string('user_name', 150)->nullable();
                $table->string('ip_address', 45)->nullable();
                $table->string('user_agent', 255)->nullable();
                $table->timestamp('created_at')->nullable()->index();
                $table->index(['subject_type', 'subject_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_logs');
        Schema::dropIfExists('search_logs');
    }
};
