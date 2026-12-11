<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Brings a database built from migrations in line with the existing ones.
 *
 * theme_settings colour columns: 2026_07_23_085443 widens them to VARCHAR(40),
 * but on a fresh database it runs before the table is created
 * (2026_07_23_131050), so the widening is applied here instead.
 * Columns that are already wide enough are left alone.
 */
return new class extends Migration
{
    private array $colorColumns = [
        'primary_color', 'secondary_color', 'success_color', 'warning_color',
        'danger_color', 'info_color', 'body_background', 'sidebar_background',
        'navbar_background', 'card_background', 'text_color', 'border_color',
        'input_background', 'input_border', 'input_focus_color',
    ];

    public function up(): void
    {
        $lengths = collect(DB::select(
            'SELECT COLUMN_NAME AS c, CHARACTER_MAXIMUM_LENGTH AS l FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
            ['theme_settings']
        ))->pluck('l', 'c');

        foreach ($this->colorColumns as $column) {
            if (isset($lengths[$column]) && (int) $lengths[$column] < 40) {
                DB::statement("ALTER TABLE `theme_settings` MODIFY `{$column}` VARCHAR(40) NOT NULL");
            }
        }
    }

    public function down(): void
    {
        // Nothing to undo: the widening belongs to 2026_07_23_085443.
    }
};
