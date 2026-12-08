<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Amenities, tour/umrah inclusions, exclusions and package types an agent
 * created are used by hotels and packages. Deleting the agent used to delete
 * them too (ON DELETE CASCADE), which failed on hotel_amenities and silently
 * broke packages. Now they stay and just lose their agent (ON DELETE SET NULL).
 */
return new class extends Migration
{
    private const TABLES = [
        'all_amenities',
        'tour_exclusions',
        'tour_inclusions',
        'tour_package_type',
        'umrah_exclusions',
        'umrah_inclusions',
        'umrah_package_type',
    ];

    public function up(): void
    {
        $this->relink('set null');
    }

    public function down(): void
    {
        $this->relink('cascade');
    }

    private function relink(string $onDelete): void
    {
        // Some of these tables have an old zero-date default on updated_at,
        // which strict mode refuses on any ALTER: relax it for this change only.
        $mode = DB::selectOne('SELECT @@SESSION.sql_mode AS m')->m;
        DB::statement("SET SESSION sql_mode = ''");

        try {
            foreach (self::TABLES as $table) {
                if (!Schema::hasTable($table) || !Schema::hasColumn($table, 'agent_id')) {
                    continue;
                }
                $fk = "{$table}_agent_id_foreign";
                $rule = DB::selectOne(
                    'SELECT DELETE_RULE AS r FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = ? AND CONSTRAINT_NAME = ?',
                    [$table, $fk]
                )?->r;
                if ($rule === strtoupper($onDelete)) {
                    continue; // already right
                }
                if ($rule !== null) {
                    DB::statement("ALTER TABLE `{$table}` DROP FOREIGN KEY `{$fk}`");
                }
                DB::statement("ALTER TABLE `{$table}` ADD CONSTRAINT `{$fk}` FOREIGN KEY (`agent_id`) REFERENCES `users` (`id`) ON DELETE " . strtoupper($onDelete));
            }
        } finally {
            DB::statement('SET SESSION sql_mode = ?', [$mode]);
        }
    }
};
