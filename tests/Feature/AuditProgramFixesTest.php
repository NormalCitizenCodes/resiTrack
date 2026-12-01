<?php

use App\Models\Announcement;
use App\Models\AppNotification;
use App\Models\AuditLog;
use App\Models\Barangay;
use App\Models\Beneficiary;
use App\Models\DuplicateAlert;
use App\Models\PartnerAgency;
use App\Models\Program;
use App\Models\ProgramApplication;
use App\Models\Resident;
use App\Models\ResidentSector;
use App\Models\User;
use App\Models\VulnerabilitySector;
use App\Services\BeneficiaryService;
use App\Services\ProgramEligibilityService;
use App\Services\ResidentStatus;
use App\Services\SectorClassificationService;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

// QA audit, batch 2: correct results (QA-002, 003, 011 to 016, 032, 033).
beforeEach(function () {
    $this->seed(ReferenceDataSeeder::class);
    $this->b22 = Barangay::where('name', 'Barangay 22')->firstOrFail();
    $this->b23 = Barangay::where('name', 'Barangay 23')->firstOrFail();
    $this->agency = PartnerAgency::where('agency_type', 'DSWD')->firstOrFail();
    $agencyUser = fn (?int $barangayId) => User::factory()->create(['role' => User::ROLE_PARTNER_AGENCY, 'agency_id' => $this->agency->id, 'barangay_id' => $barangayId]);
    $this->agencyCity = $agencyUser(null);
    $this->agency22 = $agencyUser($this->b22->id);
    $this->bhw22 = User::factory()->create(['role' => User::ROLE_BHW, 'barangay_id' => $this->b22->id]);
    $this->admin22 = User::factory()->create(['role' => User::ROLE_BARANGAY_ADMIN, 'barangay_id' => $this->b22->id]);
    $this->super = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'barangay_id' => null]);

    $this->resident = fn (Barangay $barangay, array $more = []) => Resident::factory()->create(['barangay_id' => $barangay->id, 'is_active' => true, ...$more]);
    $this->login = fn (Resident $resident) => User::factory()->create(['role' => User::ROLE_RESIDENT, 'barangay_id' => $resident->barangay_id, 'resident_id' => $resident->id]);
    $this->program = fn (array $more = []) => Program::create(['title' => 'Aid', 'agency_id' => $this->agency->id, 'posted_by' => $this->agencyCity->id, 'status' => 'active', 'slots_available' => 5, 'slots_filled' => 0, ...$more])->refresh();
    $this->apply = fn (Program $program, Resident $resident, string $status = 'pending') => ProgramApplication::create(['program_id' => $program->id, 'resident_id' => $resident->id, 'status' => $status, 'applied_at' => now()]);
    $this->approve = function (Program $program, Resident $resident): Beneficiary {
        $application = ($this->apply)($program, $resident);
        expect(app(BeneficiaryService::class)->approve($application, $this->agencyCity))->toBeNull();

        return Beneficiary::where('program_id', $program->id)->where('resident_id', $resident->id)->firstOrFail();
    };
});

// --- QA-002: sectors follow age ---

it('ends an out-of-school youth tag with age, and keeps what was already approved', function () {
    $youth = ($this->resident)($this->b22, ['date_of_birth' => now()->subYears(24)->subDays(300), 'education_status' => 'not_enrolled']);
    app(SectorClassificationService::class)->classify($youth, $this->bhw22->id);
    $program = ($this->program)();
    $program->sectors()->sync(VulnerabilitySector::where('code', 'OSY')->pluck('id'));
    $benefit = ($this->approve)($program, $youth);

    $this->artisan('sectors:refresh-ages')->assertSuccessful();
    expect($youth->sectors()->pluck('code')->all())->toBe(['OSY']);

    $this->travel(100)->days();
    $this->artisan('sectors:refresh-ages')->assertSuccessful();

    expect($youth->sectorTags()->count())->toBe(0)
        ->and($youth->fresh()->is_osy)->toBeFalse()
        ->and(app(ProgramEligibilityService::class)->residentQualifies($program->load('sectors'), $youth->fresh()))->toBeFalse()
        ->and($benefit->fresh()->status)->toBe('active');

    $log = AuditLog::where('table_affected', 'residents')->latest('id')->first();
    expect($log->user_id)->toBeNull()->and($log->new_value)->toContain('"sector_change":"removed"');

    $this->artisan('sectors:refresh-ages')->assertSuccessful();
    expect(AuditLog::where('new_value', 'like', '%sector_change%')->count())->toBe(1);
});

it('puts someone who turned 60 on the waiting list, never straight onto the beneficiary list', function () {
    $elder = ($this->resident)($this->b22, ['date_of_birth' => now()->subYears(60)->addDays(2)]);
    app(SectorClassificationService::class)->classify($elder, $this->bhw22->id);
    $this->artisan('sectors:refresh-ages');
    expect($elder->sectorTags()->count())->toBe(0);

    $this->travel(3)->days();
    $this->artisan('sectors:refresh-ages');

    expect($elder->sectorTags()->pluck('code')->all())->toBe(['SENIOR'])
        ->and($elder->sectors()->count())->toBe(0);
    $this->actingAs($this->bhw22)->get('/sector-lists/senior?status=pending')
        ->assertInertia(fn ($page) => $page->where('residents.total', 1)->where('residents.data.0.id', $elder->id));
});

it('leaves everyone else alone when ages are refreshed', function () {
    $senior = ($this->resident)($this->b22, ['date_of_birth' => now()->subYears(70)]);
    $pwd = ($this->resident)($this->b22, ['date_of_birth' => now()->subYears(40), 'is_pwd' => true]);
    foreach ([$senior, $pwd] as $person) {
        app(SectorClassificationService::class)->classify($person, $this->bhw22->id);
    }
    $inactive = ($this->resident)($this->b22, ['date_of_birth' => now()->subYears(70), 'is_active' => false]);

    expect(app(SectorClassificationService::class)->refreshForAge())->toBe(0)
        ->and(ResidentSector::whereNotNull('verified_at')->count())->toBe(2)
        ->and($inactive->sectorTags()->count())->toBe(0);
});

// --- QA-003, 011: one decision, and never too many ---

it('decides an application once', function () {
    $program = ($this->program)();
    $resident = ($this->resident)($this->b22);
    $login = ($this->login)($resident);
    $application = ($this->apply)($program, $resident);

    $this->actingAs($this->agencyCity)->patch("/applications/{$application->id}", ['status' => 'approved'])->assertSessionHas('success');
    $this->actingAs($this->agencyCity)->patch("/applications/{$application->id}", ['status' => 'rejected'])->assertSessionHas('error');
    $this->actingAs($this->agencyCity)->patch("/applications/{$application->id}", ['status' => 'approved'])->assertSessionHas('error');

    expect($application->fresh()->status)->toBe('approved')
        ->and($program->fresh()->slots_filled)->toBe(1)
        ->and(AppNotification::where('user_id', $login->id)->count())->toBe(1);
});

it('never fills more slots than there are, even from stale copies', function () {
    $program = ($this->program)(['slots_available' => 1]);
    $first = ($this->apply)($program, ($this->resident)($this->b22));
    $second = ($this->apply)($program, ($this->resident)($this->b22));
    // Both reviewers loaded the program while it still had its one free slot.
    $first->load('program');
    $second->load('program');

    expect(app(BeneficiaryService::class)->approve($first, $this->agencyCity))->toBeNull()
        ->and(app(BeneficiaryService::class)->approve($second, $this->agencyCity))->toContain('already filled')
        ->and($program->fresh()->slots_filled)->toBe(1)
        ->and($second->fresh()->status)->toBe('pending');
});

it('answers politely when the resident cancelled a moment earlier', function () {
    $application = ($this->apply)(($this->program)(), ($this->resident)($this->b22));
    ProgramApplication::whereKey($application->id)->delete();

    expect(app(BeneficiaryService::class)->approve($application, $this->agencyCity))->toContain('cancelled')
        ->and(Beneficiary::count())->toBe(0);
});

it('removes a beneficiary only with a reason, frees the slot, and lets them apply again', function () {
    $program = ($this->program)(['slots_available' => 1]);
    $resident = ($this->resident)($this->b22);
    $login = ($this->login)($resident);
    $benefit = ($this->approve)($program, $resident);
    $url = "/programs/{$program->id}/beneficiaries/{$benefit->id}";

    $this->actingAs($this->bhw22)->delete($url, ['reason' => 'Moved away'])->assertForbidden();
    $this->actingAs($this->agencyCity)->delete($url)->assertSessionHasErrors('reason');
    $this->actingAs($this->agencyCity)->delete($url, ['reason' => 'Moved away'])->assertSessionHas('success');
    $this->actingAs($this->agencyCity)->delete($url, ['reason' => 'Moved away'])->assertSessionHas('error');

    expect($benefit->fresh()->status)->toBe('inactive')
        ->and($benefit->fresh()->remarks)->toBe('Moved away')
        ->and($program->fresh()->slots_filled)->toBe(0)
        ->and(AppNotification::where('user_id', $login->id)->where('message', 'like', '%Moved away%')->exists())->toBeTrue()
        ->and(AuditLog::where('action', 'remove')->where('table_affected', 'beneficiaries')->count())->toBe(1);

    $this->actingAs($login)->post("/programs/{$program->id}/apply")->assertSessionHas('success');
    $application = ProgramApplication::where('resident_id', $resident->id)->sole();
    expect($application->status)->toBe('pending');
    $this->actingAs($this->agencyCity)->patch("/applications/{$application->id}", ['status' => 'approved'])->assertSessionHas('success');
    expect(Beneficiary::where('resident_id', $resident->id)->sole()->status)->toBe('active')
        ->and($program->fresh()->slots_filled)->toBe(1);
});

// --- QA-012, 013: slots and dates ---

it('takes no application for a full, ended or closed program', function (array $program) {
    $program = ($this->program)($program);
    $resident = ($this->resident)($this->b22);

    $this->actingAs(($this->login)($resident))->post("/programs/{$program->id}/apply")->assertSessionHas('error');
    $this->actingAs($this->bhw22)->post("/programs/{$program->id}/apply", ['resident_id' => $resident->id])->assertSessionHas('error');
    expect(ProgramApplication::count())->toBe(0);
})->with([
    'full' => [['slots_available' => 1, 'slots_filled' => 1]],
    'ended' => [['end_date' => '2020-01-01']],
    'closed' => [['status' => 'inactive']],
]);

it('keeps a program open through its whole last day in the Philippines', function () {
    $program = ($this->program)(['end_date' => '2026-12-10']);

    $this->travelTo('2026-12-10 15:59:00'); // 11:59 PM in Manila
    expect($program->closedReason())->toBeNull();
    $this->travelTo('2026-12-10 16:01:00');
    expect($program->closedReason())->not->toBeNull();
});

it('refuses to endorse a deactivated resident', function () {
    $resident = ($this->resident)($this->b22, ['is_active' => false]);
    $program = ($this->program)();

    $this->actingAs($this->bhw22)->post("/programs/{$program->id}/apply", ['resident_id' => $resident->id])->assertSessionHas('error');
    expect(ProgramApplication::count())->toBe(0);
});

it('cannot lower the slots below what is filled, or lose beneficiaries by deleting', function () {
    $program = ($this->program)();
    ($this->approve)($program, ($this->resident)($this->b22));
    ($this->approve)($program, ($this->resident)($this->b22));
    $form = ['title' => 'Aid', 'status' => 'active'];

    $this->actingAs($this->agencyCity)->put("/programs/{$program->id}", [...$form, 'slots_available' => 1])->assertSessionHasErrors('slots_available');
    $this->actingAs($this->agencyCity)->put("/programs/{$program->id}", [...$form, 'slots_available' => 2])->assertSessionHasNoErrors();
    $this->actingAs($this->agencyCity)->put("/programs/{$program->id}", [...$form, 'slots_available' => 0])->assertSessionHasNoErrors();

    $this->actingAs($this->agencyCity)->delete("/programs/{$program->id}")->assertRedirect("/programs/{$program->id}");
    expect($program->fresh()->status)->toBe('inactive')->and(Beneficiary::count())->toBe(2);

    $empty = ($this->program)();
    $this->actingAs($this->agencyCity)->delete("/programs/{$empty->id}")->assertRedirect('/programs');
    expect($empty->fresh())->toBeNull();
});

it('shows a closed program only to the people it concerns', function () {
    $program = ($this->program)(['status' => 'inactive', 'barangay_id' => $this->b23->id]);
    $applicant = ($this->resident)($this->b23);
    ($this->apply)($program, $applicant);

    $this->get("/programs/{$program->id}")->assertNotFound();
    $this->actingAs($this->bhw22)->get("/programs/{$program->id}")->assertNotFound();
    $this->actingAs(($this->login)(($this->resident)($this->b22)))->get("/programs/{$program->id}")->assertNotFound();
    $this->actingAs(($this->login)($applicant))->get("/programs/{$program->id}")->assertOk();
    $this->actingAs($this->agencyCity)->get("/programs/{$program->id}")->assertOk();
    $this->actingAs($this->super)->get("/programs/{$program->id}")->assertOk();
});

// --- QA-014: an agency account of one barangay ---

it('keeps a barangay agency account to its own residents on a city-wide program', function () {
    $program = ($this->program)();
    $ours = ($this->approve)($program, ($this->resident)($this->b22));
    $theirs = ($this->approve)($program, ($this->resident)($this->b23));
    $waiting = ($this->apply)($program, ($this->resident)($this->b23));

    $this->actingAs($this->agency22)->get("/programs/{$program->id}")->assertInertia(fn ($page) => $page
        ->has('applications', 1)->has('beneficiaries', 1)->where('beneficiaries.0.id', $ours->id));
    $this->actingAs($this->agency22)->get('/applications/review?status=all')->assertInertia(fn ($page) => $page->where('applications.total', 1));
    $this->actingAs($this->agency22)->get('/beneficiaries')->assertInertia(fn ($page) => $page->where('beneficiaries.total', 1));
    $this->actingAs($this->agency22)->patch("/applications/{$waiting->id}", ['status' => 'approved'])->assertForbidden();
    $this->actingAs($this->agency22)->delete("/programs/{$program->id}/beneficiaries/{$theirs->id}", ['reason' => 'Not ours'])->assertForbidden();

    $this->actingAs($this->agencyCity)->get("/programs/{$program->id}")->assertInertia(fn ($page) => $page->has('applications', 3)->has('beneficiaries', 2));
    $this->actingAs($this->agencyCity)->patch("/applications/{$waiting->id}", ['status' => 'approved'])->assertSessionHas('success');
});

it('tells an agency about an applicant once a day, and only accounts that review them', function () {
    $program = ($this->program)();
    $login = ($this->login)(($this->resident)($this->b23));

    foreach (range(1, 4) as $round) {
        $this->actingAs($login)->post("/programs/{$program->id}/apply")->assertSessionHas('success');
        $this->actingAs($login)->delete('/my-applications/'.ProgramApplication::sole()->id)->assertSessionHas('success');
    }

    expect(AppNotification::where('user_id', $this->agencyCity->id)->count())->toBe(1)
        ->and(AppNotification::where('user_id', $this->agency22->id)->count())->toBe(0);
});

// --- QA-015, 016: announcements ---

it('sends a super admin post to every barangay', function () {
    $people = collect([$this->b22, $this->b23])->map(fn ($barangay) => ($this->login)(($this->resident)($barangay)));

    $this->actingAs($this->super)->post('/announcements', ['title' => 'Typhoon', 'content' => 'Stay inside', 'category' => 'emergency'])
        ->assertSessionHas('success', 'Announcement posted. 2 resident(s) notified.');

    foreach ($people as $person) {
        expect(AppNotification::where('user_id', $person->id)->where('type', 'emergency')->count())->toBe(1);
        $this->actingAs($person)->get('/announcements')->assertInertia(fn ($page) => $page->has('announcements.data', 1)->where('announcements.data.0.can_edit', false));
        $this->actingAs($person)->get('/dashboard')->assertInertia(fn ($page) => $page->has('emergencies', 1));
        $this->actingAs($person)->post('/announcements/'.Announcement::sole()->id.'/read')->assertRedirect();
    }

    // Barangay admins see it, but only the super admin changes it.
    $id = Announcement::sole()->id;
    $this->actingAs($this->admin22)->get('/announcements')->assertInertia(fn ($page) => $page->has('announcements.data', 1)->where('announcements.data.0.can_edit', false));
    $this->actingAs($this->admin22)->delete("/announcements/{$id}")->assertForbidden();
    $this->actingAs($this->admin22)->post("/announcements/{$id}/end")->assertForbidden();
    $this->actingAs($this->super)->post("/announcements/{$id}/end")->assertSessionHas('success');
});

it('keeps barangay posts in their barangay, for residents and agency accounts', function () {
    foreach ([$this->b22, $this->b23] as $barangay) {
        Announcement::create(['posted_by' => $this->super->id, 'barangay_id' => $barangay->id, 'title' => $barangay->name, 'content' => 'x', 'posted_at' => now()]);
    }
    $person = ($this->login)(($this->resident)($this->b22));

    foreach ([$person, $this->agency22, $this->admin22] as $viewer) {
        $this->actingAs($viewer)->get('/announcements')->assertInertia(fn ($page) => $page->has('announcements.data', 1)->where('announcements.data.0.title', 'Barangay 22'));
    }
    $this->actingAs($this->agencyCity)->get('/announcements')->assertInertia(fn ($page) => $page->has('announcements.data', 2));
});

// --- QA-032: deactivated residents ---

it('ends the benefits of a deactivated resident and opens their slot', function () {
    $program = ($this->program)(['slots_available' => 1]);
    $resident = ($this->resident)($this->b22, ['date_of_birth' => now()->subYears(70)]);
    $login = ($this->login)($resident);
    $benefit = ($this->approve)($program, $resident);

    $this->actingAs($this->admin22)->delete("/residents/{$resident->id}")->assertSessionHas('success');
    expect($benefit->fresh()->status)->toBe('inactive')
        ->and($program->fresh()->slots_filled)->toBe(0)
        ->and($login->fresh()->is_active)->toBeFalse();

    $this->actingAs($this->bhw22)->post("/sector-lists/senior/residents/{$resident->id}/verify")->assertForbidden();

    $this->actingAs($this->admin22)->post("/residents/{$resident->id}/toggle")->assertSessionHas('success');
    expect($login->fresh()->is_active)->toBeTrue()
        ->and($benefit->fresh()->status)->toBe('inactive')
        ->and($resident->sectorTags()->pluck('code')->all())->toBe(['SENIOR']);
    $this->actingAs($login->fresh())->post("/programs/{$program->id}/apply")->assertSessionHas('success');
});

it('refuses to approve someone deactivated while their application waited', function () {
    $resident = ($this->resident)($this->b22);
    $application = ($this->apply)(($this->program)(), $resident);
    app(ResidentStatus::class)->deactivate($resident, $this->admin22);

    $this->actingAs($this->agencyCity)->patch("/applications/{$application->id}", ['status' => 'approved'])->assertSessionHas('error');
    expect(Beneficiary::count())->toBe(0);
});

it('moves what a duplicate record was given to the kept record', function () {
    $kept = ($this->resident)($this->b22);
    $double = ($this->resident)($this->b22);
    $program = ($this->program)(['slots_available' => 1]);
    $both = ($this->program)(['title' => 'Both']);
    $benefit = ($this->approve)($program, $double);
    ($this->approve)($both, $kept);
    ($this->approve)($both, $double);
    $alert = DuplicateAlert::create(['resident_id_1' => $kept->id, 'resident_id_2' => $double->id, 'similarity_score' => 1, 'match_basis' => 'name_dob', 'status' => 'pending']);

    $this->actingAs($this->admin22)->post("/duplicate-alerts/{$alert->id}/resolve", ['keep_resident_id' => $kept->id])->assertSessionHas('success');

    expect($benefit->fresh()->resident_id)->toBe($kept->id)
        ->and($benefit->fresh()->status)->toBe('active')
        ->and($program->fresh()->slots_filled)->toBe(1)
        ->and($both->fresh()->slots_filled)->toBe(1)
        ->and(Beneficiary::where('resident_id', $double->id)->where('status', 'active')->count())->toBe(0);
});
