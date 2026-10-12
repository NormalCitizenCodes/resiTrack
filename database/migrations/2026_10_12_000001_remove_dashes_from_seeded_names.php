<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The seeded wellbeing levels and two seeded programs had dashes in their names
 * ("Level 1 \u{2013} Survival", "AICS \u{2013} Assistance to ..."). They become
 * "Level 1: Survival" and "AICS: Assistance to ...", and notifications that quote
 * those program titles are updated to match. Only rows still holding the exact
 * seeded text change, so a name a barangay typed itself is left alone. The old
 * text is spelled with \u{2013} escapes so this file holds no dash.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->rename(back: false);
    }

    public function down(): void
    {
        $this->rename(back: true);
    }

    private function rename(bool $back): void
    {
        $levels = [
            ["Level 1 \u{2013} Survival", 'Level 1: Survival'],
            ["Level 2 \u{2013} Subsistence", 'Level 2: Subsistence'],
            ["Level 3 \u{2013} Self-Sufficient", 'Level 3: Self-Sufficient'],
        ];
        $programs = [
            ["AICS \u{2013} Assistance to Individuals in Crisis Situations", 'AICS: Assistance to Individuals in Crisis Situations'],
            ["TUPAD \u{2013} Emergency Employment Program", 'TUPAD: Emergency Employment Program'],
        ];

        DB::transaction(function () use ($levels, $programs, $back) {
            foreach ($levels as [$old, $new]) {
                [$from, $to] = $back ? [$new, $old] : [$old, $new];
                DB::table('wellbeing_levels')->where('label', $from)->update(['label' => $to]);
            }

            foreach ($programs as [$old, $new]) {
                [$from, $to] = $back ? [$new, $old] : [$old, $new];
                DB::table('programs')->where('title', $from)->update(['title' => $to]);

                foreach (['title', 'message'] as $column) {
                    DB::update(
                        "UPDATE app_notifications SET {$column} = REPLACE({$column}, ?, ?) WHERE {$column} LIKE ?",
                        [$from, $to, "%{$from}%"],
                    );
                }
            }
        });
    }
};
