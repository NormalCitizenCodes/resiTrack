<?php

use App\Models\AuditLog;
use App\Models\Barangay;
use App\Models\Concern;
use App\Models\DocumentRequest;
use App\Models\Household;
use App\Models\PartnerAgency;
use App\Models\Program;
use App\Models\ProgramApplication;
use App\Models\Resident;
use App\Models\User;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(ReferenceDataSeeder::class);
    $this->barangay = Barangay::where('name', 'Barangay 22')->first();

    $this->household = Household::factory()->create(['barangay_id' => $this->barangay->id]);
    $this->resident = Resident::factory()->create([
        'barangay_id' => $this->barangay->id,
        'household_id' => $this->household->id,
        'sex' => 'female',
        'date_of_birth' => now()->subYears(35)->toDateString(),
        'occupation' => 'Vendor',
        'monthly_income' => 15000,
    ]);
    $this->account = User::factory()->create([
        'role' => User::ROLE_RESIDENT,
        'barangay_id' => $this->barangay->id,
        'resident_id' => $this->resident->id,
    ]);
});

/** True when the session holds a "slow down" style message from a rate limit, not a normal refusal. */
function wasSlowedDown(string $words = 'a little fast'): Closure
{
    return fn (?string $message) => $message !== null && str_contains($message, $words);
}

it('stops a burst of concerns with a friendly message and no new rows', function () {
    foreach (range(1, 3) as $i) {
        $this->actingAs($this->account)->post('/concerns', ['category' => 'streetlight', 'description' => "Streetlight {$i} is out at night."])
            ->assertSessionHasNoErrors()
            ->assertSessionMissing('error');
    }

    // Also sent as an error, so the form keeps the text instead of clearing as after a send.
    $this->actingAs($this->account)->post('/concerns', ['category' => 'garbage', 'description' => 'Garbage was not collected.'])
        ->assertRedirect()
        ->assertSessionHas('error', wasSlowedDown())
        ->assertSessionHasErrors('limit');

    expect(Concern::count())->toBe(3);
});

it('caps a request-then-cancel loop of certificate requests at ten a day', function () {
    foreach (range(1, 10) as $i) {
        $this->actingAs($this->account)->post('/documents', ['type' => 'clearance', 'purpose' => 'Employment'])->assertSessionMissing('error');
        $request = DocumentRequest::latest('id')->firstOrFail();
        $this->actingAs($this->account)->delete("/documents/{$request->id}")->assertSessionMissing('error');

        // Past the per-minute limit, so only the daily one is left to stop the loop.
        $this->travel(61)->seconds();
    }

    $this->actingAs($this->account)->post('/documents', ['type' => 'clearance', 'purpose' => 'Employment'])
        ->assertRedirect()
        ->assertSessionHas('error', wasSlowedDown('many certificate requests today'));

    expect(DocumentRequest::count())->toBe(0)
        ->and(AuditLog::where('table_affected', 'document_requests')->where('action', 'create')->count())->toBe(10);
});

it('stops a burst of certificate requests within a minute', function () {
    foreach (DocumentRequest::TYPES as $type) {
        $this->actingAs($this->account)->post('/documents', ['type' => $type, 'purpose' => 'Employment'])->assertSessionMissing('error');
    }

    // Two more attempts that fail validation (already open) still count as attempts.
    $this->actingAs($this->account)->post('/documents', ['type' => 'clearance', 'purpose' => 'Employment']);
    $this->actingAs($this->account)->post('/documents', ['type' => 'clearance', 'purpose' => 'Employment']);

    $request = DocumentRequest::where('type', 'clearance')->firstOrFail();
    $this->actingAs($this->account)->delete("/documents/{$request->id}");

    $this->actingAs($this->account)->post('/documents', ['type' => 'clearance', 'purpose' => 'Employment'])
        ->assertSessionHas('error', wasSlowedDown());

    expect(DocumentRequest::count())->toBe(2);
});

it('stops a burst of program applications', function () {
    $agency = PartnerAgency::where('agency_type', 'DSWD')->firstOrFail();
    $programs = collect(range(1, 11))->map(fn (int $i) => Program::create([
        'agency_id' => $agency->id,
        'title' => "Open Program {$i}",
        'slots_available' => 10,
        'status' => 'active',
    ]));

    foreach ($programs->take(10) as $program) {
        $this->actingAs($this->account)->post("/programs/{$program->id}/apply")->assertSessionMissing('error');
    }

    $this->actingAs($this->account)->post("/programs/{$programs->last()->id}/apply")
        ->assertSessionHas('error', wasSlowedDown());

    expect(ProgramApplication::count())->toBe(10);
});

it('limits profile saves per minute and per hour', function () {
    foreach (range(1, 10) as $i) {
        $this->actingAs($this->account)->put('/my-profile', ['occupation' => "Job {$i}"])->assertSessionMissing('error');
    }

    $this->actingAs($this->account)->put('/my-profile', ['occupation' => 'Too fast'])
        ->assertSessionHas('error', wasSlowedDown());
    expect($this->resident->fresh()->occupation)->toBe('Job 10');

    foreach (range(11, 30) as $i) {
        if ($i % 10 === 1) {
            $this->travel(61)->seconds();
        }
        $this->actingAs($this->account)->put('/my-profile', ['occupation' => "Job {$i}"])->assertSessionMissing('error');
    }

    $this->travel(61)->seconds();
    $this->actingAs($this->account)->put('/my-profile', ['occupation' => 'Too many'])
        ->assertSessionHas('error', wasSlowedDown('many times in the last hour'));

    expect($this->resident->fresh()->occupation)->toBe('Job 30')
        ->and(AuditLog::where('table_affected', 'residents')->where('record_id', $this->resident->id)->count())->toBe(30);
});

it('also limits the account settings profile form', function () {
    foreach (range(1, 10) as $i) {
        $this->actingAs($this->account)->patch('/settings/profile', ['name' => "Name {$i}", 'email' => $this->account->email]);
    }

    $this->actingAs($this->account)->patch('/settings/profile', ['name' => 'Too fast', 'email' => $this->account->email])
        ->assertSessionHas('error', wasSlowedDown());

    expect($this->account->fresh()->name)->toBe('Name 10');
});

it('writes nothing when a profile is saved without changes', function () {
    $this->actingAs($this->account)->put('/my-profile', [
        'occupation' => 'Vendor',
        'monthly_income' => '15000',
        'is_pregnant' => false,
    ])->assertRedirect(route('my-profile.edit'))->assertSessionHas('success', 'Your profile was updated.');

    expect(AuditLog::where('table_affected', 'residents')->count())->toBe(0);
});

it('lists only the changed fields in the profile audit entry', function () {
    $this->actingAs($this->account)->put('/my-profile', ['occupation' => 'Teacher', 'monthly_income' => '15000'])->assertSessionHasNoErrors();

    $entry = AuditLog::where('table_affected', 'residents')->sole();
    expect(json_decode($entry->new_value, true)['fields'])->toBe(['occupation']);
});

it('writes nothing when the current household head is chosen again', function () {
    $this->household->update(['leader_resident_id' => $this->resident->id]);

    $this->actingAs($this->account)->put('/my-household/leader', ['resident_id' => $this->resident->id])
        ->assertRedirect()
        ->assertSessionHas('success', fn (string $message) => str_contains($message, 'already your household head'));

    expect(AuditLog::where('table_affected', 'households')->count())->toBe(0);
});

it('shares the household head limit between two adults of the same household', function () {
    $partner = Resident::factory()->create([
        'barangay_id' => $this->barangay->id,
        'household_id' => $this->household->id,
        'date_of_birth' => now()->subYears(37)->toDateString(),
    ]);
    $partnerAccount = User::factory()->create([
        'role' => User::ROLE_RESIDENT,
        'barangay_id' => $this->barangay->id,
        'resident_id' => $partner->id,
    ]);

    // Each adult names the other, three times each: six real changes.
    foreach (range(1, 3) as $round) {
        $this->actingAs($this->account)->put('/my-household/leader', ['resident_id' => $partner->id])->assertSessionMissing('error');
        $this->actingAs($partnerAccount)->put('/my-household/leader', ['resident_id' => $this->resident->id])->assertSessionMissing('error');
    }

    $this->actingAs($this->account)->put('/my-household/leader', ['resident_id' => $partner->id])
        ->assertSessionHas('error', wasSlowedDown('several times in the last hour'));

    expect($this->household->fresh()->leader_resident_id)->toBe($this->resident->id)
        ->and(AuditLog::where('table_affected', 'households')->count())->toBe(6);
});

it('caps everything a resident submits in a minute, but never staff', function () {
    foreach (range(1, 30) as $i) {
        $this->actingAs($this->account)->post('/notifications/read-all')->assertSessionMissing('error');
    }

    $this->actingAs($this->account)->post('/notifications/read-all')->assertSessionHas('error', wasSlowedDown());

    // Opening pages is never limited.
    $this->actingAs($this->account)->get('/my-household')->assertOk();

    $bhw = User::factory()->create(['role' => User::ROLE_BHW, 'barangay_id' => $this->barangay->id]);
    $other = Resident::factory()->create([
        'barangay_id' => $this->barangay->id,
        'household_id' => $this->household->id,
        'date_of_birth' => now()->subYears(50)->toDateString(),
    ]);

    foreach (range(1, 35) as $i) {
        $leader = $i % 2 === 0 ? $this->resident : $other;
        $this->actingAs($bhw)->put("/households/{$this->household->id}/leader", ['resident_id' => $leader->id])
            ->assertSessionHasNoErrors()
            ->assertSessionMissing('error');
    }
});

it('shows the branded page when a guest opens the reactivation page too often', function () {
    foreach (range(1, 10) as $i) {
        $this->get('/account-reactivation/request')->assertOk();
    }

    $this->get('/account-reactivation/request')
        ->assertStatus(429)
        ->assertInertia(fn ($page) => $page->component('error')->where('status', 429));
});

it('never shows a guest the full name or email of a deactivated account', function () {
    $this->resident->assignOfficialId();
    $this->account->update(['name' => 'Juana Santos Reyes', 'email' => 'juana.reyes@example.com', 'is_active' => false]);

    $response = $this->get('/account-reactivation/request?identifier='.$this->resident->fresh()->resident_id)
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('account.initials', 'J. S. R.')
            ->where('account.email', 'j***@example.com')
            ->where('account.barangay', 'Barangay 22')
            ->missing('account.name'));

    $response->assertDontSee('juana.reyes@example.com')
        ->assertDontSee('Juana Santos Reyes')
        ->assertDontSee('Juana');
});

it('turns off the old password when Google proves the email of an unverified account', function () {
    $planted = User::factory()->unverified()->create([
        'role' => User::ROLE_RESIDENT,
        'barangay_id' => $this->barangay->id,
        'email' => 'maria@example.com',
        'password' => Hash::make('planted-password'),
        'registration_id' => 'REG-000777',
        'remember_token' => 'planted-token',
    ]);
    $planted->passkeys()->create(['name' => 'Planted key', 'credential_id' => 'planted-credential', 'credential' => ['id' => 'planted-credential']]);

    // Production keeps sessions in the database, so a session the registrant left open is a row.
    config(['session.driver' => 'database']);
    DB::table('sessions')->insert(['id' => 'planted-session', 'user_id' => $planted->id, 'ip_address' => '10.0.0.9', 'user_agent' => 'test', 'payload' => '', 'last_activity' => now()->timestamp]);

    Socialite::fake('google', SocialiteUser::fake(['id' => 'google-901', 'email' => 'maria@example.com']));

    $this->get(route('auth.google.callback'))->assertRedirect(route('dashboard', absolute: false));

    $fresh = $planted->fresh();
    $this->assertAuthenticatedAs($planted);
    expect(Hash::check('planted-password', $fresh->password))->toBeFalse()
        ->and($fresh->remember_token)->not->toBe('planted-token')
        ->and($fresh->hasVerifiedEmail())->toBeTrue()
        ->and($fresh->passkeys()->count())->toBe(0)
        ->and(DB::table('sessions')->where('id', 'planted-session')->exists())->toBeFalse();
});

it('keeps the password of an account that was already verified', function () {
    $verified = User::factory()->create([
        'role' => User::ROLE_RESIDENT,
        'barangay_id' => $this->barangay->id,
        'email' => 'verified@example.com',
        'password' => Hash::make('own-password'),
    ]);

    Socialite::fake('google', SocialiteUser::fake(['id' => 'google-902', 'email' => 'verified@example.com']));

    $this->get(route('auth.google.callback'))->assertRedirect(route('dashboard', absolute: false));

    $this->assertAuthenticatedAs($verified);
    expect(Hash::check('own-password', $verified->fresh()->password))->toBeTrue();
});

it('does not match an account by an email Google has not confirmed', function () {
    $user = User::factory()->unverified()->create([
        'role' => User::ROLE_RESIDENT,
        'barangay_id' => $this->barangay->id,
        'email' => 'unconfirmed@example.com',
        'password' => Hash::make('own-password'),
        'registration_id' => 'REG-000778',
    ]);

    Socialite::fake('google', SocialiteUser::fake(['id' => 'google-903', 'email' => 'unconfirmed@example.com', 'email_verified' => false]));

    $this->get(route('auth.google.callback'))
        ->assertRedirect(route('login'))
        ->assertSessionHasErrors('email');

    $this->assertGuest();
    expect($user->fresh()->google_id)->toBeNull()
        ->and(Hash::check('own-password', $user->fresh()->password))->toBeTrue();
});

it('never slows down staff endorsing residents for a program', function () {
    $bhw = User::factory()->create(['role' => User::ROLE_BHW, 'barangay_id' => $this->barangay->id]);
    $agency = PartnerAgency::where('agency_type', 'DSWD')->firstOrFail();
    $program = Program::create(['agency_id' => $agency->id, 'title' => 'Open to all', 'slots_available' => 0, 'status' => 'active']);
    $residents = Resident::factory()->count(12)->create(['barangay_id' => $this->barangay->id, 'is_active' => true]);

    foreach ($residents as $resident) {
        $this->actingAs($bhw)->post("/programs/{$program->id}/apply", ['resident_id' => $resident->id])->assertSessionMissing('error');
    }

    expect(ProgramApplication::where('program_id', $program->id)->count())->toBe(12);
});

it('gives every spelling of a Resident ID the same sign-in tries', function () {
    $this->resident->assignOfficialId();
    $id = $this->resident->fresh()->resident_id;

    foreach (range(1, 5) as $i) {
        $this->post(route('login.store'), ['email' => $id, 'password' => 'wrong-password'])->assertSessionHasErrors();
    }

    // Hyphens or dots reach the same account, so they must not bring fresh tries.
    $this->post(route('login.store'), ['email' => 'R.E.S.'.substr($id, 3), 'password' => 'wrong-password'])
        ->assertTooManyRequests();
});

it('moves the Google link to the real owner when an account is taken over', function () {
    // The registrant linked their own Google account, then typed someone else's email.
    $planted = User::factory()->unverified()->create([
        'role' => User::ROLE_RESIDENT,
        'barangay_id' => $this->barangay->id,
        'email' => 'victim@example.com',
        'google_id' => 'google-squatter',
        'registration_id' => 'REG-000779',
    ]);

    Socialite::fake('google', SocialiteUser::fake(['id' => 'google-owner', 'email' => 'victim@example.com']));
    $this->get(route('auth.google.callback'))->assertRedirect(route('dashboard', absolute: false));

    expect($planted->fresh()->google_id)->toBe('google-owner');

    auth()->logout();
    Socialite::fake('google', SocialiteUser::fake(['id' => 'google-squatter', 'email' => 'squatter@example.com']));
    $this->get(route('auth.google.callback'));

    $this->assertGuest();
});

it('limits password guesses on the confirm-password screen', function () {
    foreach (range(1, 6) as $i) {
        $this->actingAs($this->account)->post(route('password.confirm.store'), ['password' => "guess-{$i}"])->assertSessionHasErrors('password');
    }

    $this->actingAs($this->account)->post(route('password.confirm.store'), ['password' => 'password'])
        ->assertSessionHasErrors(['password' => 'You are going a little fast. Please wait a minute, then try again.']);
});
