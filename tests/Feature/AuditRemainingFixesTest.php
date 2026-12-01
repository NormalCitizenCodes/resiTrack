<?php

use App\Http\Middleware\EnsurePasswordChanged;
use App\Models\AppNotification;
use App\Models\AuditLog;
use App\Models\Barangay;
use App\Models\Household;
use App\Models\PartnerAgency;
use App\Models\Program;
use App\Models\ProgramApplication;
use App\Models\Resident;
use App\Models\User;
use App\Services\NotificationService;
use App\Support\SiteUrl;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

// What was left of the QA audit after batch 5: QA-022, 027, 029, 043 and 044.
beforeEach(function () {
    $this->seed(ReferenceDataSeeder::class);
    $this->b22 = Barangay::where('name', 'Barangay 22')->firstOrFail();
    $this->b23 = Barangay::where('name', 'Barangay 23')->firstOrFail();
    $this->bhw = User::factory()->create(['role' => User::ROLE_BHW, 'barangay_id' => $this->b22->id]);
    $this->admin = User::factory()->create(['role' => User::ROLE_BARANGAY_ADMIN, 'barangay_id' => $this->b22->id]);
    $this->super = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'barangay_id' => null]);
    $this->agency = PartnerAgency::create(['agency_name' => 'DSWD', 'is_active' => true]);
    $this->given = 'Given-by-admin-1';
    $this->own = 'Only-mine-to-know-2';
    $this->newStaff = function (): User {
        $this->actingAs($this->admin)->post('/staff', ['name' => 'New BHW', 'email' => 'new@example.com', 'password' => $this->given, 'role' => 'bhw'])->assertSessionHas('success');

        return User::where('email', 'new@example.com')->firstOrFail();
    };
    $this->pending = fn (?int $barangay = null) => User::factory()->create([
        'role' => User::ROLE_RESIDENT, 'barangay_id' => $barangay ?? $this->b22->id, 'resident_id' => null,
        'registration_id' => 'REG-'.fake()->unique()->numerify('######'), 'email_verified_at' => null,
    ]);
    $this->notice = fn (User $user, string $title = 'Please fix your form') => AppNotification::create([
        'user_id' => $user->id, 'type' => 'system', 'title' => $title, 'message' => 'See the note.', 'action_url' => '/registration-form', 'is_read' => false,
    ]);
    $this->person = fn (string $first, string $last, array $more = []) => Resident::factory()->create(['first_name' => $first, 'middle_name' => null, 'last_name' => $last, 'suffix' => null, 'barangay_id' => $this->b22->id, 'is_active' => true, ...$more]);
});

// QA-027

it('asks a new staff member for their own password before anything else opens', function () {
    $staff = ($this->newStaff)();
    auth()->logout();

    $this->post('/login', ['email' => $staff->email, 'password' => $this->given]);
    $this->assertAuthenticatedAs($staff);

    foreach (['/dashboard', '/residents', '/staff', '/notifications', '/programs', '/settings/profile', '/settings/security', '/reports/export/csv', '/registration-form', '/user/confirm-password'] as $page) {
        $this->get($page)->assertRedirect('/choose-password');
    }

    $this->getJson('/residents/search?q=a')->assertForbidden();
    $this->post('/residents', [])->assertRedirect('/choose-password');
    $this->post('/user/two-factor-authentication')->assertRedirect('/choose-password');
    $this->get('/choose-password')->assertOk()->assertInertia(fn ($page) => $page->component('auth/choose-password')->has('passwordRules'));
    $this->get('/privacy')->assertOk();

    $this->post('/choose-password', ['password' => $this->own, 'password_confirmation' => $this->own])->assertSessionHasNoErrors()->assertRedirect();
    expect($staff->refresh()->must_change_password)->toBeFalse()->and(Hash::check($this->own, $staff->password))->toBeTrue();

    $this->get('/dashboard')->assertOk();
    $this->get('/choose-password')->assertRedirect('/dashboard');
    expect(AuditLog::where('action', 'choose_password')->where('user_id', $staff->id)->count())->toBe(1);
    $this->actingAs($this->admin)->get('/activity-log')->assertSee('Chose their own password');
});

it('refuses to keep the password they were given, or a careless one', function (array $form) {
    $staff = ($this->newStaff)();

    $this->actingAs($staff)->post('/choose-password', $form)->assertSessionHasErrors('password');
    expect($staff->refresh()->must_change_password)->toBeTrue()->and(Hash::check($this->given, $staff->password))->toBeTrue();
})->with([
    'the same' => [['password' => 'Given-by-admin-1', 'password_confirmation' => 'Given-by-admin-1']],
    'too short' => [['password' => 'short', 'password_confirmation' => 'short']],
    'typed differently' => [['password' => 'Only-mine-to-know-2', 'password_confirmation' => 'Only-mine-to-know-3']],
    'empty' => [[]],
]);

it('still lets them log out', function () {
    $this->actingAs(($this->newStaff)())->post('/logout')->assertRedirect();
    $this->assertGuest();
});

it('asks again after an admin sets a new password, for staff and for agencies', function () {
    $this->actingAs($this->admin)->post("/staff/{$this->bhw->id}/reset-password", ['password' => $this->given])->assertSessionHas('success');
    expect($this->bhw->refresh()->must_change_password)->toBeTrue();

    $this->actingAs($this->super)->post('/partner-agency-accounts', ['name' => 'Agency', 'email' => 'agency@example.com', 'password' => $this->given, 'agency_id' => $this->agency->id, 'barangay_id' => $this->b22->id])->assertSessionHas('success');
    $account = User::where('email', 'agency@example.com')->firstOrFail();
    expect($account->must_change_password)->toBeTrue()->and(Hash::check($this->given, $account->password))->toBeTrue();
    $this->actingAs($account)->get('/dashboard')->assertRedirect('/choose-password');
});

it('leaves everyone else alone', function () {
    $this->actingAs($this->bhw)->get('/dashboard')->assertOk();
    $this->get('/choose-password')->assertRedirect('/dashboard');

    // The page needs no current password, so it must not be a way around the one that does.
    $this->post('/choose-password', ['password' => $this->own, 'password_confirmation' => $this->own])->assertForbidden();
    expect(Hash::check('password', $this->bhw->refresh()->password))->toBeTrue();

    // Nobody can clear the mark by sending it with another form.
    $staff = ($this->newStaff)();
    $staff->update(['must_change_password' => false]);
    expect($staff->refresh()->must_change_password)->toBeTrue();
});

it('counts as chosen when they set it in Settings', function () {
    $this->bhw->forceFill(['must_change_password' => true])->save();
    $this->withoutMiddleware(EnsurePasswordChanged::class)->actingAs($this->bhw)
        ->put('/settings/password', ['current_password' => 'password', 'password' => $this->own, 'password_confirmation' => $this->own])->assertSessionHasNoErrors();
    expect($this->bhw->refresh()->must_change_password)->toBeFalse();
});

it('signs out whoever else was using the given password', function () {
    config(['session.driver' => 'database']);
    $staff = ($this->newStaff)();
    DB::table('sessions')->insert(['id' => 'someone-else', 'user_id' => $staff->id, 'payload' => '', 'last_activity' => now()->timestamp]);

    $this->actingAs($staff)->post('/choose-password', ['password' => $this->own, 'password_confirmation' => $this->own])->assertSessionHasNoErrors();
    expect(DB::table('sessions')->where('id', 'someone-else')->exists())->toBeFalse();
});

// QA-022

it('lets someone waiting for approval read their notifications, and nothing more', function () {
    $account = ($this->pending)();
    $other = ($this->pending)();
    $mine = ($this->notice)($account);
    $theirs = ($this->notice)($other, 'Not yours');

    $this->actingAs($account)->get('/notifications')->assertOk()
        ->assertInertia(fn ($page) => $page->component('notifications/index')->has('notifications.data', 1)->where('notifications.data.0.title', 'Please fix your form'));
    $this->post("/notifications/{$theirs->id}/read")->assertForbidden();
    $this->post("/notifications/{$mine->id}/read")->assertRedirect();
    expect((bool) $mine->refresh()->is_read)->toBeTrue()->and((bool) $theirs->refresh()->is_read)->toBeFalse();

    foreach (['/dashboard', '/announcements', '/my-profile', '/documents', '/concerns', '/hotlines', '/help'] as $page) {
        $this->get($page)->assertRedirect('/registration-form');
    }

    auth()->logout();
    $this->get('/notifications')->assertRedirect('/login');
});

// QA-029

it('limits scripts to resiTrack\'s own and the ones carrying this page\'s nonce', function (string $mode, string $header, ?string $absent) {
    config(['security.script_policy' => $mode]);
    $page = $this->get('/login');
    $policy = (string) $page->headers->get($header);

    preg_match("/script-src 'self' 'nonce-([A-Za-z0-9]{32,})';/", $policy, $nonce);
    expect($nonce)->not->toBe([])->and($policy)->not->toContain('unsafe')->and($policy)->toContain('report-uri /csp-report');

    expect((string) $page->headers->get('Link'))->not->toContain('nonce');

    // Every script on the page that runs carries it; a data block is not run.
    preg_match_all('/<script\b[^>]*>/', (string) $page->getContent(), $tags);
    $running = array_filter($tags[0], fn (string $tag) => ! str_contains($tag, 'application/json'));
    expect($running)->not->toBeEmpty();
    foreach ($running as $tag) {
        expect($tag)->toContain('nonce="'.$nonce[1].'"');
    }

    if ($absent !== null) {
        expect((string) $page->headers->get($absent))->not->toContain('script-src');
    }

    expect((string) $page->headers->get('Content-Security-Policy'))->toContain("frame-ancestors 'self'")
        ->and((string) $this->get('/login')->headers->get($header))->not->toContain($nonce[1]);
})->with([
    'reporting' => ['report', 'Content-Security-Policy-Report-Only', 'Content-Security-Policy'],
    'enforcing' => ['enforce', 'Content-Security-Policy', 'Content-Security-Policy-Report-Only'],
]);

it('writes each kind of blocked script to the log once, with nothing private in it', function () {
    Log::spy();
    $report = fn (array $more = []) => $this->call('POST', '/csp-report', server: ['CONTENT_TYPE' => 'application/csp-report'], content: (string) json_encode(['csp-report' => [
        'document-uri' => 'https://resitrack.test/residents/4471?search=Juan', 'effective-directive' => 'script-src-elem', 'blocked-uri' => 'https://evil.example/steal.js?who=Juan', ...$more,
    ]]));

    $report()->assertNoContent();
    $report(['document-uri' => 'https://resitrack.test/residents/9'])->assertNoContent();

    Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context) => $context === ['directive' => 'script-src-elem', 'blocked' => 'https://evil.example', 'page' => '/residents/#']);

    // Add-ons, nonsense and oversized bodies write nothing.
    $report(['blocked-uri' => 'chrome-extension://abc/inject.js'])->assertNoContent();
    $this->call('POST', '/csp-report', content: 'not json')->assertNoContent();
    $this->call('POST', '/csp-report', content: '{"csp-report":"x"}')->assertNoContent();
    $report(['blocked-uri' => ['a'], 'effective-directive' => ['b'], 'document-uri' => ['c']])->assertNoContent();
    $report(['blocked-uri' => str_repeat('x', 9000)])->assertNoContent();
    Log::shouldHaveReceived('warning')->once();
});

it('keeps forged reports from adding lines to the log or flooding it', function () {
    Log::spy();
    Cache::flush();

    foreach (range(1, 40) as $i) {
        $this->call('POST', '/csp-report', content: (string) json_encode(['csp-report' => ['effective-directive' => "x\ny", 'blocked-uri' => 'a'.chr(64 + ($i % 26)).$i]]))->assertNoContent();
    }

    Log::shouldHaveReceived('warning')->times(20);
    Log::shouldHaveReceived('warning')->withArgs(fn (string $message, array $context) => $context['directive'] === 'xy');
});

// QA-043

it('finds a name with or without its accents and capitals', function (string $stored, string $typed) {
    $person = ($this->person)('Maria', $stored);
    ($this->person)('Pedro', 'Reyes');

    $found = $this->actingAs($this->bhw)->getJson('/residents/search?q='.rawurlencode($typed))->assertOk()->json();
    expect(collect($found)->pluck('id')->all())->toBe([$person->id]);

    $household = Household::factory()->create(['barangay_id' => $this->b22->id]);
    $person->update(['household_id' => $household->id]);
    $this->get('/households?search='.rawurlencode($typed))->assertInertia(fn ($page) => $page->has('households.data', 1)->where('households.data.0.matched_members', []));
})->with([
    ['Muñoz', 'munoz'], ['Muñoz', 'MUÑOZ'], ['MUÑOZ', 'muñoz'], ['Munoz', 'Muñoz'], ["Mun\u{0303}oz", 'munoz'], ["Mun\u{0303}oz", 'Muñoz'],
    ['Peña', 'pena'], ['Ángeles', 'angeles'], ['ÁNGELES', 'ángeles'], ['Güell', 'guell'], ['Françoá', 'francoa'], ['D’Souza', "d'souza"], ["D'Souza", 'd’souza'],
]);

it('reads % and _ and ! as what they are', function (string $typed, int $count) {
    ($this->person)('Ana', 'Cruz', ['email' => 'ana_cruz@example.com']);
    ($this->person)('Ben', 'Cruz', ['email' => 'benXcruz@example.com']);

    ($this->person)('Carl', 'Dizon', ['email' => 'hey!you@example.com']);

    expect(Resident::query()->matching($typed)->count())->toBe($count);
})->with([['%', 0], ['_', 1], ['___', 0], ['ana_', 1], ['a%z', 0], ['!', 1], ['\\', 0], ["'", 0], ['cruz', 2], ['cr_z', 0], ['anacruz', 0], ['hey!you', 1], ['!y', 1], ["x') or 1=1 --", 0]]);

// Over 2,000 characters, Laravel's debug page needs the mbstring extension, which not every PC has.
it('keeps the search query short, however much is typed', function () {
    $words = 'one two three four five six seven';

    expect(strlen(Resident::query()->matching($words)->toSql()))->toBeLessThan(DB::getDriverName() === 'sqlite' ? 1500 : 8000)
        ->and(strlen(Household::query()->matching($words)->toSql()))->toBeLessThan(DB::getDriverName() === 'sqlite' ? 1500 : 12000);
});

it('searches staff, posts, programs and waiting accounts the same way', function () {
    $staff = User::factory()->create(['role' => User::ROLE_BHW, 'barangay_id' => $this->b22->id, 'name' => 'Begoña Niño']);
    $this->actingAs($this->admin)->get('/staff?search=begona')->assertInertia(fn ($page) => $page->has('staff.data', 1)->where('staff.data.0.id', $staff->id));
    $this->get('/staff?search=%25')->assertInertia(fn ($page) => $page->has('staff.data', 0));

    ($this->pending)()->update(['name' => 'José Peña']);
    $this->get('/resident-registrations?search=jose+pena')->assertInertia(fn ($page) => $page->has('registrations.data', 1));

    Program::create(['title' => 'Niño health day', 'description' => 'x', 'agency_id' => $this->agency->id, 'status' => 'active', 'slots_available' => 5]);
    $this->get('/programs?search=nino')->assertInertia(fn ($page) => $page->has('programs.data', 1));
    $this->get('/programs?search=_')->assertInertia(fn ($page) => $page->has('programs.data', 0));
});

it('keeps search inside the barangay', function () {
    Resident::factory()->create(['first_name' => 'Iñigo', 'last_name' => 'Muñoz', 'barangay_id' => $this->b23->id, 'is_active' => true]);

    expect($this->actingAs($this->bhw)->getJson('/residents/search?q=munoz')->json())->toBe([]);
    $this->get('/residents?search=munoz')->assertInertia(fn ($page) => $page->has('residents.data', 0));
    $this->get('/households?search=munoz')->assertInertia(fn ($page) => $page->has('households.data', 0));
});

// QA-044

it('refuses a login whose resident record does not exist', function () {
    $person = ($this->person)('Ana', 'Cruz');
    $login = fn (int $id) => User::factory()->create(['role' => User::ROLE_RESIDENT, 'resident_id' => $id]);

    expect(fn () => DB::transaction(fn () => $login($person->id + 999)))->toThrow(QueryException::class);

    $login($person->id);
    expect(fn () => DB::transaction(fn () => $person->delete()))->toThrow(QueryException::class)
        ->and(Resident::find($person->id))->not->toBeNull();

    // The app itself lets the login go first.
    $this->actingAs($this->super)->delete("/residents/{$person->id}/permanent")->assertSessionHas('success');
    expect(Resident::find($person->id))->toBeNull();
});

it('adds that rule without losing anything, and never stops the site from starting', function () {
    $migration = require database_path('migrations/2026_12_01_000003_add_resident_foreign_key_to_users_table.php');

    // On SQLite the table is rebuilt, which must not happen inside the transaction every test runs
    // in, so this one works on a database file of its own.
    if (DB::getDriverName() === 'sqlite') {
        expect(fn () => $migration->down())->toThrow(RuntimeException::class, 'inside a transaction');

        $file = (string) tempnam(sys_get_temp_dir(), 'rt');
        config(['database.connections.file' => [...config('database.connections.sqlite'), 'database' => $file, 'foreign_key_constraints' => true]]);
        DB::setDefaultConnection('file');
        $this->artisan('migrate', ['--force' => true]);
        $this->bhw = User::factory()->create(['role' => User::ROLE_BHW]);
        $this->b22 = Barangay::factory()->create();
    }

    $indexes = fn () => collect(Schema::getIndexes('users'))->map(fn ($i) => [$i['name'], $i['unique']])->sort()->values()->all();
    $columns = fn () => collect(Schema::getColumns('users'))->map(fn ($c) => [$c['name'], $c['nullable']])->all();
    $tables = ['users', 'residents', 'app_notifications', 'audit_logs', 'registration_submissions'];
    $rows = fn () => array_map(fn (string $table) => DB::table($table)->count(), $tables);
    $person = ($this->person)('Ana', 'Cruz');
    User::factory()->create(['role' => User::ROLE_RESIDENT, 'resident_id' => $person->id]);
    ($this->notice)($this->bhw);
    [$i, $c, $r] = [$indexes(), $columns(), $rows()];
    expect($i)->toContain(['users_resident_unique', true]);

    $migration->down();
    expect($migration::exists())->toBeFalse()->and($indexes())->toBe($i)->and($columns())->toBe($c)->and($rows())->toBe($r);

    $orphan = User::factory()->create(['role' => User::ROLE_RESIDENT, 'resident_id' => $person->id + 999]);
    $migration->up();
    expect($migration::exists())->toBeFalse();
    $this->artisan('data:check-unique')->assertFailed();

    $orphan->delete();
    $this->artisan('data:check-unique --apply')->assertSuccessful();
    expect($migration::exists())->toBeTrue()->and($indexes())->toBe($i)->and($columns())->toBe($c)->and($rows())->toBe($r);
    $migration->up();
    expect($migration::exists())->toBeTrue();

    if (isset($file)) {
        expect(DB::select('PRAGMA foreign_key_check'))->toBe([])->and((int) DB::scalar('PRAGMA foreign_keys'))->toBe(1);
        DB::purge('file');
        DB::setDefaultConnection('sqlite');
        @unlink($file);
    }
});

// Found while doing these (QA-014): the sidebar badge counted people the account cannot see.
it('counts only the applicants an agency account can see', function () {
    $program = Program::create(['title' => 'Aid', 'agency_id' => $this->agency->id, 'barangay_id' => null, 'status' => 'active', 'slots_available' => 5]);
    foreach ([$this->b22, $this->b23] as $barangay) {
        ProgramApplication::create(['program_id' => $program->id, 'resident_id' => Resident::factory()->create(['barangay_id' => $barangay->id])->id, 'status' => 'pending', 'applied_at' => now()]);
    }

    $agent = fn (?int $barangay) => User::factory()->create(['role' => User::ROLE_PARTNER_AGENCY, 'agency_id' => $this->agency->id, 'barangay_id' => $barangay]);
    $this->actingAs($agent($this->b22->id))->get('/notifications')->assertInertia(fn ($page) => $page->where('navCounts.pendingApplications', 1));
    $this->actingAs($agent(null))->get('/notifications')->assertInertia(fn ($page) => $page->where('navCounts.pendingApplications', 2));
});

// The live site moved to another address, and saved links kept pointing at the old one.
it('opens saved notifications on this site, whatever address they were saved with', function (string $saved, ?string $path) {
    $row = ($this->notice)($this->bhw);
    DB::table('app_notifications')->where('id', $row->id)->update(['action_url' => $saved]);

    $this->actingAs($this->bhw)->get('/notifications')->assertInertia(fn ($page) => $page->where('notifications.data.0.action_url', $path));
})->with([
    ['https://resitrack-vc8c.onrender.com/residents/5', '/residents/5'],
    ['https://old.example/account-recovery?highlight=3#top', '/account-recovery?highlight=3#top'],
    ['http://localhost:8000', '/'], ['/announcements', '/announcements'], ['//evil.example/x', '/x'], ['https://evil.example//x', '/x'], ['javascript:alert(1)', '/alert(1)'],
]);

it('saves notification links as paths, and still counts an application as one piece of news a day', function () {
    $program = Program::create(['title' => 'Aid', 'agency_id' => $this->agency->id, 'status' => 'active', 'slots_available' => 5]);
    $agent = User::factory()->create(['role' => User::ROLE_PARTNER_AGENCY, 'agency_id' => $this->agency->id, 'barangay_id' => null]);
    $person = ($this->person)('Ana', 'Cruz');

    foreach (range(1, 2) as $i) {
        NotificationService::notifyNewApplication($program, $person);
    }

    expect(DB::table('app_notifications')->where('user_id', $agent->id)->pluck('action_url')->all())->toBe(["/programs/{$program->id}"]);
});

it('follows the address Render assigns unless a custom domain is set', function (?string $configured, ?string $render, string $url) {
    expect(SiteUrl::resolve($configured, $render))->toBe($url);
})->with([
    'stale' => ['https://resitrack-vc8c.onrender.com', 'https://resitrack-cn37.onrender.com', 'https://resitrack-cn37.onrender.com'],
    'missing' => [null, 'https://resitrack-cn37.onrender.com/', 'https://resitrack-cn37.onrender.com'],
    'left as local' => ['http://localhost', 'https://resitrack-cn37.onrender.com', 'https://resitrack-cn37.onrender.com'],
    'custom domain' => ['https://resitrack.ph/', 'https://resitrack-cn37.onrender.com', 'https://resitrack.ph'],
    'look-alike' => ['https://notonrender.com', 'https://resitrack-cn37.onrender.com', 'https://notonrender.com'],
    'this computer' => ['http://localhost:8000', null, 'http://localhost:8000'],
    'nothing' => [null, null, 'http://localhost'],
]);

it('sends people back from Google to the address they are on', function () {
    config(['services.google.client_id' => 'id', 'services.google.client_secret' => 'secret']);
    $to = (string) $this->get('https://resitrack-cn37.onrender.com/auth/google/redirect')->headers->get('Location');

    expect($to)->toContain('redirect_uri='.urlencode('https://resitrack-cn37.onrender.com/auth/google/callback'));
});

it('has no live address written in its code', function () {
    $found = collect(['app', 'config', 'routes', 'bootstrap/app.php', 'resources', 'database/migrations', 'database/seeders'])
        ->flatMap(fn (string $path) => is_dir(base_path($path)) ? File::allFiles(base_path($path)) : [new SplFileInfo(base_path($path))])
        ->filter(fn (SplFileInfo $file) => preg_match('#https?://[\w-]+\.onrender\.com#', (string) file_get_contents($file->getPathname())) === 1)
        ->map(fn (SplFileInfo $file) => $file->getPathname())->values()->all();

    expect($found)->toBe([]);
});
