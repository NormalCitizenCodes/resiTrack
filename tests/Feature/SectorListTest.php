<?php

use App\Models\AppNotification;
use App\Models\AuditLog;
use App\Models\Barangay;
use App\Models\PartnerAgency;
use App\Models\Program;
use App\Models\Resident;
use App\Models\User;
use App\Models\VulnerabilitySector;
use App\Services\ActivityLogPresenter;
use App\Services\ProgramEligibilityService;
use App\Services\SectorClassificationService;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(ReferenceDataSeeder::class);
    $this->b22 = Barangay::where('name', 'Barangay 22')->first();
    $this->b23 = Barangay::where('name', 'Barangay 23')->first();
    $this->senior = VulnerabilitySector::where('code', 'SENIOR')->first();
    $this->pwd = VulnerabilitySector::where('code', 'PWD')->first();

    $this->bhw = User::factory()->create(['role' => User::ROLE_BHW, 'barangay_id' => $this->b22->id]);
    $this->secretary = User::factory()->create(['role' => User::ROLE_BARANGAY_ADMIN, 'barangay_id' => $this->b22->id]);

    // A 70-year-old the rules tag as senior, with no staff member verifying it yet.
    $this->elder = Resident::factory()->create(['barangay_id' => $this->b22->id, 'date_of_birth' => now()->subYears(70)->toDateString()]);
    app(SectorClassificationService::class)->classify($this->elder);
    $this->elderAccount = User::factory()->create(['role' => User::ROLE_RESIDENT, 'barangay_id' => $this->b22->id, 'resident_id' => $this->elder->id]);
});

function isBeneficiary(Resident $resident, string $code): bool
{
    return $resident->fresh()->sectors()->where('code', $code)->exists();
}

it('lists an eligible resident as awaiting verification, not as a beneficiary', function () {
    $this->actingAs($this->bhw)->get('/sector-lists/senior?status=pending')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('sector-lists/index')
            ->where('sector.code', 'SENIOR')
            ->where('residents.data.0.id', $this->elder->id)
            ->where('sectors.0.pending_count', 1)
            ->where('sectors.0.verified_count', 0));

    $this->actingAs($this->bhw)->get('/sector-lists/senior')
        ->assertInertia(fn ($page) => $page->has('residents.data', 0));
});

it('opens the first sector when no sector is named', function () {
    $this->actingAs($this->bhw)->get('/sector-lists')->assertRedirect('/sector-lists/senior');
});

it('lets the BHW or the secretary verify an eligible resident, who is told about it', function (string $who) {
    $this->actingAs($this->{$who})->post("/sector-lists/senior/residents/{$this->elder->id}/verify")->assertRedirect();

    $tag = $this->elder->fresh()->sectors()->where('code', 'SENIOR')->first();
    expect($tag)->not->toBeNull()
        ->and($tag->pivot->verified_by)->toBe($this->{$who}->id)
        ->and(AppNotification::where('user_id', $this->elderAccount->id)->where('title', 'You are now a Senior Citizen Beneficiary')->exists())->toBeTrue();

    $log = AuditLog::where('action', 'verify')->where('table_affected', 'resident_sectors')->first();
    expect(app(ActivityLogPresenter::class)->describe($log)['summary'] ?? null)->toBe('Verified a beneficiary');
})->with(['bhw', 'secretary']);

it('counts a sector for programs only once it is verified', function () {
    $agency = PartnerAgency::where('agency_type', 'DSWD')->first();
    $program = Program::create(['agency_id' => $agency->id, 'title' => 'Social Pension', 'slots_available' => 0, 'slots_filled' => 0, 'status' => 'active']);
    $program->sectors()->attach($this->senior->id);
    $eligibility = app(ProgramEligibilityService::class);

    expect($eligibility->residentQualifies($program->load('sectors'), $this->elder->fresh()->load('sectors')))->toBeFalse()
        ->and($eligibility->eligibleResidents($program, $this->b22->id))->toHaveCount(0);

    $this->actingAs($this->bhw)->post("/sector-lists/senior/residents/{$this->elder->id}/verify");

    expect($eligibility->residentQualifies($program->load('sectors'), $this->elder->fresh()->load('sectors')))->toBeTrue()
        ->and($eligibility->eligibleResidents($program, $this->b22->id))->toHaveCount(1);
});

it('shows the resident "Eligible" before verification and "Beneficiary" after', function () {
    $this->actingAs($this->elderAccount)->get('/dashboard')
        ->assertInertia(fn ($page) => $page
            ->where('sectors.0.code', 'SENIOR')
            ->where('sectors.0.short_name', 'Senior Citizen')
            ->where('sectors.0.verified', false));

    $this->actingAs($this->bhw)->post("/sector-lists/senior/residents/{$this->elder->id}/verify");

    $this->actingAs($this->elderAccount)->get('/dashboard')
        ->assertInertia(fn ($page) => $page->where('sectors.0.verified', true));
});

it('moves a removed beneficiary back to awaiting verification', function () {
    $this->actingAs($this->bhw)->post("/sector-lists/senior/residents/{$this->elder->id}/verify");
    $this->actingAs($this->secretary)->post("/sector-lists/senior/residents/{$this->elder->id}/unverify", ['reason' => 'ID did not match'])->assertRedirect();

    expect(isBeneficiary($this->elder, 'SENIOR'))->toBeFalse()
        ->and($this->elder->fresh()->sectorTags()->where('code', 'SENIOR')->exists())->toBeTrue();
});

it('adds a PWD by hand once staff have seen the proof, verifying the tag at once', function () {
    $person = Resident::factory()->create(['barangay_id' => $this->b22->id, 'is_pwd' => false]);

    $this->actingAs($this->bhw)->post('/sector-lists/pwd/residents', ['resident_id' => $person->id])->assertSessionHasNoErrors();

    expect($person->fresh()->is_pwd)->toBeTrue()
        ->and(isBeneficiary($person, 'PWD'))->toBeTrue()
        ->and(AuditLog::where('action', 'add')->where('table_affected', 'resident_sectors')->where('record_id', $person->id)->exists())->toBeTrue();
});

it('refuses to add a resident to a rule-based list they do not meet, changing nothing', function () {
    $young = Resident::factory()->create(['barangay_id' => $this->b22->id, 'date_of_birth' => now()->subYears(30)->toDateString()]);

    $this->actingAs($this->bhw)->post('/sector-lists/senior/residents', ['resident_id' => $young->id])
        ->assertSessionHasErrors('resident_id');

    expect($young->fresh()->sectorTags)->toHaveCount(0);
});

it('needs a plausible expected month to add a pregnant woman', function () {
    $woman = Resident::factory()->create(['barangay_id' => $this->b22->id, 'sex' => 'female', 'date_of_birth' => now()->subYears(28)->toDateString()]);

    $this->actingAs($this->bhw)->post('/sector-lists/pregnant/residents', ['resident_id' => $woman->id])
        ->assertSessionHasErrors('expected_month');
    expect($woman->fresh()->is_pregnant)->toBeFalse();

    $this->actingAs($this->bhw)->post('/sector-lists/pregnant/residents', ['resident_id' => $woman->id, 'expected_month' => now()->addMonths(4)->format('Y-m')])
        ->assertSessionHasNoErrors();

    $fresh = $woman->fresh();
    expect($fresh->is_pregnant)->toBeTrue()
        ->and($fresh->pregnancy_source)->toBe('staff')
        ->and(isBeneficiary($fresh, 'PREGNANT'))->toBeTrue();
});

it('keeps each barangay to its own lists', function () {
    $outsider = User::factory()->create(['role' => User::ROLE_BHW, 'barangay_id' => $this->b23->id]);

    $this->actingAs($outsider)->post("/sector-lists/senior/residents/{$this->elder->id}/verify")->assertForbidden();
    $this->actingAs($outsider)->post('/sector-lists/pwd/residents', ['resident_id' => $this->elder->id])->assertSessionHasErrors('resident_id');
    $this->actingAs($outsider)->get('/sector-lists/senior?status=pending')
        ->assertInertia(fn ($page) => $page->has('residents.data', 0)->where('sectors.0.pending_count', 0));

    expect(isBeneficiary($this->elder, 'SENIOR'))->toBeFalse()
        ->and($this->elder->fresh()->is_pwd)->toBeFalse();
});

it('lets the super admin read every barangay\'s lists but change none', function () {
    $superAdmin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);

    $this->actingAs($superAdmin)->get('/sector-lists/senior?status=pending')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('residents.data.0.id', $this->elder->id)->where('canManage', false));

    $this->actingAs($superAdmin)->post("/sector-lists/senior/residents/{$this->elder->id}/verify")->assertForbidden();
});

it('keeps residents, agencies and unknown sectors out', function () {
    $agency = User::factory()->create(['role' => User::ROLE_PARTNER_AGENCY]);

    $this->actingAs($this->elderAccount)->get('/sector-lists/senior')->assertForbidden();
    $this->actingAs($agency)->get('/sector-lists/senior')->assertForbidden();
    $this->actingAs($this->bhw)->get('/sector-lists/astronaut')->assertNotFound();
});

it('badges the sidebar with how many tags wait for verification', function () {
    $this->actingAs($this->bhw)->get('/dashboard')
        ->assertInertia(fn ($page) => $page->where('navCounts.sectorTags', 1));
});
