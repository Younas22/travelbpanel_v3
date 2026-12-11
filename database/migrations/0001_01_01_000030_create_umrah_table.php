<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `umrah` was created by hand in MySQL before it had a migration. This is its
 * original structure; columns added later come from their own migrations.
 * Skipped where the table already exists, so existing databases are untouched.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('umrah')) {
            return;
        }

        // Legacy definitions (zero-date defaults etc.) that strict mode rejects.
        $mode = DB::selectOne('SELECT @@SESSION.sql_mode AS m')->m;
        DB::statement("SET SESSION sql_mode = ''");

        try {
            DB::statement(<<<'SQL'
CREATE TABLE `umrah` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(225) NOT NULL,
  `packege_type` varchar(225) NOT NULL,
  `currceny` varchar(225) NOT NULL,
  `price` varchar(225) NOT NULL,
  `duration` varchar(225) NOT NULL,
  `loaction` varchar(225) NOT NULL,
  `leaving_from` int(10) unsigned DEFAULT NULL,
  `going_to` int(10) unsigned DEFAULT NULL,
  `checkin_date` date DEFAULT NULL,
  `checkout_date` date DEFAULT NULL,
  `night_in_mekkah` int(11) DEFAULT NULL,
  `night_in_madina` int(11) DEFAULT NULL,
  `class` varchar(255) DEFAULT NULL,
  `desc` text NOT NULL,
  `exclusions` longtext DEFAULT NULL,
  `inclusions` longtext DEFAULT NULL,
  `policy` text NOT NULL,
  `featured` enum('0','1') NOT NULL DEFAULT '0',
  `status` enum('0','1') NOT NULL DEFAULT '0',
  `stars` varchar(225) NOT NULL,
  `rating` varchar(225) NOT NULL,
  `adults` varchar(225) NOT NULL,
  `childs` varchar(225) NOT NULL,
  `infants` varchar(225) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
SQL);
        } finally {
            DB::statement('SET SESSION sql_mode = ?', [$mode]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('umrah');
    }
};
