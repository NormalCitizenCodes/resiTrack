<?php

namespace App\Http\Controllers;

use App\Models\Barangay;
use App\Models\PsgcLocation;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Which barangays resiTrack is actually deployed to (a `barangays` row, with staff and
 * records of its own), not the PSGC reference list every address picker already draws
 * from. Super admin only: onboarding a barangay is a city-wide decision, and every other
 * barangays.* write in the app is barangay-scoped, which does not apply here.
 */
class BarangayController extends Controller
{
    /** The real Cagayan de Oro city the pilot barangays already use; every new one is the same city. */
    private const CITY_MUNICIPALITY = 'Cagayan de Oro City';

    private const PROVINCE = 'Misamis Oriental';

    private const REGION = 'Region X (Northern Mindanao)';

    public function index(): Response
    {
        $barangays = Barangay::query()
            ->withCount('households')
            ->orderBy('name')
            ->get(['id', 'name', 'psgc_code', 'created_at'])
            ->map(fn (Barangay $barangay) => [
                'id' => $barangay->id,
                'name' => $barangay->name,
                'psgc_code' => $barangay->psgc_code,
                'household_count' => $barangay->households_count,
                'created_at' => $barangay->created_at,
            ]);

        return Inertia::render('barangays/index', [
            'barangays' => $barangays,
            'available' => $this->availableRealBarangays($barangays->pluck('psgc_code')->all()),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $available = collect($this->availableRealBarangays(Barangay::pluck('psgc_code')->all()))->keyBy('code');

        $validated = $request->validate([
            'psgc_code' => ['required', 'string', Rule::in($available->keys()->all())],
        ]);

        $place = $available->get($validated['psgc_code']);

        $barangay = Barangay::create([
            'name' => $place['name'],
            'city_municipality' => self::CITY_MUNICIPALITY,
            'province' => self::PROVINCE,
            'region' => self::REGION,
            'psgc_code' => $validated['psgc_code'],
        ]);

        AuditLogger::record('create', 'barangays', $barangay->id, null, ['name' => $barangay->name]);

        return back()->with('success', "{$barangay->name} added. Staff can now be assigned to it.");
    }

    /**
     * The real Cagayan de Oro barangays (already loaded by `psgc:import` for the address
     * pickers) that are not a resiTrack barangay yet, " (Pob.)"/" (Capital)" trimmed off
     * for display.
     *
     * @param  array<int, string|null>  $usedCodes
     * @return array<int, array{code: string, name: string}>
     */
    private function availableRealBarangays(array $usedCodes): array
    {
        return PsgcLocation::query()
            ->where('level', PsgcLocation::BARANGAY)
            ->where('parent_code', '104305000') // City of Cagayan De Oro
            ->whereNotIn('code', array_filter($usedCodes))
            ->orderBy('name')
            ->get(['code', 'name'])
            ->map(fn (PsgcLocation $place) => [
                'code' => $place->code,
                'name' => trim((string) preg_replace('/\s*\((?:Pob\.|Capital)\)\s*$/', '', $place->name)),
            ])
            ->values()
            ->all();
    }
}
