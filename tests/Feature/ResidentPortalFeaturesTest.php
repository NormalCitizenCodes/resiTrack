<?php

use App\Models\Announcement;
use App\Models\Barangay;
use App\Models\PartnerAgency;
use App\Models\Program;
use App\Models\ProgramApplication;
use App\Models\Resident;
use App\Models\User;
use App\Models\VulnerabilitySector;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(ReferenceDataSeeder::class);
    $this->barangay = Barangay::where('name', 'Barangay 22')->first();
    $this->agency = PartnerAgency::where('agency_type', 'DSWD')->first();
    $this->seniorSector = VulnerabilitySector::where('code', 'SENIOR')->first();
    $this->pwdSector = VulnerabilitySector::where('code', 'PWD')->first();

    $this->agencyUser = User::factory()->create([
        'role' => User::ROLE_PARTNER_AGENCY,
        'agency_id' => $this->agency->id,
    ]);

    $this->senior = Resident::factory()->create([
        'barangay_id' => $this->barangay->id,
        'is_senior_citizen' => true,
    ]);
    $this->senior->sectors()->attach($this->seniorSector->id, ['verified_at' => now()]);

    $this->residentUser = User::factory()->create([
        'role' => User::ROLE_RESIDENT,
        'barangay_id' => $this->barangay->id,
        'resident_id' => $this->senior->id,
    ]);
});

function portalProgram(User $owner, PartnerAgency $agency, VulnerabilitySector $sector, string $title = 'Social Pension'): Program
{
    $program = Program::create([
        'agency_id' => $agency->id,
        'posted_by' => $owner->id,
        'title' => $title,
        'slots_available' => 5,
        'slots_filled' => 0,
        'status' => 'active',
    ]);
    $program->sectors()->attach($sector->id);

    return $program;
}

function portalAnnouncement(User $author, Barangay $barangay, array $overrides = []): Announcement
{
    return Announcement::create(array_merge([
        'posted_by' => $author->id,
        'barangay_id' => $barangay->id,
        'title' => 'Notice',
        'content' => 'Details',
        'posted_at' => now(),
    ], $overrides));
}

// --- Years of residency ---

it('works out whole years of residency from the start date', function () {
    $resident = Resident::factory()->create([
        'barangay_id' => $this->barangay->id,
        'residency_start_date' => now()->subYears(12)->subMonths(5)->toDateString(),
    ]);

    expect($resident->years_of_residency)->toBe(12);
});

it('has no years of residency when no start date is recorded', function () {
    $resident = Resident::factory()->create(['barangay_id' => $this->barangay->id, 'residency_start_date' => null]);

    expect($resident->years_of_residency)->toBeNull();
});

it('rejects a residency start date in the future', function () {
    $staff = User::factory()->create(['role' => User::ROLE_BHW, 'barangay_id' => $this->barangay->id]);

    $this->actingAs($staff)
        ->from('/residents/create')
        ->post('/residents', [
            'first_name' => 'Ana',
            'last_name' => 'Cruz',
            'date_of_birth' => '1990-01-01',
            'sex' => 'female',
            'civil_status' => 'single',
            'residency_start_date' => now()->addYear()->toDateString(),
        ])
        ->assertSessionHasErrors('residency_start_date');
});

it('shows a resident their years of residency on the profile page', function () {
    $this->senior->update(['residency_start_date' => now()->subYears(8)->toDateString()]);

    $this->actingAs($this->residentUser)
        ->get('/my-profile')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('my-profile')
            ->where('resident.years_of_residency', 8));
});

// --- Highlighting programs the resident may qualify for ---

it('flags which programs a resident may qualify for and which they already applied to', function () {
    $mine = portalProgram($this->agencyUser, $this->agency, $this->seniorSector, 'Senior Pension');
    $notMine = portalProgram($this->agencyUser, $this->agency, $this->pwdSector, 'PWD Aid');
    $applied = portalProgram($this->agencyUser, $this->agency, $this->seniorSector, 'Senior Meals');
    ProgramApplication::create(['program_id' => $applied->id, 'resident_id' => $this->senior->id, 'status' => 'pending', 'applied_at' => now()]);

    $this->actingAs($this->residentUser)
        ->get('/programs')
        ->assertOk()
        ->assertInertia(function ($page) use ($mine, $notMine, $applied) {
            $programs = collect($page->toArray()['props']['programs']['data'])->keyBy('id');

            expect($programs[$mine->id]['is_eligible'])->toBeTrue()
                ->and($programs[$mine->id]['my_application_status'])->toBeNull()
                ->and($programs[$notMine->id]['is_eligible'])->toBeFalse()
                ->and($programs[$applied->id]['is_eligible'])->toBeTrue()
                ->and($programs[$applied->id]['my_application_status'])->toBe('pending');
        });
});

// --- Editing and cancelling an application ---

it('lets a resident edit the message on their pending application', function () {
    $program = portalProgram($this->agencyUser, $this->agency, $this->seniorSector);
    $application = ProgramApplication::create(['program_id' => $program->id, 'resident_id' => $this->senior->id, 'status' => 'pending', 'applied_at' => now()]);

    $this->actingAs($this->residentUser)
        ->patch("/my-applications/{$application->id}", ['notes' => 'I use a wheelchair.'])
        ->assertRedirect();

    expect($application->fresh()->notes)->toBe('I use a wheelchair.');
});

it('saves a message sent with the first application', function () {
    $program = portalProgram($this->agencyUser, $this->agency, $this->seniorSector);

    $this->actingAs($this->residentUser)
        ->post("/programs/{$program->id}/apply", ['notes' => 'Please call first.'])
        ->assertRedirect();

    expect(ProgramApplication::where('program_id', $program->id)->value('notes'))->toBe('Please call first.');
});

it('lets a resident cancel a pending application and apply again', function () {
    $program = portalProgram($this->agencyUser, $this->agency, $this->seniorSector);
    $application = ProgramApplication::create(['program_id' => $program->id, 'resident_id' => $this->senior->id, 'status' => 'pending', 'applied_at' => now()]);

    $this->actingAs($this->residentUser)
        ->delete("/my-applications/{$application->id}")
        ->assertRedirect();

    expect(ProgramApplication::find($application->id))->toBeNull();

    $this->actingAs($this->residentUser)->post("/programs/{$program->id}/apply")->assertRedirect();
    expect(ProgramApplication::where('program_id', $program->id)->count())->toBe(1);
});

it('does not let a resident change or cancel an application once it has been reviewed', function () {
    $program = portalProgram($this->agencyUser, $this->agency, $this->seniorSector);
    $application = ProgramApplication::create(['program_id' => $program->id, 'resident_id' => $this->senior->id, 'status' => 'approved', 'applied_at' => now()]);

    $this->actingAs($this->residentUser)
        ->patch("/my-applications/{$application->id}", ['notes' => 'Changed'])
        ->assertSessionHas('error');
    $this->actingAs($this->residentUser)
        ->delete("/my-applications/{$application->id}")
        ->assertSessionHas('error');

    expect(ProgramApplication::find($application->id))->not->toBeNull()
        ->and($application->fresh()->notes)->toBeNull();
});

it('does not let a resident touch someone else\'s application', function () {
    $program = portalProgram($this->agencyUser, $this->agency, $this->seniorSector);
    $other = Resident::factory()->create(['barangay_id' => $this->barangay->id]);
    $application = ProgramApplication::create(['program_id' => $program->id, 'resident_id' => $other->id, 'status' => 'pending', 'applied_at' => now()]);

    $this->actingAs($this->residentUser)->patch("/my-applications/{$application->id}", ['notes' => 'x'])->assertForbidden();
    $this->actingAs($this->residentUser)->delete("/my-applications/{$application->id}")->assertForbidden();

    expect(ProgramApplication::find($application->id))->not->toBeNull();
});

it('keeps application edits and cancels to residents only', function () {
    $program = portalProgram($this->agencyUser, $this->agency, $this->seniorSector);
    $application = ProgramApplication::create(['program_id' => $program->id, 'resident_id' => $this->senior->id, 'status' => 'pending', 'applied_at' => now()]);

    $this->actingAs($this->agencyUser)->delete("/my-applications/{$application->id}")->assertForbidden();
});

// --- Pinning and read state on announcements ---

it('marks an announcement as read for that resident only', function () {
    $admin = User::factory()->create(['role' => User::ROLE_BARANGAY_ADMIN, 'barangay_id' => $this->barangay->id]);
    $announcement = portalAnnouncement($admin, $this->barangay);
    $neighbour = User::factory()->create([
        'role' => User::ROLE_RESIDENT,
        'barangay_id' => $this->barangay->id,
        'resident_id' => Resident::factory()->create(['barangay_id' => $this->barangay->id])->id,
    ]);

    $this->actingAs($this->residentUser)
        ->get('/announcements')
        ->assertInertia(fn ($page) => $page->where('announcements.data.0.is_read', false));

    $this->actingAs($this->residentUser)->post("/announcements/{$announcement->id}/read")->assertRedirect();
    $this->actingAs($this->residentUser)->post("/announcements/{$announcement->id}/read")->assertRedirect();

    $this->actingAs($this->residentUser)
        ->get('/announcements')
        ->assertInertia(fn ($page) => $page->where('announcements.data.0.is_read', true));
    $this->actingAs($neighbour)
        ->get('/announcements')
        ->assertInertia(fn ($page) => $page->where('announcements.data.0.is_read', false));

    expect($announcement->userStates()->count())->toBe(1);
});

it('pins an announcement to the top of the resident\'s own list and unpins it again', function () {
    $admin = User::factory()->create(['role' => User::ROLE_BARANGAY_ADMIN, 'barangay_id' => $this->barangay->id]);
    $older = portalAnnouncement($admin, $this->barangay, ['title' => 'Older', 'posted_at' => now()->subDays(3)]);
    $newer = portalAnnouncement($admin, $this->barangay, ['title' => 'Newer', 'posted_at' => now()]);

    $this->actingAs($this->residentUser)
        ->get('/announcements')
        ->assertInertia(fn ($page) => $page->where('announcements.data.0.id', $newer->id));

    $this->actingAs($this->residentUser)->post("/announcements/{$older->id}/pin")->assertRedirect();

    $this->actingAs($this->residentUser)
        ->get('/announcements')
        ->assertInertia(fn ($page) => $page
            ->where('announcements.data.0.id', $older->id)
            ->where('announcements.data.0.is_pinned', true)
            ->where('announcements.data.1.is_pinned', false));

    $this->actingAs($this->residentUser)->post("/announcements/{$older->id}/pin")->assertRedirect();

    $this->actingAs($this->residentUser)
        ->get('/announcements')
        ->assertInertia(fn ($page) => $page
            ->where('announcements.data.0.id', $newer->id)
            ->where('announcements.data.1.is_pinned', false));
});

it('keeps an active emergency above a pinned post', function () {
    $admin = User::factory()->create(['role' => User::ROLE_BARANGAY_ADMIN, 'barangay_id' => $this->barangay->id]);
    $pinned = portalAnnouncement($admin, $this->barangay, ['title' => 'Pinned']);
    $emergency = portalAnnouncement($admin, $this->barangay, ['title' => 'Flood', 'category' => 'emergency', 'posted_at' => now()->subDay()]);

    $this->actingAs($this->residentUser)->post("/announcements/{$pinned->id}/pin");

    $this->actingAs($this->residentUser)
        ->get('/announcements')
        ->assertInertia(fn ($page) => $page
            ->where('announcements.data.0.id', $emergency->id)
            ->where('announcements.data.1.id', $pinned->id));
});

it('does not let a resident pin or read an announcement they cannot see', function () {
    $admin = User::factory()->create(['role' => User::ROLE_BARANGAY_ADMIN, 'barangay_id' => $this->barangay->id]);
    $otherBarangay = Barangay::where('name', 'Barangay 23')->first();
    $hidden = portalAnnouncement($admin, $otherBarangay, ['title' => 'Elsewhere']);

    $this->actingAs($this->residentUser)->post("/announcements/{$hidden->id}/pin")->assertNotFound();
    $this->actingAs($this->residentUser)->post("/announcements/{$hidden->id}/read")->assertNotFound();
});

it('keeps pin and read marks to residents', function () {
    $admin = User::factory()->create(['role' => User::ROLE_BARANGAY_ADMIN, 'barangay_id' => $this->barangay->id]);
    $announcement = portalAnnouncement($admin, $this->barangay);

    $this->actingAs($admin)->post("/announcements/{$announcement->id}/pin")->assertForbidden();
    $this->actingAs($admin)->post("/announcements/{$announcement->id}/read")->assertForbidden();
});
