<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `currencies` was created by hand in MySQL before it had a migration. This is its
 * original structure; columns added later come from their own migrations.
 * Skipped where the table already exists, so existing databases are untouched.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('currencies')) {
            return;
        }

        // Legacy definitions (zero-date defaults etc.) that strict mode rejects.
        $mode = DB::selectOne('SELECT @@SESSION.sql_mode AS m')->m;
        DB::statement("SET SESSION sql_mode = ''");

        try {
            DB::statement(<<<'SQL'
CREATE TABLE `currencies` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `currency_name` varchar(3) NOT NULL,
  `currency_country` varchar(255) NOT NULL,
  `currency_default` enum('0','1') NOT NULL DEFAULT '0',
  `currency_status` enum('0','1') NOT NULL DEFAULT '0',
  `currency_rate` varchar(255) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
SQL);
        } finally {
            DB::statement('SET SESSION sql_mode = ?', [$mode]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('currencies');
    }
};
