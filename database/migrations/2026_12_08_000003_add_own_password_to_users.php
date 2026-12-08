<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * own_password = the person chose their own password (agent self-sign-up at
 * /agent/register). Approving such an agent keeps that password instead of
 * issuing and emailing a new one.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('users', 'own_password')) {
            Schema::table('users', function (Blueprint $table) {
                $table->boolean('own_password')->default(false)->after('password');
            });
        }

        // agents still waiting for a decision signed up themselves, with their own password
        DB::table('users')->where('user_type', 'agent')->whereIn('approval_status', ['pending', 'rejected'])->update(['own_password' => true]);
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'own_password')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('own_password');
            });
        }
    }
};
