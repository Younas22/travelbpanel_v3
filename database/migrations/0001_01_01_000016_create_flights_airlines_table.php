<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `flights_airlines` was created by hand in MySQL before it had a migration. This is its
 * original structure; columns added later come from their own migrations.
 * Skipped where the table already exists, so existing databases are untouched.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('flights_airlines')) {
            return;
        }

        // Legacy definitions (zero-date defaults etc.) that strict mode rejects.
        $mode = DB::selectOne('SELECT @@SESSION.sql_mode AS m')->m;
        DB::statement("SET SESSION sql_mode = ''");

        try {
            DB::statement(<<<'SQL'
CREATE TABLE `flights_airlines` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(255) DEFAULT NULL,
  `code` varchar(255) DEFAULT NULL,
  `iata` varchar(255) DEFAULT NULL,
  `sign` varchar(255) DEFAULT NULL,
  `country` varchar(255) DEFAULT NULL,
  `status` enum('1','0') NOT NULL DEFAULT '1',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
SQL);
        } finally {
            DB::statement('SET SESSION sql_mode = ?', [$mode]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('flights_airlines');
    }
};
