<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * A login's resident record must exist, kept by the database too. Deleting a record that still has
 * a login is refused: ResidentController::forceDestroy decides what happens to the login first
 * (leaving it to the database would turn a staff-made login into one with no record, still open).
 *
 * As with the unique rules before it, data that breaks the rule must not stop the site from
 * starting, so the rule is then skipped and logged (`php artisan data:check-unique`).
 */
return new class extends Migration
{
    /** @return array<array-key, object> logins whose resident record is gone */
    public static function orphans(): array
    {
        return DB::select('select id, resident_id from users where resident_id is not null and not exists (select 1 from residents where residents.id = users.resident_id) limit 50');
    }

    public static function exists(): bool
    {
        return collect(Schema::getForeignKeys('users'))->contains(fn (array $key) => $key['columns'] === ['resident_id']);
    }

    public function up(): void
    {
        if (self::exists()) {
            return;
        }

        if (self::orphans() !== []) {
            Log::warning('Some logins point at a resident record that no longer exists, so that rule was not added. Run: php artisan data:check-unique');

            return;
        }

        $this->keepingPartialIndex(fn (Blueprint $table) => $table->foreign('resident_id')->references('id')->on('residents')->restrictOnDelete());
    }

    public function down(): void
    {
        if (self::exists()) {
            $this->keepingPartialIndex(fn (Blueprint $table) => $table->dropForeign(['resident_id']));
        }
    }

    /**
     * SQLite rebuilds the whole table, and Laravel would bring the one-login-per-record rule back
     * as an ordinary index, so it is dropped first and put back exactly as it was.
     */
    private function keepingPartialIndex(Closure $change): void
    {
        // SQLite ignores "foreign keys off" inside a transaction, and dropping the old users table
        // would then delete everything that points at a user (notifications, requests, sessions).
        if (DB::getDriverName() === 'sqlite' && DB::transactionLevel() > 0) {
            throw new RuntimeException('This migration cannot run inside a transaction on SQLite.');
        }

        $had = collect(Schema::getIndexes('users'))->contains(fn (array $index) => $index['name'] === 'users_resident_unique');

        DB::statement('drop index if exists users_resident_unique');
        Schema::table('users', $change);

        if ($had) {
            DB::statement('create unique index users_resident_unique on users (resident_id) where resident_id is not null');
        }
    }
};
