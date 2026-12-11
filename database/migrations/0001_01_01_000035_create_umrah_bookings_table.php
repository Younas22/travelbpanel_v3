<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `umrah_bookings` was created by hand in MySQL before it had a migration. This is its
 * original structure; columns added later come from their own migrations.
 * Skipped where the table already exists, so existing databases are untouched.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('umrah_bookings')) {
            return;
        }

        // Legacy definitions (zero-date defaults etc.) that strict mode rejects.
        $mode = DB::selectOne('SELECT @@SESSION.sql_mode AS m')->m;
        DB::statement("SET SESSION sql_mode = ''");

        try {
            DB::statement(<<<'SQL'
CREATE TABLE `umrah_bookings` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `booking_code_ref` varchar(225) NOT NULL,
  `booking_status_flag` enum('confirmed','pending','cancelled') NOT NULL DEFAULT 'pending',
  `booking_pnr` varchar(255) DEFAULT NULL,
  `booking_fare_base` varchar(225) NOT NULL DEFAULT '0',
  `umrah_id` int(11) NOT NULL,
  `umrah_name` varchar(255) NOT NULL,
  `user_first_name` varchar(255) NOT NULL,
  `user_last_name` varchar(255) NOT NULL,
  `user_email` varchar(255) NOT NULL,
  `user_phone` varchar(100) NOT NULL,
  `user_country` varchar(100) DEFAULT NULL,
  `booking_guest` longtext DEFAULT NULL,
  `booking_nationality_code` varchar(100) DEFAULT NULL,
  `search_params` longtext DEFAULT NULL,
  `booking_adult_count` int(11) NOT NULL DEFAULT 0,
  `booking_child_count` int(11) NOT NULL DEFAULT 0,
  `infant_count` int(11) NOT NULL DEFAULT 0,
  `adult_price` decimal(10,2) NOT NULL DEFAULT 0.00,
  `child_price` decimal(10,2) DEFAULT 0.00,
  `infant_price` decimal(10,2) DEFAULT 0.00,
  `total_price` decimal(10,2) NOT NULL DEFAULT 0.00,
  `booking_currency_origin` varchar(225) NOT NULL DEFAULT 'USD',
  `booking_data` longtext DEFAULT NULL,
  `booking_response_json` longtext DEFAULT NULL,
  `booking_response_error` longtext DEFAULT NULL,
  `booking_payment_state` enum('paid','unpaid','refunded') NOT NULL DEFAULT 'unpaid',
  `booking_supplier_name` varchar(150) NOT NULL DEFAULT '',
  `module` varchar(225) NOT NULL DEFAULT 'umrah',
  `booking_txn_id` varchar(225) DEFAULT NULL,
  `booking_user_data` text NOT NULL,
  `booking_payment_gateway` varchar(225) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `booking_ref` (`booking_code_ref`),
  KEY `umrah_id` (`umrah_id`),
  KEY `status` (`booking_status_flag`),
  KEY `payment_status` (`booking_payment_state`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
SQL);
        } finally {
            DB::statement('SET SESSION sql_mode = ?', [$mode]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('umrah_bookings');
    }
};
