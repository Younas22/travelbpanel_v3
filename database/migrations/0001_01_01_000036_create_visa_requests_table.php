<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `visa_requests` was created by hand in MySQL before it had a migration. This is its
 * original structure; columns added later come from their own migrations.
 * Skipped where the table already exists, so existing databases are untouched.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('visa_requests')) {
            return;
        }

        // Legacy definitions (zero-date defaults etc.) that strict mode rejects.
        $mode = DB::selectOne('SELECT @@SESSION.sql_mode AS m')->m;
        DB::statement("SET SESSION sql_mode = ''");

        try {
            DB::statement(<<<'SQL'
CREATE TABLE `visa_requests` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `visa_category` enum('uae','other') DEFAULT NULL,
  `visa_type` varchar(255) DEFAULT NULL,
  `visa_plan` varchar(255) DEFAULT NULL,
  `first_name` varchar(255) DEFAULT NULL,
  `middle_name` varchar(255) DEFAULT NULL,
  `surname` varchar(255) DEFAULT NULL,
  `father_name` varchar(255) DEFAULT NULL,
  `mother_name` varchar(255) DEFAULT NULL,
  `place_birth` varchar(255) DEFAULT NULL,
  `occupation` varchar(255) DEFAULT NULL,
  `marital_status` enum('single','married','divorced','widowed') DEFAULT NULL,
  `religion` varchar(255) DEFAULT NULL,
  `nationality` varchar(255) DEFAULT NULL,
  `passport_no` varchar(255) DEFAULT NULL,
  `passport_issue_date` date DEFAULT NULL,
  `passport_expiry_date` date DEFAULT NULL,
  `gender` enum('male','female') DEFAULT NULL,
  `passport_front` varchar(255) DEFAULT NULL,
  `passport_back` varchar(255) DEFAULT NULL,
  `passport_photo` varchar(255) DEFAULT NULL,
  `other_document` varchar(255) DEFAULT NULL,
  `guarantor_name` varchar(255) DEFAULT NULL,
  `guarantor_nationality` varchar(255) DEFAULT NULL,
  `guarantor_relation` varchar(255) DEFAULT NULL,
  `guarantor_emirates_id` varchar(255) DEFAULT NULL,
  `guarantor_passport_no` varchar(255) DEFAULT NULL,
  `employer_name` varchar(255) DEFAULT NULL,
  `company_contact` varchar(255) DEFAULT NULL,
  `guarantor_visa_no` varchar(255) DEFAULT NULL,
  `guarantor_visa_expiry` date DEFAULT NULL,
  `guarantor_mobile` varchar(255) DEFAULT NULL,
  `guarantor_email` varchar(255) DEFAULT NULL,
  `receipt_no` varchar(255) DEFAULT NULL,
  `receipt_amount` decimal(10,2) DEFAULT NULL,
  `receipt_date` date DEFAULT NULL,
  `visa_payment_date` date DEFAULT NULL,
  `ticket_otb_date` date DEFAULT NULL,
  `security_deposit_date` date DEFAULT NULL,
  `agreed_terms` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
        } finally {
            DB::statement('SET SESSION sql_mode = ?', [$mode]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('visa_requests');
    }
};
