<?php

use App\Models\AuditLog;
use App\Models\Barangay;
use App\Models\DuplicateAlert;
use App\Models\Household;
use App\Models\PartnerAgency;
use App\Models\PasswordRecoveryRequest;
use App\Models\Program;
use App\Models\ProgramApplication;
use App\Models\Resident;
use App\Models\User;
use App\Support\TrustedProxies;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

uses(RefreshDatabase::class);

// QA audit, batch 1: who may do what (QA-001, 004, 006, 018, 023, 026, 027).
beforeEach(function () {
    $this->seed(ReferenceDataSeeder::class);
    $this->b22 = Barangay::where('name', 'Barangay 22')->firstOrFail();
    $this->b23 = Barangay::where('name', 'Barangay 23')->firstOrFail();
    $staff = fn (string $role, ?Barangay $barangay) => User::factory()->create(['role' => $role, 'barangay_id' => $barangay?->id]);
    $this->bhw22 = $staff(User::ROLE_BHW, $this->b22);
    $this->admin22 = $staff(User::ROLE_BARANGAY_ADMIN, $this->b22);
    $this->bhw23 = $staff(User::ROLE_BHW, $this->b23);
    $this->admin23 = $staff(User::ROLE_BARANGAY_ADMIN, $this->b23);
    $this->super = $staff(User::ROLE_SUPER_ADMIN, null);

    $this->person = fn (Barangay $barangay, array $more = []) => Resident::factory()->create(['barangay_id' => $barangay->id, 'is_active' => true, 'date_of_birth' => '1980-05-05', ...$more]);
    $this->alert = fn (Resident $a, Resident $b, array $more = []) => DuplicateAlert::create([
        'resident_id_1' => $a->id, 'resident_id_2' => $b->id, 'similarity_score' => 0.9,
        'match_basis' => $a->barangay_id === $b->barangay_id ? 'name_dob' : 'cross_barangay_transfer',
        'status' => 'pending', 'detected_at' => now(), ...$more,
    ])->refresh();
});

it('never lets one barangay deactivate a resident of another through an alert', function (string $who) {
    $victim = ($this->person)($this->b23);
    $decoy = ($this->person)($this->b22);
    $alert = ($this->alert)($victim, $decoy);

    $this->actingAs($this->{$who})->post("/duplicate-alerts/{$alert->id}/resolve", ['keep_resident_id' => $decoy->id])->assertForbidden();

    expect($victim->fresh()->is_active)->toBeTrue()->and($alert->fresh()->status)->toBe('pending');
})->with(['bhw22', 'admin22', 'bhw23', 'super']);

it('lets the admin of the losing barangay confirm a transfer, through the normal deactivation', function () {
    $household = Household::factory()->create(['barangay_id' => $this->b23->id]);
    $moved = ($this->person)($this->b23, ['household_id' => $household->id]);
    $household->update(['leader_resident_id' => $moved->id]);
    $login = User::factory()->create(['role' => User::ROLE_RESIDENT, 'barangay_id' => $this->b23->id, 'resident_id' => $moved->id]);
    $new = ($this->person)($this->b22);
    $alert = ($this->alert)($moved, $new);

    $this->actingAs($this->admin23)->post("/duplicate-alerts/{$alert->id}/resolve", ['keep_resident_id' => $new->id])->assertSessionHas('success');

    $moved->refresh();
    expect($moved->is_active)->toBeFalse()
        ->and($moved->transferred_to_barangay)->toBe($this->b22->id)
        ->and($new->fresh()->is_active)->toBeTrue()
        ->and($household->fresh()->leader_resident_id)->toBeNull()
        ->and($login->fresh()->is_active)->toBeFalse()
        ->and($login->fresh()->resident_id)->toBe($moved->id)
        ->and(AuditLog::where('action', 'deactivate')->where('record_id', $moved->id)->value('user_id'))->toBe($this->admin23->id);
});

it('lets either side ask the other barangay, and tells the admins of both', function () {
    $alert = ($this->alert)(($this->person)($this->b23), ($this->person)($this->b22));

    $this->actingAs($this->admin22)->post("/duplicate-alerts/{$alert->id}/escalate", ['note' => 'Moved here'])->assertSessionHas('success');

    foreach ([$this->admin23->id => 1, $this->admin22->id => 0] as $id => $count) {
        $this->assertDatabaseCount('app_notifications', 1);
        expect(DB::table('app_notifications')->where('user_id', $id)->count())->toBe($count);
    }
});

it('keeps settling a same-barangay duplicate with the admin, and moves the login to the kept record', function () {
    $old = ($this->person)($this->b22);
    $double = ($this->person)($this->b22);
    $login = User::factory()->create(['role' => User::ROLE_RESIDENT, 'barangay_id' => $this->b22->id, 'resident_id' => $double->id]);
    $alert = ($this->alert)($old, $double);

    $this->actingAs($this->bhw22)->post("/duplicate-alerts/{$alert->id}/resolve", ['keep_resident_id' => $old->id])->assertForbidden();
    $this->actingAs($this->admin22)->post("/duplicate-alerts/{$alert->id}/resolve", ['keep_resident_id' => $old->id])->assertSessionHas('success');

    expect($double->fresh()->is_active)->toBeFalse()
        ->and($login->fresh()->resident_id)->toBe($old->id)
        ->and($login->fresh()->is_active)->toBeTrue();
});

it('treats a decided alert as final', function () {
    $a = ($this->person)($this->b22);
    $b = ($this->person)($this->b22);
    $alert = ($this->alert)($a, $b);

    $this->actingAs($this->admin22)->post("/duplicate-alerts/{$alert->id}/dismiss")->assertSessionHas('success');
    $this->actingAs($this->admin22)->post("/duplicate-alerts/{$alert->id}/resolve", ['keep_resident_id' => $a->id])->assertSessionHas('error');
    $this->actingAs($this->admin22)->post("/duplicate-alerts/{$alert->id}/dismiss")->assertSessionHas('error');

    expect($b->fresh()->is_active)->toBeTrue()->and($alert->fresh()->status)->toBe('dismissed');
});

it('shows only the end of another barangay\'s PhilSys number on an alert', function () {
    $theirs = ($this->person)($this->b23, ['philsys_card_no' => '1234-5678-9012']);
    $ours = ($this->person)($this->b22, ['philsys_card_no' => '1234-5678-9012']);
    ($this->alert)($theirs, $ours);

    $this->actingAs($this->bhw22)->get('/duplicate-alerts')->assertInertia(fn ($page) => $page
        ->where('alerts.data.0.resident_one.philsys_card_no', '**** 9012')
        ->where('alerts.data.0.resident_two.philsys_card_no', '1234-5678-9012'));
});

it('lets only the resident or their own barangay apply to a program', function () {
    $agency = PartnerAgency::create(['agency_name' => 'DSWD', 'agency_type' => 'DSWD', 'is_active' => true]);
    $program = Program::create(['title' => 'Aid', 'agency_id' => $agency->id, 'status' => 'active', 'slots_available' => 5]);
    $resident = ($this->person)($this->b22);
    $agencyUser = User::factory()->create(['role' => User::ROLE_PARTNER_AGENCY, 'agency_id' => $agency->id, 'barangay_id' => $this->b22->id]);

    foreach ([$agencyUser, $this->super, $this->bhw23] as $user) {
        $this->actingAs($user)->post("/programs/{$program->id}/apply", ['resident_id' => $resident->id])
            ->assertForbidden()
            ->assertDontSee($resident->last_name);
    }

    expect(ProgramApplication::count())->toBe(0);

    $this->actingAs($this->bhw22)->post("/programs/{$program->id}/apply", ['resident_id' => $resident->id])->assertSessionHas('success');
    expect(ProgramApplication::count())->toBe(1);
});

it('lets only the reviewer who approved a recovery set the new password', function () {
    $resident = User::factory()->create(['role' => User::ROLE_RESIDENT, 'barangay_id' => $this->b22->id]);
    $recovery = PasswordRecoveryRequest::create(['user_id' => $resident->id, 'barangay_id' => $this->b22->id, 'reviewer_role' => User::ROLE_BHW, 'status' => 'pending']);
    $password = ['password' => 'new-password-123', 'password_confirmation' => 'new-password-123'];

    $this->actingAs($this->bhw22)->post("/account-recovery/{$recovery->id}/password", $password)->assertNotFound();
    $this->actingAs($this->bhw22)->post("/account-recovery/{$recovery->id}/approve");
    $this->actingAs($this->bhw23)->post("/account-recovery/{$recovery->id}/password", $password)->assertForbidden();

    // Another BHW of the same barangay did not check this person's identity.
    $held = session()->all();
    $this->flushSession();
    $colleague = User::factory()->create(['role' => User::ROLE_BHW, 'barangay_id' => $this->b22->id]);
    $this->actingAs($colleague)->post("/account-recovery/{$recovery->id}/password", $password)->assertNotFound();

    // Too late.
    $this->travel(16)->minutes();
    $this->actingAs($this->bhw22)->withSession($held)->post("/account-recovery/{$recovery->id}/password", $password)->assertNotFound();
    $this->travelBack();

    expect(Hash::check('new-password-123', $resident->fresh()->password))->toBeFalse();

    $this->actingAs($this->bhw22)->withSession($held)->post("/account-recovery/{$recovery->id}/password", $password)->assertSessionHas('success');
    $this->actingAs($this->bhw22)->withSession($held)->post("/account-recovery/{$recovery->id}/password", $password)->assertNotFound();
});

it('signs a person out everywhere when their password is set for them', function () {
    config(['session.driver' => 'database']);
    DB::table('sessions')->insert(['id' => 'old-device', 'user_id' => $this->bhw22->id, 'payload' => '', 'last_activity' => now()->timestamp]);
    DB::table('sessions')->insert(['id' => 'someone-else', 'user_id' => $this->bhw23->id, 'payload' => '', 'last_activity' => now()->timestamp]);
    $token = $this->bhw22->remember_token;

    $this->actingAs($this->admin22)->post("/staff/{$this->bhw22->id}/reset-password", ['password' => 'A-new-password1'])->assertSessionHasNoErrors();

    expect(DB::table('sessions')->where('id', 'old-device')->exists())->toBeFalse()
        ->and(DB::table('sessions')->where('id', 'someone-else')->exists())->toBeTrue()
        ->and($this->bhw22->fresh()->remember_token)->not->toBe($token);
});

it('holds every account to the same password rule', function () {
    Password::defaults(fn () => Password::min(12)->mixedCase()->numbers()->symbols());
    $agency = PartnerAgency::create(['agency_name' => 'DSWD', 'agency_type' => 'DSWD', 'is_active' => true]);
    $weak = 'password';

    $this->actingAs($this->admin22)->post('/staff', ['name' => 'A', 'email' => 'a@x.test', 'password' => $weak, 'role' => 'bhw'])->assertSessionHasErrors('password');
    $this->actingAs($this->admin22)->post("/staff/{$this->bhw22->id}/reset-password", ['password' => $weak])->assertSessionHasErrors('password');
    $this->actingAs($this->admin22)->post('/partner-agency-accounts', ['name' => 'A', 'email' => 'b@x.test', 'password' => $weak, 'agency_id' => $agency->id])->assertSessionHasErrors('password');
    $this->actingAs($this->bhw22)->post('/residents', ['create_account' => true, 'email' => 'c@x.test', 'password' => $weak, 'password_confirmation' => $weak])->assertSessionHasErrors('password');

    Password::defaults(null);
});

it('asks for no symbol in a live password, only length, both cases and a number', function () {
    Http::fake(); // the leaked-password check finds nothing
    app()->detectEnvironment(fn () => 'production');
    $passes = fn (string $password) => Validator::make(['password' => $password], ['password' => Password::defaults()])->passes();

    expect($passes('Test123123123'))->toBeTrue()
        ->and(Password::defaults()->toPasswordRulesString())->not->toContain('special')
        ->and($passes('test123123123'))->toBeFalse()
        ->and($passes('Test1231'))->toBeFalse();

    app()->detectEnvironment(fn () => 'testing');
});

it('explains a leaked password in plain words', function () {
    $hash = strtoupper(sha1('Test123123123'));
    Http::fake(['api.pwnedpasswords.com/*' => Http::response(substr($hash, 5).':42')]);
    app()->detectEnvironment(fn () => 'production');

    $leaked = Validator::make(['password' => 'Test123123123'], ['password' => Password::defaults()]);
    $missing = Validator::make([], ['password' => ['required']]);

    expect($leaked->errors()->first('password'))->toContain('too common')->not->toContain('data leak')
        ->and($missing->errors()->first('password'))->toBe('The password field is required.');

    app()->detectEnvironment(fn () => 'testing');
});

it('takes the visitor address the host recorded, not the one the visitor claims', function (string $forwarded, string $expected) {
    $request = Request::create('/', server: ['REMOTE_ADDR' => '10.1.2.3', 'HTTP_X_FORWARDED_FOR' => $forwarded, 'HTTP_X_FORWARDED_PROTO' => 'https']);

    TrustProxies::at(explode(',', TrustedProxies::DEFAULT));
    (new TrustProxies)->handle($request, fn ($r) => response('ok'));

    expect($request->ip())->toBe($expected)->and($request->isSecure())->toBeTrue();
})->with([
    'plain visitor' => ['203.0.113.9', '203.0.113.9'],
    'forged address in front' => ['1.1.1.99, 203.0.113.9', '203.0.113.9'],
    'forged address, through Cloudflare' => ['8.8.8.8, 203.0.113.9, 172.68.1.1', '203.0.113.9'],
    'forged private address' => ['10.9.9.9, 203.0.113.9, 162.158.1.1', '203.0.113.9'],
]);
