<?php

use App\Models\AppNotification;
use App\Models\Barangay;
use App\Models\DuplicateAlert;
use App\Models\Resident;
use App\Models\User;
use App\Services\DuplicateDetectionService;
use App\Services\NotificationService;
use App\Services\SectorClassificationService;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(ReferenceDataSeeder::class);
    $this->barangay = Barangay::where('name', 'Barangay 22')->first();

    $this->staff = User::factory()->create([
        'role' => User::ROLE_BHW,
        'barangay_id' => $this->barangay->id,
    ]);

    $this->resident = User::factory()->create([
        'role' => User::ROLE_RESIDENT,
        'barangay_id' => $this->barangay->id,
    ]);
});

it('lets barangay staff view the resident records list', function () {
    $this->actingAs($this->staff)
        ->get('/residents')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('residents/index'));
});

it('allows a BHW to update a resident contact number', function () {
    $resident = Resident::factory()->create([
        'barangay_id' => $this->barangay->id,
        'contact_number' => '09170000000',
    ]);

    $this->actingAs($this->staff)
        ->put("/residents/{$resident->id}", [
            'last_name' => $resident->last_name,
            'first_name' => $resident->first_name,
            'date_of_birth' => $resident->date_of_birth->format('Y-m-d'),
            'sex' => $resident->sex,
            'civil_status' => $resident->civil_status,
            'contact_number' => '09268890200',
        ])
        ->assertRedirect("/residents/{$resident->id}");

    expect($resident->fresh()->contact_number)->toBe('09268890200');
});

it('lets a BHW search pending accounts and complete official profiling without creating a second login', function () {
    $registration = User::factory()->create([
        'name' => 'Maria Santos',
        'email' => 'maria@example.com',
        'role' => User::ROLE_RESIDENT,
        'barangay_id' => $this->barangay->id,
        'registration_id' => 'REG-000321',
        'resident_id' => null,
        'password' => 'resident-secret',
    ]);

    $this->actingAs($this->staff)
        ->get('/resident-registrations?search=maria@example.com')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('resident-registrations/index')
            ->has('registrations.data', 1)
            ->where('registrations.data.0.email', 'maria@example.com'));

    $this->actingAs($this->staff)
        ->get("/resident-registrations/{$registration->id}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('resident-registrations/show'));

    $this->actingAs($this->staff)
        ->get("/residents/create?linked_user={$registration->id}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('residents/create')
            ->where('linkedAccount.id', $registration->id));

    $this->actingAs($this->staff)
        ->post('/residents', [
            'linked_user_id' => $registration->id,
            'first_name' => 'Maria',
            'last_name' => 'Santos',
            'date_of_birth' => now()->subYears(28)->format('Y-m-d'),
            'sex' => 'female',
            'civil_status' => 'single',
            'email' => 'maria@example.com',
        ])
        ->assertRedirect();

    $resident = Resident::where('email', 'maria@example.com')->firstOrFail();

    expect($resident->resident_id)->toMatch('/^RES\d{3}'.now()->format('y').'00001$/')
        ->and($resident->profiled_by_user_id)->toBe($this->staff->id)
        ->and($resident->profiled_at)->not->toBeNull()
        ->and($registration->fresh()->resident_id)->toBe($resident->id)
        ->and(User::where('email', 'maria@example.com')->count())->toBe(1);

    $this->actingAs($this->staff)
        ->get('/resident-registrations')
        ->assertInertia(fn ($page) => $page->has('registrations.data', 0));

    Auth::logout();
    $this->flushSession();

    $this->post('/login', [
        'email' => $resident->resident_id,
        'password' => 'resident-secret',
    ])->assertRedirect();
    $this->assertAuthenticatedAs($registration);

    // A BHW physically verifying and linking the account counts as strong
    // enough proof of identity that email verification is no longer required.
    expect($registration->fresh()->hasVerifiedEmail())->toBeTrue();
    $this->get(route('dashboard'))->assertOk();

    Auth::logout();
    $this->flushSession();

    $this->post('/login', [
        'email' => 'maria@example.com',
        'password' => 'resident-secret',
    ])->assertRedirect();
    $this->assertAuthenticatedAs($registration);
});

it('redirects to the resident profile instead of 404ing when a profiling link is revisited after completion', function () {
    $registration = User::factory()->create([
        'name' => 'Already Done',
        'email' => 'already-done@example.com',
        'role' => User::ROLE_RESIDENT,
        'barangay_id' => $this->barangay->id,
        'registration_id' => 'REG-000500',
        'resident_id' => null,
    ]);

    $this->actingAs($this->staff)
        ->post('/residents', [
            'linked_user_id' => $registration->id,
            'first_name' => 'Already',
            'last_name' => 'Done',
            'date_of_birth' => now()->subYears(30)->format('Y-m-d'),
            'sex' => 'female',
            'civil_status' => 'single',
            'email' => 'already-done@example.com',
        ])
        ->assertRedirect();

    $resident = Resident::where('email', 'already-done@example.com')->firstOrFail();

    // Revisiting the same "complete profiling" link a second time (e.g. the
    // BHW clicks the same notification twice) used to 404.
    $this->actingAs($this->staff)
        ->get("/residents/create?linked_user={$registration->id}")
        ->assertRedirect(route('residents.show', $resident));
});

it('does not create a duplicate resident when the same pending account is submitted twice', function () {
    $registration = User::factory()->create([
        'name' => 'Race Condition',
        'email' => 'race-condition@example.com',
        'role' => User::ROLE_RESIDENT,
        'barangay_id' => $this->barangay->id,
        'registration_id' => 'REG-000600',
        'resident_id' => null,
    ]);

    $payload = [
        'linked_user_id' => $registration->id,
        'first_name' => 'Race',
        'last_name' => 'Condition',
        'date_of_birth' => now()->subYears(25)->format('Y-m-d'),
        'sex' => 'male',
        'civil_status' => 'single',
        'email' => 'race-condition@example.com',
    ];

    // Simulates two BHWs both having loaded the same "complete profiling"
    // link before either submitted - the second submission arrives after
    // the account is no longer pending.
    $this->actingAs($this->staff)->post('/residents', $payload)->assertRedirect();
    $this->actingAs($this->staff)
        ->post('/residents', $payload)
        ->assertRedirect(route('residents.show', Resident::where('email', 'race-condition@example.com')->firstOrFail()));

    expect(Resident::where('email', 'race-condition@example.com')->count())->toBe(1);
});

it('links a pending account when profiling uses the same email even if create account is checked', function () {
    $registration = User::factory()->create([
        'name' => 'Juan Dela Cruz',
        'email' => 'juan@email.com',
        'role' => User::ROLE_RESIDENT,
        'barangay_id' => $this->barangay->id,
        'registration_id' => 'REG-000400',
        'resident_id' => null,
        'password' => 'resident-secret',
    ]);

    $this->actingAs($this->staff)
        ->post('/residents', [
            'create_account' => true,
            'password' => 'unused-password',
            'password_confirmation' => 'unused-password',
            'first_name' => 'Juan',
            'last_name' => 'Dela Cruz',
            'date_of_birth' => now()->subYears(30)->format('Y-m-d'),
            'sex' => 'male',
            'civil_status' => 'single',
            'email' => 'juan@email.com',
        ])
        ->assertRedirect();

    expect(User::where('email', 'juan@email.com')->count())->toBe(1)
        ->and($registration->fresh()->resident_id)->not->toBeNull();
});

it('forbids resident-role users from the barangay module', function () {
    $this->actingAs($this->resident)
        ->get('/residents')
        ->assertForbidden();
});

it('classifies a senior citizen automatically on registration', function () {
    $this->actingAs($this->staff)->post('/residents', [
        'first_name' => 'Pedro',
        'last_name' => 'Bautista',
        'date_of_birth' => now()->subYears(65)->format('Y-m-d'),
        'sex' => 'male',
        'civil_status' => 'married',
    ])->assertRedirect();

    $resident = Resident::where('last_name', 'Bautista')->first();

    expect($resident)->not->toBeNull()
        ->and($resident->is_senior_citizen)->toBeTrue()
        ->and($resident->sectors->pluck('code'))->toContain('SENIOR');
});

it('creates an optional resident portal account with a generated resident ID', function () {
    $this->actingAs($this->staff)->post('/residents', [
        'first_name' => 'Ana',
        'last_name' => 'Reyes',
        'date_of_birth' => now()->subYears(30)->format('Y-m-d'),
        'sex' => 'female',
        'civil_status' => 'single',
        'create_account' => true,
        'email' => 'ana.reyes@example.test',
        'password' => 'resident-secret',
        'password_confirmation' => 'resident-secret',
    ])->assertRedirect();

    $resident = Resident::where('last_name', 'Reyes')->firstOrFail();
    $account = User::where('resident_id', $resident->id)->firstOrFail();

    expect($resident->resident_id)->toMatch('/^RES\d{3}'.now()->format('y').'00001$/')
        ->and($account->email)->toBe('ana.reyes@example.test')
        ->and(password_verify('resident-secret', $account->password))->toBeTrue()
        ->and(User::whereHas('resident', fn ($query) => $query->where('resident_id', $resident->resident_id))->whereKey($account->id)->exists())->toBeTrue();

    Auth::logout();
    $this->flushSession();
    $this->post('/login', [
        'email' => $resident->resident_id,
        'password' => 'resident-secret',
    ])->assertRedirect();

    $this->assertAuthenticatedAs($account);
});

it('requires an email when a portal account is created during profiling', function () {
    $this->actingAs($this->staff)->post('/residents', [
        'first_name' => 'Ana',
        'last_name' => 'Reyes',
        'date_of_birth' => now()->subYears(30)->format('Y-m-d'),
        'sex' => 'female',
        'civil_status' => 'single',
        'create_account' => true,
        'password' => 'resident-secret',
        'password_confirmation' => 'resident-secret',
    ])->assertSessionHasErrors('email');
});

it('allows staff to deactivate and restore a resident record', function () {
    $resident = Resident::factory()->create(['barangay_id' => $this->barangay->id, 'is_active' => true]);
    $admin = User::factory()->create([
        'role' => User::ROLE_BARANGAY_ADMIN,
        'barangay_id' => $this->barangay->id,
    ]);

    $this->actingAs($admin)
        ->post("/residents/{$resident->id}/toggle")
        ->assertRedirect();
    expect($resident->fresh()->is_active)->toBeFalse();

    $this->actingAs($admin)
        ->post("/residents/{$resident->id}/toggle")
        ->assertRedirect();
    expect($resident->fresh()->is_active)->toBeTrue();
});

it('prevents BHWs from changing resident status', function () {
    $resident = Resident::factory()->create(['barangay_id' => $this->barangay->id, 'is_active' => true]);

    $this->actingAs($this->staff)
        ->post("/residents/{$resident->id}/toggle")
        ->assertForbidden();

    expect($resident->fresh()->is_active)->toBeTrue();
});

it('restricts permanent resident deletion to Super Admins', function () {
    $resident = Resident::factory()->create(['barangay_id' => $this->barangay->id]);
    $inactiveResident = Resident::factory()->create([
        'barangay_id' => $this->barangay->id,
        'is_active' => false,
    ]);
    $admin = User::factory()->create([
        'role' => User::ROLE_BARANGAY_ADMIN,
        'barangay_id' => $this->barangay->id,
    ]);

    $this->actingAs($admin)
        ->delete("/residents/{$resident->id}/permanent")
        ->assertForbidden();

    $superAdmin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);
    $this->actingAs($superAdmin)
        ->delete("/residents/{$resident->id}/permanent")
        ->assertRedirect();

    expect(Resident::find($resident->id))->toBeNull();

    $this->actingAs($superAdmin)
        ->delete("/residents/{$inactiveResident->id}/permanent")
        ->assertRedirect();

    expect(Resident::find($inactiveResident->id))->toBeNull();
});

it('drops a self-registered account back into pending profiling when its resident is permanently deleted', function () {
    $resident = Resident::factory()->create(['barangay_id' => $this->barangay->id]);
    $account = User::factory()->create([
        'role' => User::ROLE_RESIDENT,
        'barangay_id' => $this->barangay->id,
        'resident_id' => $resident->id,
        'registration_id' => 'reg-'.$resident->id,
        'email_verified_at' => now(),
    ]);

    $superAdmin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);
    $this->actingAs($superAdmin)
        ->delete("/residents/{$resident->id}/permanent")
        ->assertRedirect();

    $account->refresh();
    expect($account->resident_id)->toBeNull()
        ->and($account->isPendingProfiling())->toBeTrue();

    // Visible again in the staff pending-registrations queue, not stuck as a phantom "pending" dashboard only the resident can see.
    $this->actingAs($this->staff)
        ->get('/resident-registrations')
        ->assertInertia(fn ($page) => $page->where('registrations.data.0.id', $account->id));
});

it('filters resident records by active status', function () {
    $active = Resident::factory()->create(['barangay_id' => $this->barangay->id, 'is_active' => true]);
    $inactive = Resident::factory()->create(['barangay_id' => $this->barangay->id, 'is_active' => false]);

    $this->actingAs($this->staff)
        ->get('/residents?status=active')
        ->assertInertia(fn ($page) => $page->where('residents.data.0.id', $active->id));

    $this->actingAs($this->staff)
        ->get('/residents?status=inactive')
        ->assertInertia(fn ($page) => $page->where('residents.data.0.id', $inactive->id));
});

it('detects a compound-vulnerability resident (senior + PWD)', function () {
    $service = app(SectorClassificationService::class);

    $resident = Resident::factory()->create([
        'barangay_id' => $this->barangay->id,
        'date_of_birth' => now()->subYears(70)->format('Y-m-d'),
        'is_pwd' => true,
    ]);

    $codes = $service->classify($resident);

    // The rules tag both; with no staff member verifying, both wait as eligible.
    expect($codes)->toContain('SENIOR')->toContain('PWD')
        ->and($resident->fresh()->sectorTags)->toHaveCount(2)
        ->and($resident->fresh()->sectors)->toHaveCount(0);

    // Classifying again for a staff member does not verify tags that were already waiting.
    $service->classify($resident, $this->staff->id);
    expect($resident->fresh()->sectors)->toHaveCount(0);
});

it('verifies the tags a staff member\'s own entry earns, and keeps them through reclassification', function () {
    $service = app(SectorClassificationService::class);
    $resident = Resident::factory()->create([
        'barangay_id' => $this->barangay->id,
        'date_of_birth' => now()->subYears(70)->format('Y-m-d'),
    ]);

    $service->classify($resident, $this->staff->id);
    $tag = $resident->fresh()->sectors()->where('code', 'SENIOR')->first();
    expect($tag)->not->toBeNull()
        ->and($tag->pivot->verified_by)->toBe($this->staff->id);

    // A later reclassification (say, a self-service edit) keeps the verification.
    $service->classify($resident->fresh());
    expect($resident->fresh()->sectors()->where('code', 'SENIOR')->exists())->toBeTrue();

    // A tag the resident no longer matches is removed, verified or not.
    $resident->update(['date_of_birth' => now()->subYears(40)->format('Y-m-d')]);
    $service->classify($resident->fresh());
    expect($resident->fresh()->sectorTags)->toHaveCount(0);
});

it('flags an in-barangay duplicate via matching PhilSys number', function () {
    $duplicates = app(DuplicateDetectionService::class);

    $first = Resident::factory()->create([
        'barangay_id' => $this->barangay->id,
        'philsys_card_no' => '1111-2222-3333',
    ]);
    $duplicates->scan($first);

    $second = Resident::factory()->create([
        'barangay_id' => $this->barangay->id,
        'philsys_card_no' => '1111-2222-3333',
    ]);
    $created = $duplicates->scan($second);

    expect($created)->toBe(1)
        ->and($second->fresh()->is_duplicate_flagged)->toBeTrue()
        ->and(DuplicateAlert::where('match_basis', 'philsys')->count())->toBe(1);
});

it('detects a cross-barangay transfer as a distinct alert type', function () {
    $duplicates = app(DuplicateDetectionService::class);
    $otherBarangay = Barangay::where('name', 'Barangay 23')->first();

    $origin = Resident::factory()->create([
        'barangay_id' => $otherBarangay->id,
        'first_name' => 'Lorna',
        'last_name' => 'Mabini',
        'date_of_birth' => '1990-09-30',
    ]);
    $duplicates->scan($origin);

    $moved = Resident::factory()->create([
        'barangay_id' => $this->barangay->id,
        'first_name' => 'Lorna',
        'last_name' => 'Mabini',
        'date_of_birth' => '1990-09-30',
    ]);
    $duplicates->scan($moved);

    expect(DuplicateAlert::where('match_basis', 'cross_barangay_transfer')->count())->toBe(1);
});

it('shows an incoming transfer to the receiving barangay staff', function () {
    $duplicates = app(DuplicateDetectionService::class);
    $otherBarangay = Barangay::where('name', 'Barangay 23')->first();

    // Origin record lives in the OTHER barangay (becomes resident_id_1).
    $origin = Resident::factory()->create([
        'barangay_id' => $otherBarangay->id,
        'first_name' => 'Lorna',
        'last_name' => 'Mabini',
        'date_of_birth' => '1990-09-30',
    ]);
    $duplicates->scan($origin);

    $moved = Resident::factory()->create([
        'barangay_id' => $this->barangay->id,
        'first_name' => 'Lorna',
        'last_name' => 'Mabini',
        'date_of_birth' => '1990-09-30',
    ]);
    $duplicates->scan($moved);

    // Barangay 22 staff must see the incoming transfer even though the origin
    // record belongs to Barangay 23.
    $this->actingAs($this->staff)
        ->get('/duplicate-alerts')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('duplicate-alerts/index')
            ->where('counts.pending', 1));
});

it('rejects a resident record with invalid data', function () {
    $this->actingAs($this->staff)->post('/residents', [
        'first_name' => '',
        'last_name' => 'NoFirstName',
        'date_of_birth' => now()->addYear()->format('Y-m-d'), // future DOB
        'sex' => 'invalid',
        'civil_status' => 'married',
    ])->assertSessionHasErrors(['first_name', 'date_of_birth', 'sex']);
});

it('gives the super admin a read-only, city-wide view of residents and households', function () {
    $other = Barangay::where('name', 'Barangay 23')->first();
    $superAdmin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'barangay_id' => null]);
    $mine = Resident::factory()->create(['barangay_id' => $this->barangay->id]);
    $theirs = Resident::factory()->create(['barangay_id' => $other->id]);

    $ids = fn (string $query) => collect(
        $this->actingAs($superAdmin)->get('/residents'.$query)->viewData('page')['props']['residents']['data']
    )->pluck('id')->all();

    expect($ids(''))->toContain($mine->id)->toContain($theirs->id)
        ->and($ids('?barangay_id='.$other->id))->toBe([$theirs->id]);

    $this->actingAs($superAdmin)->get("/residents/{$mine->id}")->assertOk();
    $this->actingAs($superAdmin)->get('/households')->assertOk();

    $this->actingAs($superAdmin)->get('/residents/create')->assertForbidden();
    $this->actingAs($superAdmin)->post('/residents', ['first_name' => 'X'])->assertForbidden();
    $this->actingAs($superAdmin)->get("/residents/{$mine->id}/edit")->assertForbidden();
    $this->actingAs($superAdmin)->put("/residents/{$mine->id}", ['first_name' => 'X'])->assertForbidden();
    $this->actingAs($superAdmin)->post("/residents/{$mine->id}/toggle")->assertForbidden();
    $this->actingAs($superAdmin)->get('/households/create')->assertForbidden();
    $this->actingAs($superAdmin)->post('/households', ['household_number' => 'HH-X'])->assertForbidden();
});

it('shows the super admin a per-barangay summary on the dashboard', function () {
    $superAdmin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'barangay_id' => null]);
    Resident::factory()->count(2)->create(['barangay_id' => $this->barangay->id, 'is_active' => true]);

    $this->actingAs($superAdmin)->get('/dashboard')
        ->assertInertia(fn ($page) => $page
            ->component('dashboard')
            ->loadDeferredProps(fn ($reload) => $reload
                ->has('barangays', Barangay::count())
                ->where('barangays', fn ($rows) => collect($rows)->firstWhere('id', $this->barangay->id)['residents'] === 2)));

    $this->actingAs($this->staff)->get('/dashboard')
        ->assertInertia(fn ($page) => $page->where('barangays', []));
});

it('keeps duplicate alerts view-only for the super admin', function () {
    $superAdmin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'barangay_id' => null]);
    $a = Resident::factory()->create(['barangay_id' => $this->barangay->id]);
    $b = Resident::factory()->create(['barangay_id' => $this->barangay->id]);
    $alert = DuplicateAlert::create([
        'resident_id_1' => $a->id,
        'resident_id_2' => $b->id,
        'match_basis' => 'philsys_match',
        'similarity_score' => 1,
        'status' => 'pending',
    ]);

    $this->actingAs($superAdmin)->get('/duplicate-alerts')->assertOk();
    $this->actingAs($superAdmin)->post("/duplicate-alerts/{$alert->id}/dismiss")->assertForbidden();
    $this->actingAs($superAdmin)->post("/duplicate-alerts/{$alert->id}/resolve", ['keep_resident_id' => $a->id])->assertForbidden();

    $this->actingAs($this->staff)->post("/duplicate-alerts/{$alert->id}/dismiss")->assertRedirect();
    expect($alert->fresh()->status)->toBe('dismissed');
});

it('lets a BHW escalate an alert so only the barangay admin can settle it', function () {
    $admin = User::factory()->create(['role' => User::ROLE_BARANGAY_ADMIN, 'barangay_id' => $this->barangay->id]);
    $otherBarangay = Barangay::where('name', 'Barangay 23')->first();
    $otherBhw = User::factory()->create(['role' => User::ROLE_BHW, 'barangay_id' => $otherBarangay->id]);
    $a = Resident::factory()->create(['barangay_id' => $this->barangay->id]);
    $b = Resident::factory()->create(['barangay_id' => $this->barangay->id]);
    $alert = DuplicateAlert::create([
        'resident_id_1' => $a->id,
        'resident_id_2' => $b->id,
        'match_basis' => 'philsys_match',
        'similarity_score' => 1,
        'status' => 'pending',
    ]);

    // A BHW from another barangay cannot touch it at all.
    $this->actingAs($otherBhw)->post("/duplicate-alerts/{$alert->id}/escalate")->assertForbidden();
    $this->actingAs($otherBhw)->post("/duplicate-alerts/{$alert->id}/dismiss")->assertForbidden();

    $this->actingAs($this->staff)
        ->post("/duplicate-alerts/{$alert->id}/escalate", ['note' => 'Cannot verify in person'])
        ->assertRedirect();

    $alert->refresh();
    expect($alert->escalated_at)->not->toBeNull()
        ->and($alert->escalated_by)->toBe($this->staff->id)
        ->and($alert->status)->toBe('pending')
        ->and(AppNotification::where('user_id', $admin->id)->where('type', 'duplicate_alert')->count())->toBe(1);

    // Already escalated: no second escalation, and the BHW can no longer settle it.
    $this->actingAs($this->staff)->post("/duplicate-alerts/{$alert->id}/escalate")->assertStatus(422);
    $this->actingAs($this->staff)->post("/duplicate-alerts/{$alert->id}/dismiss")->assertForbidden();

    $this->actingAs($admin)->get('/duplicate-alerts?status=escalated')
        ->assertInertia(fn ($page) => $page->has('alerts.data', 1)->where('counts.escalated', 1));

    $this->actingAs($admin)->post("/duplicate-alerts/{$alert->id}/dismiss")->assertRedirect();
    expect($alert->fresh()->status)->toBe('dismissed');
});

it('does not let admins or the super admin escalate alerts', function () {
    $admin = User::factory()->create(['role' => User::ROLE_BARANGAY_ADMIN, 'barangay_id' => $this->barangay->id]);
    $superAdmin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'barangay_id' => null]);
    $a = Resident::factory()->create(['barangay_id' => $this->barangay->id]);
    $b = Resident::factory()->create(['barangay_id' => $this->barangay->id]);
    $alert = DuplicateAlert::create([
        'resident_id_1' => $a->id,
        'resident_id_2' => $b->id,
        'match_basis' => 'philsys_match',
        'similarity_score' => 1,
        'status' => 'pending',
    ]);

    $this->actingAs($admin)->post("/duplicate-alerts/{$alert->id}/escalate")->assertForbidden();
    $this->actingAs($superAdmin)->post("/duplicate-alerts/{$alert->id}/escalate")->assertForbidden();
});

it('shares sidebar badge counts scoped to the staff member\'s own barangay', function () {
    $other = Barangay::where('name', 'Barangay 23')->first();
    $mineA = Resident::factory()->create(['barangay_id' => $this->barangay->id]);
    $mineB = Resident::factory()->create(['barangay_id' => $this->barangay->id]);
    $theirA = Resident::factory()->create(['barangay_id' => $other->id]);
    $theirB = Resident::factory()->create(['barangay_id' => $other->id]);

    foreach ([[$mineA, $mineB], [$theirA, $theirB]] as [$one, $two]) {
        DuplicateAlert::create([
            'resident_id_1' => $one->id,
            'resident_id_2' => $two->id,
            'match_basis' => 'philsys_match',
            'similarity_score' => 1,
            'status' => 'pending',
        ]);
    }

    User::factory()->create(['role' => User::ROLE_RESIDENT, 'barangay_id' => $this->barangay->id, 'resident_id' => null, 'registration_id' => 'REG-000001']);
    User::factory()->create(['role' => User::ROLE_RESIDENT, 'barangay_id' => $other->id, 'resident_id' => null, 'registration_id' => 'REG-000002']);

    $this->actingAs($this->staff)->get('/dashboard')
        ->assertInertia(fn ($page) => $page
            ->where('navCounts.duplicates', 1)
            ->where('navCounts.registrations', 1));

    $this->actingAs($this->resident)->get('/dashboard')
        ->assertInertia(fn ($page) => $page->where('navCounts', []));
});

it('gives the barangay secretary the pending resident accounts queue, like the BHW', function () {
    $secretary = User::factory()->create(['role' => User::ROLE_BARANGAY_ADMIN, 'barangay_id' => $this->barangay->id]);
    $other = Barangay::where('name', 'Barangay 23')->first();
    $pending = User::factory()->create(['role' => User::ROLE_RESIDENT, 'barangay_id' => $this->barangay->id, 'resident_id' => null, 'registration_id' => 'REG-000001']);
    User::factory()->create(['role' => User::ROLE_RESIDENT, 'barangay_id' => $other->id, 'resident_id' => null, 'registration_id' => 'REG-000002']);

    $this->actingAs($secretary)->get('/dashboard')
        ->assertInertia(fn ($page) => $page->where('navCounts.registrations', 1));

    $this->actingAs($secretary)->get('/resident-registrations')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('registrations.data', 1));

    NotificationService::notifyNewResidentRegistration($pending);
    expect(AppNotification::where('user_id', $secretary->id)->where('related_user_id', $pending->id)->exists())->toBeTrue();
});
