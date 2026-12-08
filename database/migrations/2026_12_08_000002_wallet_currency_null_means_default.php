<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Agent wallets had currency 'PKR' as the column default, so "no currency set
 * yet" and "really PKR" looked the same: admin showed such wallets in the
 * default currency while the agent pages converted them from PKR — very
 * different balances. Now an unset wallet currency is NULL (= the default
 * currency from admin/currencies, see walletCurrency()).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE `agent_wallets` MODIFY `currency` VARCHAR(10) NULL DEFAULT NULL');

        // 'PKR' that was never really chosen (no transaction of the wallet was in PKR):
        // a wallet already in use is fixed to today's default currency, so its balance
        // keeps its currency if the default changes later; an unused one becomes NULL.
        $default = DB::table('currencies')->where('currency_status', '1')->where('currency_default', '1')->value('currency_name')
            ?? DB::table('currencies')->where('currency_status', '1')->value('currency_name')
            ?? 'USD';
        $neverPkr = "w.`currency` = 'PKR' AND NOT EXISTS (SELECT 1 FROM `agent_wallet_transactions` t WHERE t.`agent_id` = w.`agent_id` AND t.`currency` = 'PKR')";
        $used = "EXISTS (SELECT 1 FROM `agent_wallet_transactions` t WHERE t.`agent_id` = w.`agent_id`)";

        DB::update("UPDATE `agent_wallets` w SET w.`currency` = ? WHERE {$neverPkr} AND {$used}", [$default]);
        DB::statement("UPDATE `agent_wallets` w SET w.`currency` = NULL WHERE {$neverPkr} AND NOT {$used}");
    }

    public function down(): void
    {
        DB::statement("UPDATE `agent_wallets` SET `currency` = 'PKR' WHERE `currency` IS NULL");
        DB::statement("ALTER TABLE `agent_wallets` MODIFY `currency` VARCHAR(10) NOT NULL DEFAULT 'PKR'");
    }
};
