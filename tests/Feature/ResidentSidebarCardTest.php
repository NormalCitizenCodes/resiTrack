<?php

use App\Models\Barangay;
use App\Models\Beneficiary;
use App\Models\PartnerAgency;
use App\Models\Program;
use App\Models\ProgramApplication;
use App\Models\ProgramSchedule;
use App\Models\Resident;
use App\Models\User;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(ReferenceDataSeeder::class);
    $b22 = Barangay::where('name', 'Barangay 22')->first();

    $this->resident = Resident::factory()->create(['barangay_id' => $b22->id, 'email' => null]);
    $this->account = User::factory()->create(['role' => User::ROLE_RESIDENT, 'barangay_id' => $b22->id, 'resident_id' => $this->resident->id]);

    $agency = PartnerAgency::create(['agency_name' => 'DSWD', 'agency_type' => 'national', 'is_active' => true]);
    $officer = User::factory()->create(['role' => User::ROLE_PARTNER_AGENCY, 'agency_id' => $agency->id, 'barangay_id' => null]);
    $this->program = Program::create(['agency_id' => $agency->id, 'posted_by' => $officer->id, 'title' => 'Rice aid', 'description' => 'x', 'slots_available' => 50, 'slots_filled' => 0, 'status' => 'active']);
});

function makeBeneficiary($test): void
{
    $application = ProgramApplication::create(['program_id' => $test->program->id, 'resident_id' => $test->resident->id, 'status' => 'approved', 'applied_at' => now()]);
    Beneficiary::create(['program_id' => $test->program->id, 'resident_id' => $test->resident->id, 'application_id' => $application->id, 'status' => 'active', 'date_added' => now()]);
}

it('shows a resident their next claim date first', function () {
    makeBeneficiary($this);
    ProgramSchedule::create(['program_id' => $this->program->id, 'title' => 'Second payout', 'starts_at' => now()->addDays(9), 'location' => 'Covered court']);
    ProgramSchedule::create(['program_id' => $this->program->id, 'title' => 'Payout', 'starts_at' => now()->addDays(3), 'location' => 'Covered court']);

    $this->actingAs($this->account)->get('/dashboard')->assertInertia(fn (Assert $page) => $page
        ->where('sidebarCard.type', 'schedule')
        ->where('sidebarCard.title', 'Payout')
        ->where('sidebarCard.program', 'Rice aid'));
});

it('does not offer yesterday\'s payout in the early Manila morning', function () {
    makeBeneficiary($this);
    // Schedule times are stored as Manila wall-clock times.
    ProgramSchedule::create(['program_id' => $this->program->id, 'title' => 'Yesterday', 'starts_at' => '2026-10-12 09:00:00', 'location' => 'Covered court']);
    ProgramSchedule::create(['program_id' => $this->program->id, 'title' => 'Next week', 'starts_at' => '2026-10-20 09:00:00', 'location' => 'Covered court']);

    // 01:00 on Oct 13 in Manila, still Oct 12 in UTC.
    $this->travelTo(Carbon::parse('2026-10-12 17:00:00', 'UTC'));

    $this->actingAs($this->account)->get('/dashboard')->assertInertia(fn (Assert $page) => $page
        ->where('sidebarCard.title', 'Next week')
        ->where('sidebarCard.starts_at', '2026-10-20T09:00'));
});

it('shows how complete the profile is when nothing is coming up', function () {
    // A date for a program they are not a beneficiary of does not count.
    ProgramSchedule::create(['program_id' => $this->program->id, 'title' => 'Payout', 'starts_at' => now()->addDays(3), 'location' => 'Covered court']);

    $this->actingAs($this->account)->get('/dashboard')->assertInertia(fn (Assert $page) => $page
        ->where('sidebarCard.type', 'profile')
        ->where('sidebarCard.field', 'email'));
});

it('shows nothing to staff', function () {
    $bhw = User::factory()->create(['role' => User::ROLE_BHW, 'barangay_id' => $this->resident->barangay_id]);

    $this->actingAs($bhw)->get('/dashboard')->assertInertia(fn (Assert $page) => $page->where('sidebarCard', null));
});
