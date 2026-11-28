<?php

namespace App\Services;

use App\Models\ProgramSchedule;
use App\Models\Resident;
use App\Models\ResidentSector;

/**
 * Aggregates the data shown on a resident's own dashboard: how complete their
 * profile is (the mechanism behind "update your info to unlock benefits") and
 * which sectors they're classified under and why. Feed items and application
 * history are plain single-table queries left in the controller.
 */
class ResidentDashboardService
{
    public function __construct(private readonly SectorClassificationService $classifier) {}

    /**
     * Fields a resident can self-service (see MyProfileController) that also
     * feed eligibility - filling these in is what the completeness nudge is
     * pushing toward, not just cosmetic profile fill-out.
     */
    private const COMPLETENESS_FIELDS = [
        'contact_number' => 'Contact number',
        'email' => 'Email address',
        'address' => 'Address',
        'civil_status' => 'Civil status',
        'occupation' => 'Occupation',
        'employment_status' => 'Employment status',
        'education_level' => 'Highest education level',
        'education_status' => 'School enrollment status',
        'monthly_income' => 'Monthly income',
    ];

    /**
     * @return array<string, mixed>
     */
    public function forResident(Resident $resident): array
    {
        return [
            'completeness' => $this->completeness($resident),
            'sectors' => $this->sectorsWithReasons($resident),
        ];
    }

    /**
     * The one card at the foot of a resident's sidebar: their next claim or payout date if one
     * is coming, otherwise how complete their profile is, otherwise nothing.
     *
     * @return array<string, mixed>|null
     */
    public function sidebarCard(Resident $resident): ?array
    {
        $schedule = ProgramSchedule::query()
            ->whereIn('program_id', $resident->beneficiaries()->where('status', 'active')->select('program_id'))
            ->where('starts_at', '>=', ProgramSchedule::startOfToday())
            ->with('program:id,title')
            ->orderBy('starts_at')
            ->first();

        if ($schedule !== null) {
            return [
                'type' => 'schedule',
                'title' => $schedule->title,
                'program' => $schedule->program?->getAttribute('title'),
                'program_id' => $schedule->program_id,
                'starts_at' => $schedule->starts_at->format('Y-m-d\TH:i'),
                'location' => $schedule->location,
            ];
        }

        $completeness = $this->completeness($resident);

        return $completeness['percent'] < 100
            ? ['type' => 'profile', 'percent' => $completeness['percent'], 'field' => $completeness['missing'][0]['field'] ?? null]
            : null;
    }

    /**
     * @return array{percent: int, missing: array<int, array{field: string, label: string}>}
     */
    private function completeness(Resident $resident): array
    {
        $missing = [];

        foreach (self::COMPLETENESS_FIELDS as $field => $label) {
            if (blank($resident->{$field})) {
                $missing[] = ['field' => $field, 'label' => $label];
            }
        }

        $total = count(self::COMPLETENESS_FIELDS);
        $filled = $total - count($missing);

        return [
            'percent' => $total > 0 ? (int) round(($filled / $total) * 100) : 100,
            'missing' => $missing,
        ];
    }

    /**
     * Every tag the rules gave the resident, with whether staff have verified it yet, so the
     * dashboard can say "Eligible Senior Citizen" before and "Senior Citizen Beneficiary" after.
     *
     * @return array<int, array{code: string, sector_name: string, short_name: string, verified: bool, reasons: array<int, string>}>
     */
    private function sectorsWithReasons(Resident $resident): array
    {
        $reasons = $this->classifier->explain($resident);

        return $resident->sectorMemberships()->with('sector:id,code,sector_name')->orderBy('sector_id')->get()
            ->map(fn (ResidentSector $tag) => [
                'code' => $tag->sector->code,
                'sector_name' => $tag->sector->sector_name,
                'short_name' => $tag->sector->shortName(),
                'verified' => $tag->isVerified(),
                'reasons' => $reasons[$tag->sector->code] ?? [],
            ])
            ->values()
            ->all();
    }
}
