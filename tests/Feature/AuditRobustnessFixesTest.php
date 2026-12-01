<?php

use App\Models\Barangay;
use App\Models\Beneficiary;
use App\Models\PartnerAgency;
use App\Models\Program;
use App\Models\ProgramClaim;
use App\Models\Resident;
use App\Models\User;
use App\Models\VulnerabilitySector;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

// QA audit, batch 4: robustness (QA-025, 028 to 031, 044).
beforeEach(function () {
    $this->seed(ReferenceDataSeeder::class);
    $this->b22 = Barangay::where('name', 'Barangay 22')->firstOrFail();
    $this->admin = User::factory()->create(['role' => User::ROLE_BARANGAY_ADMIN, 'barangay_id' => $this->b22->id]);
    $this->agency = PartnerAgency::where('agency_type', 'DSWD')->firstOrFail();
    $this->agencyUser = User::factory()->create(['role' => User::ROLE_PARTNER_AGENCY, 'agency_id' => $this->agency->id, 'barangay_id' => $this->b22->id]);
    $this->person = ['last_name' => 'Cruz', 'first_name' => 'Ana', 'date_of_birth' => '1990-01-01', 'sex' => 'female', 'civil_status' => 'single'];
});

// --- QA-028 ---

it('writes exported cells a spreadsheet can only read as text', function () {
    Resident::factory()->create(['barangay_id' => $this->b22->id, 'last_name' => '=HYPERLINK("http://x","y")', 'first_name' => '@SUM(1)', 'middle_name' => '+1', 'address' => '-2+3']);
    Resident::factory()->create(['barangay_id' => $this->b22->id, 'last_name' => 'Dela Cruz-Peña', 'first_name' => 'Ana']);

    $csv = $this->actingAs($this->admin)->get('/reports/export/csv')->streamedContent();

    expect($csv)->toContain("'@SUM(1)")->toContain("'=HYPERLINK")->toContain("'+1")->toContain("'-2+3")->toContain('"Dela Cruz-Peña",Ana');
});

it('accepts the names people have and refuses what is not a name', function (string $name, bool $ok) {
    $response = $this->actingAs($this->admin)->post('/residents', [...$this->person, 'first_name' => $name]);

    $ok ? $response->assertSessionHasNoErrors() : $response->assertSessionHasErrors('first_name');
})->with([
    ['Ma. Luisa', true], ['José', true], ["D'Angelo", true], ['Jean-Paul', true], ['Niño', true], ['李明', true],
    ['=1+1', false], ['@SUM(1)', false], ['<b>Ana</b>', false], ['12345', false], ['-', false],
]);

// --- QA-029 ---

it('sends security headers on every page, errors included', function (string $url) {
    $this->get($url)
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->assertHeader('Permissions-Policy')
        ->assertHeader('Content-Security-Policy', "frame-ancestors 'self'; object-src 'none'; base-uri 'self'")
        ->assertHeaderMissing('Strict-Transport-Security');
})->with(['/', '/login', '/nowhere', '/dashboard']);

it('asks for HTTPS only on the live site', function () {
    app()->detectEnvironment(fn () => 'production');

    $this->get('https://localhost/login')->assertHeader('Strict-Transport-Security', 'max-age=31536000');
    $this->get('http://localhost/login')->assertHeaderMissing('Strict-Transport-Security');
});

it('prints only a known theme in the page', function () {
    $this->withUnencryptedCookie('appearance', "x'; alert(1); '")->get('/login')->assertOk()->assertDontSee('alert(1)', false);
    $this->withUnencryptedCookie('appearance', 'dark')->get('/login')->assertSee("appearance = 'dark'", false);
});

// --- QA-030 ---

it('goes back with a message when Google sign-in is cancelled or stale', function (string $query) {
    $this->get('/auth/google/callback'.$query)->assertRedirect('/login')->assertSessionHas('error');
    $this->assertGuest();

    $waiting = User::factory()->unverified()->create(['role' => User::ROLE_RESIDENT, 'barangay_id' => $this->b22->id, 'registration_id' => 'REG-1']);
    $this->actingAs($waiting)->get('/auth/google/callback'.$query)->assertRedirect(route('verification.notice'));
})->with(['?error=access_denied&state=x', '?code=abc&state=old', '']);

// --- QA-031 ---

it('opens the page when a filter is not a single value', function (string $url) {
    expect($this->actingAs($this->admin)->get($url)->status())->toBeLessThan(500);
})->with([
    '/residents?search[]=a', '/residents?sector[]=x', '/residents?family[]=x', '/residents?sex[]=x', '/residents?age[]=x', '/residents?status[]=x', '/residents?page[]=2',
    '/residents?page=abc', '/residents?zone_id=99999999999999999999', '/residents/create?linked_user[]=1', '/residents/search?q[]=x',
    '/households?search[]=a', '/households?leader[]=x', '/households/search?q[]=x', '/announcements?search[]=x', '/announcements?type[]=x',
    '/programs?search[]=x', '/programs?sector[]=x', '/sector-lists/senior?search[]=x', '/sector-lists/senior?status[]=x',
    '/activity-log?from[]=x', '/activity-log?who[]=x', '/activity-log?category[]=x', '/resident-registrations?search[]=x', '/duplicate-alerts?status[]=x',
    '/document-requests?status[]=x', '/resident-concerns?status[]=x', '/staff?search[]=x', '/account-recovery?highlight[]=x', '/reports/print?type[]=residents',
    '/account-reactivation/request?identifier[]=x',
]);

it('still reads the one filter that is a list', function () {
    Resident::factory()->create(['barangay_id' => $this->b22->id]);

    $sector = VulnerabilitySector::where('code', 'PWD')->value('id');

    $this->actingAs($this->agencyUser)->getJson("/programs/eligibility-preview?sector_ids[]={$sector}")
        ->assertOk()
        ->assertJson(['eligible' => 0, 'total' => 1]);
});

it('validates a list sent where text belongs', function (string $url, array $data, bool $guest = false) {
    Cache::flush();
    $response = $guest ? $this->postJson($url, $data) : $this->actingAs($this->admin)->postJson($url, $data);

    expect($response->status())->toBe(422);
})->with([
    ['/residents', ['first_name' => ['x']]],
    ['/residents', ['last_name' => 'Cruz', 'first_name' => 'Ana', 'date_of_birth' => '1990-01-01', 'sex' => 'female', 'civil_status' => 'single', 'email' => ['x']]],
    ['/residents', ['last_name' => 'Cruz', 'first_name' => 'Ana', 'date_of_birth' => '1990-01-01', 'sex' => 'female', 'civil_status' => 'single', 'address_city_code' => ['x']]],
    ['/residents', ['last_name' => 'Cruz', 'first_name' => 'Ana', 'date_of_birth' => ['x'], 'sex' => ['x'], 'civil_status' => ['x']]],
    ['/households', ['address' => ['x']]],
    ['/staff', ['email' => ['x'], 'name' => ['x']]],
    ['/login', ['email' => ['x'], 'password' => ['y']], true],
    ['/register', ['name' => ['x'], 'email' => ['x'], 'password' => ['x']], true],
    ['/forgot-password', ['email' => ['x']], true],
    ['/account-reactivation/request', ['identifier' => ['x'], 'reason' => ['x']], true],
]);

it('validates lists in the registration form', function (array $data) {
    $account = User::factory()->create(['role' => User::ROLE_RESIDENT, 'barangay_id' => $this->b22->id, 'registration_id' => 'REG-1', 'email_verified_at' => null]);

    expect($this->actingAs($account)->postJson('/registration-form', [...$this->person, 'household_status' => 'unsure', ...$data])->status())->toBe(422);
})->with([
    [['address_city_code' => ['x']]], [['address_street' => ['x']]], [['household_status' => ['x']]], [['household_number' => ['x']]], [['date_of_birth' => ['x']]],
    [['documents' => 'x']], [['documents' => ['valid_id' => 'x']]], [['remove_documents' => 'x']], [['pregnancy_expected_month' => ['x'], 'is_pregnant' => true]],
]);

it('answers not found when PostgreSQL refuses an ID in an address', function (string $state, int $status) {
    Route::get('/_bad-id', function () use ($state) {
        $pdo = new PDOException('database error');
        (new ReflectionProperty(Exception::class, 'code'))->setValue($pdo, $state);

        throw new QueryException('pgsql', 'select 1', [], $pdo);
    })->middleware('web');

    $this->get('/_bad-id')->assertStatus($status);
})->with([['22P02', 404], ['22003', 404], ['23505', 500]]);

// --- QA-025 ---

/** A sign-in attempt from a given address, carrying the cookies of that browser. */
function tryLogin($test, string $email, string $password, string $ip, array $cookies = []): TestResponse
{
    return $test->withServerVariables(['REMOTE_ADDR' => $ip])->withCookies($cookies)->post('/login', ['email' => $email, 'password' => $password]);
}

it('cannot be locked out of a browser they already signed in from', function () {
    $owner = User::factory()->create(['role' => User::ROLE_BHW, 'barangay_id' => $this->b22->id, 'email' => 'owner@example.com']);

    $cookie = tryLogin($this, 'owner@example.com', 'password', '198.51.100.1')->getCookie('known_device');
    expect($cookie)->not->toBeNull()->and($cookie->isHttpOnly())->toBeTrue();
    auth()->logout();
    $this->flushSession();

    // A stranger fails on purpose, from many addresses, until the account limit is reached.
    foreach (range(1, 31) as $i) {
        tryLogin($this, 'owner@example.com', 'wrong', "203.0.113.{$i}", ['known_device' => '']);
    }
    expect(tryLogin($this, 'OWNER@example.com', 'password', '192.0.2.50', ['known_device' => ''])->status())->toBe(429);
    $this->assertGuest();

    // The owner's own browser still gets in.
    tryLogin($this, 'owner@example.com', 'password', '192.0.2.50', ['known_device' => $cookie->getValue()]);
    $this->assertAuthenticatedAs($owner);
});

it('limits guessing from a known browser, and gives it no pass for other accounts', function () {
    User::factory()->create(['email' => 'owner@example.com']);
    User::factory()->create(['email' => 'other@example.com']);
    $cookie = tryLogin($this, 'owner@example.com', 'password', '198.51.100.1')->getCookie('known_device')->getValue();
    auth()->logout();
    $this->flushSession();

    // Its own allowance still runs out, whatever address it moves to.
    $statuses = array_map(fn ($i) => tryLogin($this, 'owner@example.com', 'wrong', "203.0.113.{$i}", ['known_device' => $cookie])->status(), range(1, 7));
    expect(end($statuses))->toBe(429);

    foreach (range(1, 31) as $i) {
        tryLogin($this, 'other@example.com', 'wrong', "203.0.113.{$i}", ['known_device' => $cookie]);
    }
    expect(tryLogin($this, 'other@example.com', 'wrong', '192.0.2.9', ['known_device' => $cookie])->status())->toBe(429);
});

// --- QA-044 ---

it('keeps one beneficiary row, one login and one claim a day in the database itself', function () {
    $resident = Resident::factory()->create(['barangay_id' => $this->b22->id]);
    $program = Program::create(['title' => 'Aid', 'agency_id' => $this->agency->id, 'status' => 'active', 'slots_available' => 5]);
    $beneficiary = fn () => Beneficiary::create(['program_id' => $program->id, 'resident_id' => $resident->id, 'status' => 'active']);
    $login = fn () => User::factory()->create(['role' => User::ROLE_RESIDENT, 'resident_id' => $resident->id]);
    $claim = fn (string $day) => ProgramClaim::create(['program_id' => $program->id, 'resident_id' => $resident->id, 'claim_date' => $day, 'claimed_at' => now()]);

    foreach ([$beneficiary, $login, fn () => $claim('2026-12-01')] as $make) {
        $make();
        expect(fn () => DB::transaction($make))->toThrow(UniqueConstraintViolationException::class);
    }

    $claim('2026-12-02');
    User::factory()->count(2)->create(['resident_id' => null]);
    $this->artisan('data:check-unique')->assertSuccessful();
});

it('never stops the site from starting because old data repeats', function () {
    $migration = require database_path('migrations/2026_12_01_000001_add_unique_rules_for_benefits_and_logins.php');
    $migration->down();

    $resident = Resident::factory()->create(['barangay_id' => $this->b22->id]);
    $program = Program::create(['title' => 'Aid', 'status' => 'active', 'slots_available' => 5]);
    foreach (range(1, 2) as $i) {
        Beneficiary::create(['program_id' => $program->id, 'resident_id' => $resident->id, 'status' => 'active']);
    }

    $migration->up();
    $this->artisan('data:check-unique')->assertFailed();

    Beneficiary::query()->latest('id')->first()->delete();
    $this->artisan('data:check-unique --apply')->assertSuccessful();
    expect(fn () => DB::transaction(fn () => Beneficiary::create(['program_id' => $program->id, 'resident_id' => $resident->id, 'status' => 'active'])))
        ->toThrow(UniqueConstraintViolationException::class);
});
