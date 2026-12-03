<?php

namespace Database\Seeders;

use App\Models\AppNotification;
use App\Models\Beneficiary;
use App\Models\Concern;
use App\Models\DocumentRequest;
use App\Models\Program;
use App\Models\ProgramApplication;
use App\Models\Resident;
use App\Models\User;
use App\Services\NotificationService;
use Carbon\CarbonInterface;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;

/**
 * Sample data for the resident services (claim schedules, certificate
 * requests, reports), so the demo resident's dashboard and the Barangay 22
 * service desks are not empty on first login. Runs after SampleResidentSeeder,
 * which creates the demo resident.
 *
 * Hotlines are deliberately not seeded: a made-up number in an emergency list
 * is worse than none. Only the national 911 and 143 are built in.
 */
class ResidentServicesSeeder extends Seeder
{
    public function run(): void
    {
        $account = User::where('email', 'resident@resitrack.test')->first();
        $juan = $account?->resident_id ? Resident::find($account->resident_id) : null;
        $agencyUser = User::where('email', 'agency@resitrack.test')->first();
        $aics = Program::where('title', 'like', 'AICS%')->first();

        if ($juan === null || $account === null) {
            return;
        }

        if ($aics !== null) {
            $application = ProgramApplication::firstOrCreate(
                ['program_id' => $aics->id, 'resident_id' => $juan->id],
                ['status' => 'approved', 'applied_at' => now()->subDays(12)],
            );
            $application->update(['status' => 'approved']);

            if (! Beneficiary::where('program_id', $aics->id)->where('resident_id', $juan->id)->exists()) {
                Beneficiary::create([
                    'program_id' => $aics->id,
                    'resident_id' => $juan->id,
                    'application_id' => $application->id,
                    'status' => 'active',
                    'added_by' => $agencyUser?->id,
                    'date_added' => now()->subDays(10),
                ]);
                $aics->increment('slots_filled');
            }

            $aics->schedules()->create([
                'title' => 'Payout',
                'starts_at' => now()->addDays(3)->setTime(8, 0),
                'location' => 'Barangay 22 Covered Court',
                'what_to_bring' => 'Valid ID and your resiTrack ID card',
                'notes' => 'Seniors and PWDs are served first. Please come on time.',
                'created_by' => $agencyUser?->id,
            ]);
            $aics->schedules()->create([
                'title' => 'Second payout',
                'starts_at' => now()->addDays(33)->setTime(8, 0),
                'location' => 'Barangay 22 Covered Court',
                'what_to_bring' => 'Valid ID',
                'created_by' => $agencyUser?->id,
            ]);
        }

        // One certificate request in every state, so each screen and rule has something to show.
        // Open ones: at most one per certificate, as the request form allows.
        $this->document($juan, $account, 'residency', 'Scholarship application for my daughter', DocumentRequest::STATUS_PENDING, daysAgo: 0);
        // Waiting more than a week to be prepared: the daily check tells Juan and the staff.
        $this->document($juan, $account, 'clearance', 'Job application', DocumentRequest::STATUS_PENDING, daysAgo: 9);
        // Ready more than a week with a note from staff, not picked up: Juan gets a reminder.
        $this->document($juan, $account, 'indigency', 'Hospital bill', DocumentRequest::STATUS_READY, daysAgo: 11, readyDaysAgo: 9, remarks: 'No fee for indigency. Pick up after 1 PM.');
        // Finished ones.
        $this->document($juan, $account, 'residency', 'Bank account opening', DocumentRequest::STATUS_RELEASED, daysAgo: 40, readyDaysAgo: 39, releasedDaysAgo: 37);
        $this->document($juan, $account, 'indigency', 'Burial assistance', DocumentRequest::STATUS_REJECTED, daysAgo: 20, remarks: 'Please bring a recent proof of billing to the Barangay Hall.');
        // Ready more than 30 days and never picked up: the daily check closes it as Not claimed.
        $this->document($juan, $account, 'clearance', 'Business permit', DocumentRequest::STATUS_READY, daysAgo: 50, readyDaysAgo: 48);

        $neighbours = Resident::where('barangay_id', $juan->barangay_id)->whereKeyNot($juan->id)->orderBy('id')->limit(3)->get();

        foreach ($neighbours as $i => $neighbour) {
            $this->document($neighbour, null, ['clearance', 'residency', 'indigency'][$i], ['Job application', 'Bank account opening', 'Burial assistance'][$i], DocumentRequest::STATUS_PENDING, daysAgo: $i + 1);
        }

        // A neighbour without an account who has not picked theirs up: staff see the Call link.
        if ($neighbours->count() > 1) {
            $this->document($neighbours[1], null, 'indigency', 'Medical assistance', DocumentRequest::STATUS_READY, daysAgo: 12, readyDaysAgo: 10);
        }

        // Sends the reminders and closes the unclaimed one, exactly as the daily check would.
        Artisan::call('documents:follow-up');

        $this->concern($juan, $account, 'streetlight', 'The streetlight at the corner of Purok 3 has been out for a week. It is very dark at night.', 'Purok 3, corner by the chapel', 'in_progress', 'Reported to the power company. A lineman is scheduled to come this week.');

        if ($neighbours->isNotEmpty()) {
            $this->concern($neighbours[0], null, 'garbage', 'Garbage has not been collected on our street since last Monday.', 'Purok 1', 'open', null);
        }

        if ($neighbours->count() > 1) {
            $this->concern($neighbours[1], null, 'drainage', 'The canal beside the basketball court overflows whenever it rains.', 'Near the basketball court', 'open', null);
        }
    }

    private function document(Resident $resident, ?User $account, string $type, string $purpose, string $status, int $daysAgo, ?int $readyDaysAgo = null, ?int $releasedDaysAgo = null, ?string $remarks = null): void
    {
        $handled = $status !== DocumentRequest::STATUS_PENDING;

        $request = DocumentRequest::create([
            'resident_id' => $resident->id,
            'barangay_id' => $resident->barangay_id,
            'requested_by' => $account?->id,
            'type' => $type,
            'purpose' => $purpose,
            'status' => $status,
            'remarks' => $remarks,
            'handled_by' => $handled ? User::where('role', User::ROLE_BARANGAY_ADMIN)->where('barangay_id', $resident->barangay_id)->value('id') : null,
            'ready_at' => $readyDaysAgo !== null ? now()->subDays($readyDaysAgo) : ($status === DocumentRequest::STATUS_READY ? now()->subDay() : null),
            'released_at' => $releasedDaysAgo !== null ? now()->subDays($releasedDaysAgo) : null,
        ]);
        $request->forceFill(['created_at' => now()->subDays($daysAgo), 'updated_at' => now()->subDays($releasedDaysAgo ?? $readyDaysAgo ?? $daysAgo)])->save();
        $request->assignReferenceNo();

        // What the desk would have sent at the time, dated then; older ones already read.
        if ($account !== null && $request->ready_at !== null) {
            NotificationService::notify($account->id, $resident->id, 'document_request', "Your {$request->typeLabel()} is ready", $request->readyMessage(), null, route('documents.index'));
            $this->backdateLatest($account, $request->ready_at);
        }

        if ($account !== null && $status === DocumentRequest::STATUS_REJECTED) {
            NotificationService::notify($account->id, $resident->id, 'document_request', "Update on your {$request->typeLabel()} request", "Request {$request->reference_no} was not approved. Reason: {$remarks}", null, route('documents.index'));
            $this->backdateLatest($account, now()->subDays($daysAgo - 1));
        }
    }

    private function backdateLatest(User $account, CarbonInterface $when): void
    {
        $old = $when->lessThan(now()->subDays(3));

        AppNotification::where('user_id', $account->id)->latest('id')->first()
            ?->forceFill(['created_at' => $when, 'updated_at' => $when, 'is_read' => $old, 'read_at' => $old ? $when : null])
            ->save();
    }

    private function concern(Resident $resident, ?User $account, string $category, string $description, ?string $location, string $status, ?string $response): void
    {
        $concern = Concern::create([
            'resident_id' => $resident->id,
            'barangay_id' => $resident->barangay_id,
            'reported_by' => $account?->id,
            'category' => $category,
            'description' => $description,
            'location' => $location,
            'status' => $status,
            'response' => $response,
        ]);
        $concern->assignReferenceNo();
    }
}
