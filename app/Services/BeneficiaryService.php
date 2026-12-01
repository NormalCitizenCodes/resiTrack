<?php

namespace App\Services;

use App\Models\Beneficiary;
use App\Models\Program;
use App\Models\ProgramApplication;
use App\Models\ProgramClaim;
use App\Models\Resident;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The only place that decides an application or changes who is a beneficiary. Every change locks
 * the program row first and reads everything again inside the transaction, so two people acting
 * at once can never overfill a program, decide an application twice, or leave its slot count,
 * application and beneficiary telling different stories.
 */
class BeneficiaryService
{
    /**
     * @return string|null why it could not be approved, or null when it was
     */
    public function approve(ProgramApplication $application, User $reviewer): ?string
    {
        return $this->decide($application, function (ProgramApplication $application, Program $program) use ($reviewer): ?string {
            if (! $application->resident?->is_active) {
                return 'This resident\'s record is not active, so the application cannot be approved.';
            }

            if ($program->isFull()) {
                return 'All slots for this program are already filled.';
            }

            $application->update(['status' => ProgramApplication::STATUS_APPROVED]);

            $beneficiary = Beneficiary::query()->firstOrNew(['program_id' => $program->id, 'resident_id' => $application->resident_id]);
            $isNew = ! $beneficiary->exists || $beneficiary->status !== 'active';

            $beneficiary->fill([
                'application_id' => $application->id,
                'status' => 'active',
                'added_by' => $reviewer->id,
                'date_added' => Carbon::now(),
                'remarks' => null,
            ])->save();

            if ($isNew) {
                $program->increment('slots_filled');
            }

            return null;
        });
    }

    /**
     * @return string|null why it could not be rejected, or null when it was
     */
    public function reject(ProgramApplication $application): ?string
    {
        return $this->decide($application, function (ProgramApplication $application): ?string {
            $application->update(['status' => ProgramApplication::STATUS_REJECTED]);

            return null;
        });
    }

    /**
     * Takes someone off a program, with a reason: the slot is free again and the person may apply
     * again later. False when they were already off it.
     */
    public function end(Beneficiary $beneficiary, string $reason, User $actor): bool
    {
        $ended = DB::transaction(function () use ($beneficiary, $reason): bool {
            $program = Program::query()->whereKey($beneficiary->program_id)->lockForUpdate()->firstOrFail();

            $changed = Beneficiary::query()->whereKey($beneficiary->id)->where('status', 'active')
                ->update(['status' => 'inactive', 'remarks' => $reason, 'updated_at' => now()]);

            if ($changed === 0) {
                return false;
            }

            ProgramApplication::query()
                ->where('program_id', $beneficiary->program_id)
                ->where('resident_id', $beneficiary->resident_id)
                ->update(['status' => ProgramApplication::STATUS_REMOVED, 'updated_at' => now()]);

            Program::query()->whereKey($program->id)->where('slots_filled', '>', 0)->decrement('slots_filled');

            return true;
        });

        if ($ended) {
            AuditLogger::record('remove', 'beneficiaries', $beneficiary->id, null, [
                'name' => $beneficiary->resident?->full_name,
                'program' => $beneficiary->program?->title,
                'program_id' => $beneficiary->program_id,
                'reason' => $reason,
            ], $actor->id);
        }

        return $ended;
    }

    public function endAllFor(Resident $resident, string $reason, User $actor): void
    {
        $resident->beneficiaries()->where('status', 'active')->get()
            ->each(fn (Beneficiary $beneficiary) => $this->end($beneficiary, $reason, $actor));
    }

    /**
     * When two records turn out to be one person, what the redundant record was given belongs to
     * the kept one: programs open to the kept record's barangay that it has no part in yet.
     */
    public function moveAll(Resident $from, Resident $to): void
    {
        $taken = $to->programApplications()->pluck('program_id')->merge($to->beneficiaries()->pluck('program_id'));

        $programIds = Program::query()
            ->whereIn('id', $from->programApplications()->select('program_id'))
            ->whereNotIn('id', $taken)
            ->where(fn ($query) => $query->whereNull('barangay_id')->orWhere('barangay_id', $to->barangay_id))
            ->pluck('id');

        foreach ([ProgramApplication::class, Beneficiary::class, ProgramClaim::class] as $model) {
            $model::query()->where('resident_id', $from->id)->whereIn('program_id', $programIds)->update(['resident_id' => $to->id]);
        }
    }

    /**
     * @param  callable(ProgramApplication, Program): (string|null)  $act
     */
    private function decide(ProgramApplication $application, callable $act): ?string
    {
        return DB::transaction(function () use ($application, $act): ?string {
            $program = Program::query()->whereKey($application->program_id)->lockForUpdate()->first();
            $fresh = ProgramApplication::query()->with('resident')->whereKey($application->id)->lockForUpdate()->first();

            if ($program === null || $fresh === null) {
                return 'This application was cancelled by the resident.';
            }

            if ($fresh->status !== ProgramApplication::STATUS_PENDING) {
                return 'This application was already reviewed.';
            }

            return $act($fresh, $program);
        });
    }
}
