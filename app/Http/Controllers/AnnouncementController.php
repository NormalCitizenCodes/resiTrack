<?php

namespace App\Http\Controllers;

use App\Models\Announcement;
use App\Models\AnnouncementUserState;
use App\Models\Resident;
use App\Models\User;
use App\Models\VulnerabilitySector;
use App\Services\AuditLogger;
use App\Services\NotificationService;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class AnnouncementController extends Controller
{
    private const EXPIRY_MESSAGES = [
        'expires_at.date_format' => 'Pick the expiry date from the calendar.',
        'expires_at.after_or_equal' => 'The expiry date cannot be in the past. Pick today or a later day.',
    ];

    public function index(Request $request): Response
    {
        $user = $request->user();
        $canManage = $user->isBarangayStaff();

        $category = in_array($request->string('type')->value(), Announcement::CATEGORIES, true) ? $request->string('type')->value() : null;
        // A search longer than any title is a mistake or abuse, and a huge LIKE pattern is slow.
        $search = $request->string('search')->trim()->substr(0, 100)->trim()->value();

        $page = $this->visibleTo($user)
            ->with(['author:id,name', 'sectors:id,code,sector_name', 'barangay:id,name'])
            ->when($category, fn ($q, $type) => $q->where('category', $type))
            ->when($search !== '', fn ($q) => $q->where(fn ($inner) => $inner
                ->whereLike('title', "%{$search}%")
                ->orWhereLike('content', "%{$search}%")))
            ->prioritizedFor($user->id)
            ->paginate(10)
            ->withQueryString();

        // This person's own read and pinned marks for the posts on this page.
        $states = AnnouncementUserState::query()
            ->where('user_id', $user->id)
            ->whereIn('announcement_id', $page->pluck('id'))
            ->get()
            ->keyBy('announcement_id');

        return Inertia::render('announcements/index', [
            'announcements' => $page->through(fn (Announcement $announcement) => $announcement
                ->setAttribute('is_active', $announcement->expires_at === null || $announcement->expires_at->isFuture())
                ->setAttribute('can_edit', $canManage && ($user->isSuperAdmin() || $announcement->barangay_id === $user->barangay_id))
                ->setAttribute('is_read', $states->get($announcement->id)?->read_at !== null)
                ->setAttribute('is_pinned', $states->get($announcement->id)?->pinned_at !== null)),
            'canManage' => $canManage,
            'categories' => Announcement::CATEGORIES,
            'filters' => ['type' => $category, 'search' => $search],
            'barangayName' => $user->barangay?->name,
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('announcements/create', [
            'sectors' => VulnerabilitySector::orderBy('id')->get(['id', 'code', 'sector_name']),
            'cityWide' => $request->user()->barangay_id === null,
            'today' => self::manilaToday(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'content' => ['required', 'string', 'max:5000'],
            'category' => ['nullable', Rule::in(Announcement::CATEGORIES)],
            'sector_ids' => ['nullable', 'array'],
            'sector_ids.*' => ['integer', 'exists:vulnerability_sectors,id'],
            'expires_at' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:'.self::manilaToday()],
        ], self::EXPIRY_MESSAGES);

        $announcement = Announcement::create([
            'posted_by' => $user->id,
            'barangay_id' => $user->barangay_id,
            'title' => $validated['title'],
            'content' => $validated['content'],
            'category' => $validated['category'] ?? 'general',
            'posted_at' => Carbon::now(),
            'expires_at' => self::endOfManilaDay($validated['expires_at'] ?? null),
        ]);
        $announcement->sectors()->sync($validated['sector_ids'] ?? []);

        AuditLogger::record('create', 'announcements', $announcement->id, null, ['title' => $announcement->title]);

        $notified = NotificationService::notifyAnnouncement($announcement);

        return redirect()
            ->route('announcements.index')
            ->with('success', "Announcement posted. {$notified} resident(s) notified.");
    }

    public function edit(Request $request, Announcement $announcement): Response
    {
        $this->authorizeOwn($request, $announcement);

        return Inertia::render('announcements/edit', [
            'announcement' => [
                'id' => $announcement->id,
                'title' => $announcement->title,
                'content' => $announcement->content,
                'category' => $announcement->category,
                'expires_at' => self::manilaDate($announcement->expires_at),
                'sectors' => $announcement->sectors()->pluck('sector_name'),
            ],
            'today' => self::manilaToday(),
        ]);
    }

    /**
     * Fixes a post. Who it was sent to stays as posted, since the people already notified
     * keep it either way. Residents are notified again only when staff ask for it.
     */
    public function update(Request $request, Announcement $announcement): RedirectResponse
    {
        $this->authorizeOwn($request, $announcement);

        // The form sends back the day it was given, so a post that has already expired or
        // was ended early can still be fixed. Only a newly chosen day must not be in the past.
        $storedDay = self::manilaDate($announcement->expires_at);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'content' => ['required', 'string', 'max:5000'],
            'category' => ['required', Rule::in(Announcement::CATEGORIES)],
            'expires_at' => ['nullable', 'date_format:Y-m-d', Rule::when(
                fn () => $request->input('expires_at') !== $storedDay,
                ['after_or_equal:'.self::manilaToday()],
            )],
            'notify_again' => ['boolean'],
        ], self::EXPIRY_MESSAGES);

        $announcement->fill([
            'title' => $validated['title'],
            'content' => $validated['content'],
            'category' => $validated['category'],
        ]);

        // The form shows a day, so only a different day counts as a new expiry. An unchanged
        // one keeps its exact stored moment, so an ended emergency stays ended.
        if (($validated['expires_at'] ?? null) !== $storedDay) {
            $announcement->expires_at = self::endOfManilaDay($validated['expires_at'] ?? null);
        }

        $changed = collect(array_keys($announcement->getDirty()))
            ->map(fn ($field) => ['category' => 'type', 'expires_at' => 'expiry', 'content' => 'text'][$field] ?? $field)
            ->values();

        if ($changed->isEmpty()) {
            return redirect()->route('announcements.index')->with('success', 'Nothing was changed.');
        }

        $announcement->edited_at = now();
        $announcement->save();

        AuditLogger::record('update', 'announcements', $announcement->id, null, [
            'title' => $announcement->title,
            'changed' => $changed->implode(', '),
        ]);

        $notified = $request->boolean('notify_again') ? NotificationService::notifyAnnouncement($announcement->load('sectors')) : null;

        return redirect()
            ->route('announcements.index')
            ->with('success', $notified === null ? 'Announcement updated.' : "Announcement updated. {$notified} resident(s) notified again.");
    }

    /** Clears an emergency now, without waiting for its expiry date. */
    public function end(Request $request, Announcement $announcement): RedirectResponse
    {
        $this->authorizeOwn($request, $announcement);

        abort_unless($announcement->category === 'emergency', 422, 'Only an emergency can be ended early.');

        $announcement->update(['expires_at' => now()->subSecond()]);

        AuditLogger::record('end', 'announcements', $announcement->id, null, ['title' => $announcement->title]);

        return back()->with('success', 'The emergency has ended. It no longer shows to residents.');
    }

    public function destroy(Request $request, Announcement $announcement): RedirectResponse
    {
        $this->authorizeOwn($request, $announcement);

        AuditLogger::record('delete', 'announcements', $announcement->id, ['title' => $announcement->title]);
        $announcement->delete();

        return back()->with('success', 'Announcement deleted.');
    }

    /** The day a moment falls on in the Philippines, as the date picker and the list show it. */
    private static function manilaDate(?CarbonInterface $moment): ?string
    {
        return $moment?->copy()->setTimezone('Asia/Manila')->toDateString();
    }

    /** Today in the Philippines, the earliest expiry staff may pick. */
    private static function manilaToday(): string
    {
        return Carbon::now('Asia/Manila')->toDateString();
    }

    /**
     * The picked expiry is a day in the Philippines, and the post stays up for all of it,
     * so it is stored as the last second of that day (in UTC, like every other moment).
     */
    private static function endOfManilaDay(?string $day): ?Carbon
    {
        return $day === null ? null : Carbon::parse($day, 'Asia/Manila')->endOfDay()->utc();
    }

    /** Marks a post as read for the person viewing it. Safe to repeat: the first read time stays. */
    public function markRead(Request $request, Announcement $announcement): RedirectResponse
    {
        $state = $this->stateFor($request->user(), $announcement);

        if ($state->read_at === null) {
            $state->update(['read_at' => now()]);
        }

        return back();
    }

    /** Pins a post to the top of this person's list, or unpins it. Only their own list changes. */
    public function togglePin(Request $request, Announcement $announcement): RedirectResponse
    {
        $state = $this->stateFor($request->user(), $announcement);

        $state->update(['pinned_at' => $state->pinned_at === null ? now() : null]);

        return back();
    }

    /** The person's own row for a post they are allowed to see, created on first use. */
    private function stateFor(User $user, Announcement $announcement): AnnouncementUserState
    {
        abort_unless($this->visibleTo($user)->whereKey($announcement->id)->exists(), 404);

        return AnnouncementUserState::firstOrCreate([
            'announcement_id' => $announcement->id,
            'user_id' => $user->id,
        ]);
    }

    /**
     * The posts a user may see: staff their own barangay's (the super admin all), residents active
     * posts for their barangay (or the whole city) that are broadcasts or aimed at one of their
     * sectors, and partner agencies active broadcasts of their barangay.
     *
     * @return Builder<Announcement>
     */
    private function visibleTo(User $user): Builder
    {
        $query = Announcement::query();

        if ($user->isBarangayStaff()) {
            return $query->reaching($user->isSuperAdmin() ? null : $user->barangay_id);
        }

        $active = fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>=', Carbon::now());

        if ($user->role === 'resident') {
            $sectorIds = $this->residentSectorIds($user);

            return $query->reaching($user->barangay_id ?? 0)
                ->where(function ($q) use ($sectorIds) {
                    $q->whereDoesntHave('sectors')
                        ->orWhereHas('sectors', fn ($s) => $s->whereIn('vulnerability_sectors.id', $sectorIds));
                })
                ->where($active);
        }

        return $query->reaching($user->barangay_id)->whereDoesntHave('sectors')->where($active);
    }

    /** Staff change only their own barangay's posts (the super admin, any). */
    private function authorizeOwn(Request $request, Announcement $announcement): void
    {
        $user = $request->user();

        abort_if(! $user->isSuperAdmin() && $announcement->barangay_id !== $user->barangay_id, 403, 'This announcement belongs to another barangay.');
    }

    /**
     * @return array<int, int>
     */
    private function residentSectorIds(User $user): array
    {
        if (! $user->resident_id) {
            return [];
        }

        return Resident::query()
            ->whereKey($user->resident_id)
            ->first()
            ?->sectors->pluck('id')->all() ?? [];
    }
}
