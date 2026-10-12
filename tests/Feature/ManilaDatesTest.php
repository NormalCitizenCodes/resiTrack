<?php

use App\Models\AppNotification;
use App\Models\Barangay;
use App\Models\Beneficiary;
use App\Models\PartnerAgency;
use App\Models\Program;
use App\Models\ProgramApplication;
use App\Models\ProgramClaim;
use App\Models\ProgramSchedule;
use App\Models\Resident;
use App\Models\User;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

// Times are stored in UTC, but residents and staff live on Manila days (UTC+8).
beforeEach(function () {
    $this->seed(ReferenceDataSeeder::class);
    $barangay = Barangay::where('name', 'Barangay 22')->first();

    $this->resident = Resident::factory()->create(['barangay_id' => $barangay->id, 'is_active' => true]);
    $this->resident->assignOfficialId();
    $this->account = User::factory()->create(['role' => User::ROLE_RESIDENT, 'barangay_id' => $barangay->id, 'resident_id' => $this->resident->id]);

    $agency = PartnerAgency::create(['agency_name' => 'DSWD', 'agency_type' => 'national', 'is_active' => true]);
    $this->officer = User::factory()->create(['role' => User::ROLE_PARTNER_AGENCY, 'agency_id' => $agency->id, 'barangay_id' => null]);
    $this->program = Program::create(['agency_id' => $agency->id, 'posted_by' => $this->officer->id, 'title' => 'Rice aid', 'description' => 'x', 'slots_available' => 50, 'slots_filled' => 0, 'status' => 'active']);

    $application = ProgramApplication::create(['program_id' => $this->program->id, 'resident_id' => $this->resident->id, 'status' => 'approved', 'applied_at' => now()]);
    Beneficiary::create(['program_id' => $this->program->id, 'resident_id' => $this->resident->id, 'application_id' => $application->id, 'status' => 'active', 'date_added' => now()]);
});

it('dates the ID card by the Manila day the resident was profiled', function () {
    // 06:00 on Oct 13 in Manila.
    $this->resident->forceFill(['profiled_at' => Carbon::parse('2026-10-12 22:00:00', 'UTC')])->save();

    $this->actingAs($this->account)->get('/my-id')
        ->assertInertia(fn ($page) => $page->where('card.registered_on', '2026-10-13'));
});

it('sends a resident their claim dates as plain Manila days', function () {
    // 07:30 on Oct 13 in Manila.
    ProgramClaim::create([
        'program_id' => $this->program->id,
        'resident_id' => $this->resident->id,
        'claim_date' => '2026-10-12',
        'claimed_at' => Carbon::parse('2026-10-12 23:30:00', 'UTC'),
        'recorded_by' => $this->officer->id,
    ]);

    // The page formats a YYYY-MM-DD date itself; anything else prints "Invalid Date".
    $this->actingAs($this->account)->get("/programs/{$this->program->id}")
        ->assertInertia(fn ($page) => $page->where('myClaims.0.claimed_on', '2026-10-13'));
});

it('keeps today\'s claim dates and drops yesterday\'s in the early Manila morning', function () {
    ProgramSchedule::create(['program_id' => $this->program->id, 'title' => 'Yesterday', 'starts_at' => '2026-10-12 09:00:00', 'location' => 'Hall']);
    ProgramSchedule::create(['program_id' => $this->program->id, 'title' => 'Today', 'starts_at' => '2026-10-13 09:00:00', 'location' => 'Hall']);

    // 01:00 on Oct 13 in Manila, still Oct 12 in UTC.
    $this->travelTo(Carbon::parse('2026-10-12 17:00:00', 'UTC'));

    $this->actingAs($this->account)->get("/programs/{$this->program->id}")
        ->assertInertia(fn ($page) => $page->has('schedules', 1)->where('schedules.0.title', 'Today'));

    $this->actingAs($this->account)->get('/dashboard')
        ->assertInertia(fn ($page) => $page->where('sidebarCard.title', 'Today'));

    // The agency checking an ID at the counter finds today's claim day too.
    $url = '/verify/'.$this->resident->resident_id.'?s='.Resident::idSignature((string) $this->resident->resident_id);
    $this->actingAs($this->officer)->get($url)
        ->assertInertia(fn ($page) => $page->where('result.agency_programs.0.schedule_title', 'Today'));
});

it('does not announce a cancelled claim day that already happened in Manila', function () {
    // 15:00 on Oct 13 in Manila: the 9:00 claim day is over, the 18:00 one is still ahead.
    $this->travelTo(Carbon::parse('2026-10-13 07:00:00', 'UTC'));
    $past = ProgramSchedule::create(['program_id' => $this->program->id, 'title' => 'Morning', 'starts_at' => '2026-10-13 09:00:00', 'location' => 'Hall']);
    $ahead = ProgramSchedule::create(['program_id' => $this->program->id, 'title' => 'Evening', 'starts_at' => '2026-10-13 18:00:00', 'location' => 'Hall']);

    $this->actingAs($this->officer)->delete("/program-schedules/{$past->id}")->assertRedirect();
    expect(AppNotification::where('title', 'like', 'Cancelled:%')->count())->toBe(0);

    $this->actingAs($this->officer)->delete("/program-schedules/{$ahead->id}")->assertRedirect();
    expect(AppNotification::where('title', 'like', 'Cancelled:%')->count())->toBe(1);
});

it('refuses a claim day on yesterday\'s Manila date in the early morning', function () {
    // 02:00 on Oct 14 in Manila, still Oct 13 in UTC.
    $this->travelTo(Carbon::parse('2026-10-13 18:00:00', 'UTC'));

    $this->actingAs($this->officer)->post("/programs/{$this->program->id}/schedules", [
        'title' => 'Payout', 'starts_at' => '2026-10-13 10:00', 'location' => 'Hall',
    ])->assertSessionHasErrors('starts_at');

    $this->actingAs($this->officer)->post("/programs/{$this->program->id}/schedules", [
        'title' => 'Payout', 'starts_at' => '2026-10-14 10:00', 'location' => 'Hall',
    ])->assertSessionHasNoErrors();
});
