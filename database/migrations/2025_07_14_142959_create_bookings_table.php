<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `bookings` was created by hand in MySQL before it had a migration. This is its
 * original structure; columns added later come from their own migrations.
 * Skipped where the table already exists, so existing databases are untouched.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('bookings')) {
            return;
        }

        // Legacy definitions (zero-date defaults etc.) that strict mode rejects.
        $mode = DB::selectOne('SELECT @@SESSION.sql_mode AS m')->m;
        DB::statement("SET SESSION sql_mode = ''");

        try {
            DB::statement(<<<'SQL'
CREATE TABLE `bookings` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `booking_reference` varchar(255) NOT NULL,
  `user_id` bigint(20) unsigned NOT NULL,
  `partner_id` bigint(20) unsigned DEFAULT NULL,
  `origin_code` varchar(3) NOT NULL,
  `destination_code` varchar(3) NOT NULL,
  `origin_city` varchar(255) DEFAULT NULL,
  `destination_city` varchar(255) DEFAULT NULL,
  `route_type` enum('non-stop','1-stop','2-stops','multi-stop') NOT NULL DEFAULT 'non-stop',
  `flight_number` varchar(255) NOT NULL,
  `airline_name` varchar(255) NOT NULL,
  `airline_code` varchar(3) DEFAULT NULL,
  `aircraft_type` varchar(255) DEFAULT NULL,
  `departure_date` date NOT NULL,
  `departure_time` time NOT NULL,
  `arrival_date` date NOT NULL,
  `arrival_time` time NOT NULL,
  `flight_duration` int(11) DEFAULT NULL,
  `adults_count` int(11) NOT NULL DEFAULT 1,
  `children_count` int(11) NOT NULL DEFAULT 0,
  `infants_count` int(11) NOT NULL DEFAULT 0,
  `total_passengers` int(11) NOT NULL DEFAULT 1,
  `passengers_details` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`passengers_details`)),
  `cabin_class` enum('economy','premium-economy','business','first') NOT NULL DEFAULT 'economy',
  `trip_type` enum('one-way','round-trip','multi-city') NOT NULL DEFAULT 'one-way',
  `base_amount` decimal(10,2) NOT NULL,
  `taxes_amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `fees_amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `total_amount` decimal(10,2) NOT NULL,
  `currency` varchar(3) NOT NULL DEFAULT 'USD',
  `commission_amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `commission_rate` decimal(5,2) NOT NULL DEFAULT 0.00,
  `payment_status` enum('pending','paid','partial','failed','refunded') NOT NULL DEFAULT 'pending',
  `payment_method` varchar(255) DEFAULT NULL,
  `payment_reference` varchar(255) DEFAULT NULL,
  `payment_date` timestamp NULL DEFAULT NULL,
  `status` enum('pending','confirmed','cancelled','refunded','expired','completed') NOT NULL DEFAULT 'pending',
  `confirmation_status` enum('pending','confirmed','failed') NOT NULL DEFAULT 'pending',
  `pnr_number` varchar(255) DEFAULT NULL,
  `ticket_number` varchar(255) DEFAULT NULL,
  `special_requests` text DEFAULT NULL,
  `baggage_info` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`baggage_info`)),
  `seat_preferences` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`seat_preferences`)),
  `meal_preferences` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`meal_preferences`)),
  `booking_source` varchar(255) NOT NULL DEFAULT 'website',
  `api_response` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`api_response`)),
  `external_booking_id` varchar(255) DEFAULT NULL,
  `booked_at` timestamp NULL DEFAULT NULL,
  `confirmed_at` timestamp NULL DEFAULT NULL,
  `cancelled_at` timestamp NULL DEFAULT NULL,
  `refunded_at` timestamp NULL DEFAULT NULL,
  `cancellation_reason` text DEFAULT NULL,
  `refund_reason` text DEFAULT NULL,
  `admin_notes` text DEFAULT NULL,
  `customer_notes` text DEFAULT NULL,
  `ip_address` varchar(255) DEFAULT NULL,
  `user_agent` varchar(255) DEFAULT NULL,
  `created_by` bigint(20) unsigned DEFAULT NULL,
  `updated_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `bookings_booking_reference_unique` (`booking_reference`),
  KEY `bookings_booking_reference_index` (`booking_reference`),
  KEY `bookings_user_id_index` (`user_id`),
  KEY `bookings_partner_id_index` (`partner_id`),
  KEY `bookings_status_index` (`status`),
  KEY `bookings_payment_status_index` (`payment_status`),
  KEY `bookings_departure_date_index` (`departure_date`),
  KEY `bookings_booked_at_index` (`booked_at`),
  KEY `bookings_status_departure_date_index` (`status`,`departure_date`),
  KEY `bookings_user_id_status_index` (`user_id`,`status`),
  KEY `bookings_origin_code_destination_code_index` (`origin_code`,`destination_code`),
  KEY `bookings_created_by_foreign` (`created_by`),
  KEY `bookings_updated_by_foreign` (`updated_by`),
  CONSTRAINT `bookings_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `bookings_partner_id_foreign` FOREIGN KEY (`partner_id`) REFERENCES `travel_partners` (`id`) ON DELETE SET NULL,
  CONSTRAINT `bookings_updated_by_foreign` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `bookings_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
        } finally {
            DB::statement('SET SESSION sql_mode = ?', [$mode]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('bookings');
    }
};
