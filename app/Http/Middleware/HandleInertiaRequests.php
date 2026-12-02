<?php

namespace App\Http\Middleware;

use App\Models\AppNotification;
use App\Models\Concern;
use App\Models\DocumentRequest;
use App\Models\Program;
use App\Models\ProgramApplication;
use App\Models\Resident;
use App\Models\User;
use App\Services\DashboardStatsService;
use App\Services\ResidentDashboardService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /** How many notifications the bell's dropdown shows before "See all". */
    public const RECENT_NOTIFICATIONS = 6;

    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $user,
                'barangay' => $user?->barangay,
                'agency' => $user?->agency,
            ],
            'flash' => [
                'success' => $request->session()->get('success'),
                'error' => $request->session()->get('error'),
                'residentRegistration' => $request->session()->get('residentRegistration'),
            ],
            'unreadNotifications' => $user
                ? AppNotification::where('user_id', $user->id)->where('is_read', false)->count()
                : 0,
            // The newest few, for the bell's dropdown. Only sent when the bell asks for it by name,
            // so no page pays for this query.
            'recentNotifications' => Inertia::optional(fn () => $user
                ? AppNotification::query()
                    ->where('user_id', $user->id)
                    ->latest()
                    // Several are often made in the same second; without this their order can shuffle.
                    ->latest('id')
                    ->limit(self::RECENT_NOTIFICATIONS)
                    ->get(['id', 'title', 'message', 'type', 'action_url', 'is_read', 'created_at'])
                : []),
            'navCounts' => fn () => $this->navCounts($user),
            // A resident's next claim date, or their profile progress, for the foot of the sidebar.
            'sidebarCard' => fn () => $user?->role === User::ROLE_RESIDENT && $user->resident_id
                ? (($resident = Resident::find($user->resident_id)) ? app(ResidentDashboardService::class)->sidebarCard($resident) : null)
                : null,
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            'language' => in_array($request->cookie('app_lang') ?? $request->cookie('resident_lang'), ['en', 'fil', 'ceb'], true)
                ? ($request->cookie('app_lang') ?? $request->cookie('resident_lang'))
                : 'en',
        ];
    }

    /**
     * Badge counts for the sidebar, scoped to the user's barangay (staff) or
     * agency (partner agency). Evaluated lazily, so requests that never render
     * the sidebar skip the queries.
     *
     * @return array{duplicates?: int, registrations?: int, sectorTags?: int, pendingApplications?: int, documentRequests?: int, concerns?: int}
     */
    private function navCounts(?User $user): array
    {
        if ($user === null) {
            return [];
        }

        if ($user->isBarangayStaff()) {
            $barangayId = $user->isSuperAdmin() ? null : $user->barangay_id;

            $counts = ['duplicates' => app(DashboardStatsService::class)->pendingDuplicates($barangayId)];

            if ($user->hasRole(User::ROLE_BHW, User::ROLE_BARANGAY_ADMIN)) {
                $counts['registrations'] = User::query()->awaitingProfiling($barangayId)->count();

                // Sector tags the rules added that staff have not verified yet.
                $counts['sectorTags'] = Resident::query()
                    ->where('barangay_id', $barangayId)
                    ->where('is_active', true)
                    ->join('resident_sectors', 'resident_sectors.resident_id', '=', 'residents.id')
                    ->whereNull('resident_sectors.verified_at')
                    ->count();
            }

            // The service desks are barangay work; the super admin has none.
            if (! $user->isSuperAdmin()) {
                $counts['documentRequests'] = DocumentRequest::query()
                    ->where('barangay_id', $barangayId)
                    ->where('status', DocumentRequest::STATUS_PENDING)
                    ->count();
                $counts['concerns'] = Concern::query()
                    ->where('barangay_id', $barangayId)
                    ->where('status', 'open')
                    ->count();
            }

            return $counts;
        }

        if ($user->role === User::ROLE_PARTNER_AGENCY) {
            return [
                'pendingApplications' => ProgramApplication::query()
                    ->whereHas('program', fn ($q) => $q
                        ->where('agency_id', $user->agency_id)
                        ->when($user->barangay_id !== null, fn ($q) => $q
                            ->where(fn ($inner) => $inner->whereNull('barangay_id')->orWhere('barangay_id', $user->barangay_id))))
                    ->where('status', 'pending')
                    ->tap(fn ($q) => Program::limitToBarangayOf($q, $user))
                    ->count(),
            ];
        }

        return [];
    }
}
