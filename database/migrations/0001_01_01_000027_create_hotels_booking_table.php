<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `hotels_booking` was created by hand in MySQL before it had a migration. This is its
 * original structure; columns added later come from their own migrations.
 * Skipped where the table already exists, so existing databases are untouched.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('hotels_booking')) {
            return;
        }

        // Legacy definitions (zero-date defaults etc.) that strict mode rejects.
        $mode = DB::selectOne('SELECT @@SESSION.sql_mode AS m')->m;
        DB::statement("SET SESSION sql_mode = ''");

        try {
            DB::statement(<<<'SQL'
CREATE TABLE `hotels_booking` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `booking_code_ref` varchar(225) NOT NULL,
  `module` varchar(225) NOT NULL DEFAULT 'hotel',
  `booking_status_flag` enum('confirmed','pending','cancelled') NOT NULL DEFAULT 'pending',
  `booking_hotel_pnr` varchar(225) DEFAULT NULL,
  `booking_fare_base` varchar(225) NOT NULL,
  `booking_adult_count` int(11) NOT NULL,
  `booking_child_count` int(11) NOT NULL,
  `booking_currency_origin` varchar(225) NOT NULL,
  `booking_data` longtext DEFAULT NULL,
  `booking_response_json` longtext DEFAULT NULL,
  `booking_response_error` longtext DEFAULT NULL,
  `booking_payment_state` enum('paid','unpaid','refunded') NOT NULL DEFAULT 'unpaid',
  `booking_supplier_name` varchar(150) NOT NULL,
  `booking_txn_id` varchar(225) DEFAULT NULL,
  `booking_user_data` text NOT NULL,
  `booking_guest` text NOT NULL,
  `booking_pnr` varchar(225) DEFAULT NULL,
  `booking_nationality_code` varchar(100) NOT NULL,
  `booking_payment_gateway` varchar(225) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT '0000-00-00 00:00:00',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
SQL);
        } finally {
            DB::statement('SET SESSION sql_mode = ?', [$mode]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hotels_booking');
    }
};
