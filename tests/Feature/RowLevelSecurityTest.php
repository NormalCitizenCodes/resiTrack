<?php

// Supabase publishes any table that has row level security off. One migration turned it on for
// every table that existed then; a table made after it has to turn it on in its own migration.

const LOCK_EVERYTHING = '2026_12_02_000002_enable_row_level_security_on_every_table.php';

it('has the migration that locks every table made so far', function () {
    $migration = file_get_contents(database_path('migrations/'.LOCK_EVERYTHING));

    expect($migration)->toContain('enable row level security')->toContain('not rowsecurity');
});

it('locks every table a later migration creates', function () {
    $later = collect(glob(database_path('migrations/*.php')))
        ->filter(fn (string $path) => basename($path) > LOCK_EVERYTHING)
        ->filter(fn (string $path) => str_contains((string) file_get_contents($path), 'Schema::create('));

    $unlocked = $later
        ->reject(fn (string $path) => str_contains((string) file_get_contents($path), 'enable row level security'))
        ->map(fn (string $path) => basename($path))
        ->values()
        ->all();

    expect($unlocked)->toBe([]);
});
