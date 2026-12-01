<?php

namespace App\Http\Controllers;

use App\Models\Resident;
use App\Models\ResidentSector;
use App\Models\User;
use App\Models\VulnerabilitySector;
use App\Services\AuditLogger;
use App\Services\NotificationService;
use App\Services\PregnancyStatus;
use App\Services\SectorClassificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;
use Inertia\Response;

/**
 * One list per vulnerability sector. A resident the rules tagged is "eligible" and waits here
 * until barangay staff verify the tag, after which they are that sector's beneficiary and the
 * tag counts for programs, announcements and reports. Staff may also add a resident to a list
 * by hand when they meet the sector's requirement. Barangay-scoped like every resident query;
 * the super admin can read the lists city-wide but not change them.
 */
class SectorListController extends Controller
{
    /** Sectors proven by a document staff check (the flag is what the rules read). */
    private const CERTIFIED_FLAGS = ['PWD' => 'is_pwd', 'SOLO_PARENT' => 'is_solo_parent'];

    public function __construct(
        private readonly SectorClassificationService $classifier,
        private readonly PregnancyStatus $pregnancy,
    ) {}

    public function index(Request $request, ?string $code = null): Response|RedirectResponse
    {
        $user = $request->user();
        $barangayId = $user->isSuperAdmin() ? null : $user->barangay_id;
        $sectors = VulnerabilitySector::with('criteria')->orderBy('id')->get();

        if ($code === null) {
            return redirect()->route('sector-lists.index', ['code' => strtolower((string) $sectors->first()->code)]);
        }

        $sector = $sectors->firstWhere('code', strtoupper($code));
        abort_unless($sector instanceof VulnerabilitySector, 404);

        $status = $request->string('status')->value() === 'pending' ? 'pending' : 'verified';
        $search = $request->string('search')->trim()->substr(0, 100)->value();

        $tags = ResidentSector::query()
            ->where('resident_sectors.sector_id', $sector->id)
            ->verified($status === 'verified')
            ->join('residents', 'residents.id', '=', 'resident_sectors.resident_id')
            ->where('residents.is_active', true)
            ->when($barangayId, fn ($q) => $q->where('residents.barangay_id', $barangayId))
            ->when($search !== '', fn ($q) => $q->whereIn('residents.id', Resident::query()->matching($search)->select('id')))
            ->select('resident_sectors.*')
            ->with(['resident.sectorTags', 'resident.household:id,household_number', 'resident.barangay:id,name', 'verifier:id,name'])
            ->orderBy('residents.last_name')
            ->orderBy('residents.first_name')
            ->paginate(20)
            ->withQueryString();

        return Inertia::render('sector-lists/index', [
            'sectors' => $sectors->map(fn (VulnerabilitySector $item) => [
                'code' => $item->code,
                'sector_name' => $item->sector_name,
                'short_name' => $item->shortName(),
                'verified_count' => $this->count($item, $barangayId, true),
                'pending_count' => $this->count($item, $barangayId, false),
            ])->all(),
            'sector' => [
                'code' => $sector->code,
                'sector_name' => $sector->sector_name,
                'short_name' => $sector->shortName(),
                'description' => $sector->description,
                'how_to_add' => $this->howToAdd($sector->code),
            ],
            'residents' => $tags->through(fn (ResidentSector $tag) => [
                'id' => $tag->resident->id,
                'full_name' => $tag->resident->full_name,
                'resident_id' => Resident::formatOfficialId($tag->resident->resident_id),
                'age' => $tag->resident->age,
                'sex' => $tag->resident->sex,
                'household_number' => $tag->resident->household?->getAttribute('household_number'),
                'barangay' => $tag->resident->barangay?->getAttribute('name'),
                'reasons' => $this->classifier->explain($tag->resident)[$sector->code] ?? [],
                'verified_at' => $tag->verified_at?->copy()->setTimezone('Asia/Manila')->format('M j, Y'),
                'verified_by' => $tag->verifier?->name,
            ]),
            'status' => $status,
            'filters' => ['search' => $search],
            'canManage' => ! $user->isSuperAdmin(),
        ]);
    }

    /** Staff checked the proof: an eligible resident becomes the sector's beneficiary. */
    public function verify(Request $request, string $code, Resident $resident): RedirectResponse
    {
        $sector = $this->sectorOrFail($code);
        $this->authorizeResident($request, $resident);

        $tag = ResidentSector::query()->where('resident_id', $resident->id)->where('sector_id', $sector->id)->first();

        if ($tag === null) {
            return back()->with('error', "{$resident->full_name} does not meet the {$sector->shortName()} requirement, so there is nothing to verify.");
        }

        if ($tag->isVerified()) {
            return back()->with('success', "{$resident->full_name} is already a {$sector->shortName()} Beneficiary.");
        }

        $this->markVerified($request->user(), $resident, $sector);
        AuditLogger::record('verify', 'resident_sectors', $resident->id, null, $this->auditPayload($resident, $sector));

        return back()->with('success', "{$resident->full_name} is now a {$sector->shortName()} Beneficiary.");
    }

    /**
     * Takes a resident off the beneficiary list. The tag stays as eligible while the rules still
     * match, so they move back to "awaiting verification" instead of disappearing.
     */
    public function unverify(Request $request, string $code, Resident $resident): RedirectResponse
    {
        $sector = $this->sectorOrFail($code);
        $this->authorizeResident($request, $resident);

        $reason = $request->validate(['reason' => ['nullable', 'string', 'max:300']])['reason'] ?? null;

        $updated = ResidentSector::query()
            ->where('resident_id', $resident->id)
            ->where('sector_id', $sector->id)
            ->verified()
            ->update(['verified_at' => null, 'verified_by' => null]);

        if ($updated === 0) {
            return back()->with('error', "{$resident->full_name} is not on the {$sector->shortName()} beneficiary list.");
        }

        AuditLogger::record('unverify', 'resident_sectors', $resident->id, null, [
            ...$this->auditPayload($resident, $sector),
            'reason' => $reason,
        ]);

        return back()->with('success', "{$resident->full_name} was removed from the {$sector->shortName()} beneficiary list.");
    }

    /**
     * Adds a resident to a list by hand. PWD and solo parent are certified by a document the
     * staff member has seen, so adding sets that flag; pregnancy needs the expected month; a
     * senior citizen or out-of-school youth must already meet the age and schooling rules.
     */
    public function store(Request $request, string $code): RedirectResponse
    {
        $sector = $this->sectorOrFail($code);
        $staff = $request->user();

        $validated = $request->validate([
            'resident_id' => ['required', 'integer'],
            'expected_month' => ['nullable', 'date_format:Y-m'],
        ]);

        $resident = Resident::query()
            ->whereKey($validated['resident_id'])
            ->where('barangay_id', $staff->barangay_id)
            ->where('is_active', true)
            ->first();

        if ($resident === null) {
            return back()->withErrors(['resident_id' => 'Choose an active resident of your barangay.']);
        }

        if ($resident->sectors()->whereKey($sector->id)->exists()) {
            return back()->with('success', "{$resident->full_name} is already a {$sector->shortName()} Beneficiary.");
        }

        if ($sector->code === 'PREGNANT') {
            $validator = Validator::make([], []);
            $this->pregnancy->validate($validator, true, $validated['expected_month'] ?? null, $resident->sex, $resident->date_of_birth);

            if ($validator->errors()->isNotEmpty()) {
                return back()->withErrors(['expected_month' => $validator->errors()->first()]);
            }

            $this->pregnancy->apply($resident, true, $validated['expected_month'], 'staff');
        } elseif (isset(self::CERTIFIED_FLAGS[$sector->code])) {
            $resident->{self::CERTIFIED_FLAGS[$sector->code]} = true;
        }

        // Checked before anything is saved, so a refused add leaves the record as it was.
        if (! $this->classifier->matchingSectors($resident)->contains('id', $sector->id)) {
            return back()->withErrors(['resident_id' => "{$resident->full_name} does not meet the {$sector->shortName()} requirement: ".$this->howToAdd($sector->code)]);
        }

        DB::transaction(function () use ($resident, $sector, $staff) {
            $resident->save();
            $this->classifier->classify($resident, $staff->id);
            $this->markVerified($staff, $resident, $sector);
        });

        AuditLogger::record('add', 'resident_sectors', $resident->id, null, $this->auditPayload($resident, $sector));

        return back()->with('success', "{$resident->full_name} was added as a {$sector->shortName()} Beneficiary.");
    }

    private function markVerified(User $staff, Resident $resident, VulnerabilitySector $sector): void
    {
        ResidentSector::query()
            ->where('resident_id', $resident->id)
            ->where('sector_id', $sector->id)
            ->update(['verified_at' => Carbon::now(), 'verified_by' => $staff->id]);

        NotificationService::notify(
            User::query()->where('resident_id', $resident->id)->value('id'),
            $resident->id,
            'system',
            "You are now a {$sector->shortName()} Beneficiary",
            "Your barangay verified that you are a {$sector->sector_name}. Programs and announcements for this sector now include you.",
            null,
            route('dashboard'),
        );
    }

    /** What a resident needs to be on this list, as shown above the add button. */
    private function howToAdd(string $code): string
    {
        return match ($code) {
            'SENIOR' => 'Residents aged 60 or older. Check the birth date on a valid ID.',
            'PWD' => 'Check their PWD ID or medical certificate before adding them.',
            'OSY' => 'Residents aged 15 to 24 who are not enrolled in school.',
            'SOLO_PARENT' => 'Check their Solo Parent ID before adding them.',
            'PREGNANT' => 'Women aged 10 to 55. Enter the expected month of delivery from their prenatal record.',
            default => 'Residents who meet this sector\'s rules.',
        };
    }

    private function count(VulnerabilitySector $sector, ?int $barangayId, bool $verified): int
    {
        return ResidentSector::query()
            ->where('sector_id', $sector->id)
            ->verified($verified)
            ->whereHas('resident', fn ($q) => $q
                ->where('is_active', true)
                ->when($barangayId, fn ($q) => $q->where('barangay_id', $barangayId)))
            ->count();
    }

    private function sectorOrFail(string $code): VulnerabilitySector
    {
        return VulnerabilitySector::query()->where('code', strtoupper($code))->firstOrFail();
    }

    private function authorizeResident(Request $request, Resident $resident): void
    {
        abort_unless($resident->barangay_id === $request->user()->barangay_id, 403, 'This resident belongs to another barangay.');
        abort_unless($resident->is_active, 403, 'This resident record is not active. Restore it first.');
    }

    /** @return array<string, mixed> */
    private function auditPayload(Resident $resident, VulnerabilitySector $sector): array
    {
        return ['name' => $resident->full_name, 'sector' => $sector->shortName(), 'code' => $sector->code];
    }
}
