<?php

use App\Models\Announcement;
use App\Models\AppNotification;
use App\Models\AuditLog;
use App\Models\Barangay;
use App\Models\Resident;
use App\Models\User;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(ReferenceDataSeeder::class);
    $this->b22 = Barangay::where('name', 'Barangay 22')->first();

    $this->staff = User::factory()->create(['role' => User::ROLE_BARANGAY_ADMIN, 'barangay_id' => $this->b22->id]);
    $this->resident = Resident::factory()->create(['barangay_id' => $this->b22->id, 'is_active' => true]);
    $this->account = User::factory()->create(['role' => User::ROLE_RESIDENT, 'barangay_id' => $this->b22->id, 'resident_id' => $this->resident->id]);

    $this->post = fn (array $attributes) => Announcement::create([
        'posted_by' => $this->staff->id,
        'barangay_id' => $this->b22->id,
        'content' => 'Details',
        'posted_at' => now(),
        ...$attributes,
    ]);
});

it('saves the type staff choose, and makes an emergency notification', function () {
    $this->actingAs($this->staff)->post('/announcements', [
        'title' => 'Typhoon warning',
        'content' => 'Go to the evacuation center.',
        'category' => 'emergency',
    ])->assertRedirect();

    expect(Announcement::first()->category)->toBe('emergency')
        ->and(AppNotification::where('user_id', $this->account->id)->value('type'))->toBe('emergency')
        ->and(AppNotification::where('user_id', $this->account->id)->value('action_url'))->toBe('/announcements');
});

it('treats a post with no type as general and refuses an unknown type', function () {
    $this->actingAs($this->staff)->post('/announcements', ['title' => 'Notice', 'content' => 'x'])->assertRedirect();
    expect(Announcement::first()->category)->toBe('general');

    $this->actingAs($this->staff)->post('/announcements', ['title' => 'Bad', 'content' => 'x', 'category' => 'party'])
        ->assertSessionHasErrors('category');
});

it('keeps an active emergency on top, but not one that has expired', function () {
    ($this->post)(['title' => 'Old storm', 'category' => 'emergency', 'posted_at' => now()->subDays(9), 'expires_at' => now()->subDays(2)]);
    ($this->post)(['title' => 'Typhoon now', 'category' => 'emergency', 'posted_at' => now()->subDays(3)]);
    ($this->post)(['title' => 'Assembly', 'category' => 'event', 'posted_at' => now()->subDay()]);

    $this->actingAs($this->staff)->get('/announcements')->assertInertia(fn (Assert $page) => $page
        ->where('announcements.data.0.title', 'Typhoon now')
        ->where('announcements.data.1.title', 'Assembly')
        ->where('announcements.data.2.title', 'Old storm'));
});

it('filters by type and searches the title and text', function () {
    ($this->post)(['title' => 'Dengue drive', 'category' => 'health']);
    ($this->post)(['title' => 'Assembly', 'category' => 'event', 'content' => 'Bring your dengue questions']);

    $this->actingAs($this->account)->get('/announcements?type=health')->assertInertia(fn (Assert $page) => $page
        ->has('announcements.data', 1)
        ->where('announcements.data.0.title', 'Dengue drive')
        ->where('filters.type', 'health'));

    $this->actingAs($this->account)->get('/announcements?search=DENGUE')->assertInertia(fn (Assert $page) => $page
        ->has('announcements.data', 2));
});

it('lets staff fix a post, marks it edited and logs what changed, without notifying again', function () {
    $post = ($this->post)(['title' => 'Assembly on Saturday', 'category' => 'event']);

    $this->actingAs($this->staff)->put("/announcements/{$post->id}", [
        'title' => 'Assembly on Sunday',
        'content' => 'Details',
        'category' => 'event',
    ])->assertRedirect('/announcements');

    $post->refresh();
    expect($post->title)->toBe('Assembly on Sunday')
        ->and($post->edited_at)->not->toBeNull()
        ->and(AppNotification::count())->toBe(0)
        ->and(AuditLog::where('table_affected', 'announcements')->where('action', 'update')->value('new_value'))->toContain('"changed":"title"');
});

it('notifies residents again only when staff ask', function () {
    $post = ($this->post)(['title' => 'Evacuation center', 'category' => 'emergency']);

    $this->actingAs($this->staff)->put("/announcements/{$post->id}", [
        'title' => 'Evacuation center moved to the school',
        'content' => 'Details',
        'category' => 'emergency',
        'notify_again' => true,
    ])->assertRedirect();

    expect(AppNotification::where('user_id', $this->account->id)->count())->toBe(1);
});

it('ends an emergency early so it leaves the dashboard', function () {
    $post = ($this->post)(['title' => 'Typhoon now', 'category' => 'emergency']);

    $this->actingAs($this->staff)->post("/announcements/{$post->id}/end")->assertRedirect();

    expect($post->fresh()->expires_at->isFuture())->toBeFalse();
    $this->actingAs($this->account)->get('/dashboard')->assertInertia(fn (Assert $page) => $page->has('emergencies', 0));

    // Only an emergency can be ended early.
    $event = ($this->post)(['title' => 'Assembly', 'category' => 'event']);
    $this->actingAs($this->staff)->post("/announcements/{$event->id}/end")->assertStatus(422);
});

it('keeps other barangays and residents from editing a post', function () {
    $post = ($this->post)(['title' => 'Ours', 'category' => 'general']);
    $other = User::factory()->create(['role' => User::ROLE_BARANGAY_ADMIN, 'barangay_id' => Barangay::where('name', 'Barangay 23')->first()->id]);
    $body = ['title' => 'Changed', 'content' => 'x', 'category' => 'general'];

    $this->actingAs($other)->put("/announcements/{$post->id}", $body)->assertForbidden();
    $this->actingAs($this->account)->put("/announcements/{$post->id}", $body)->assertForbidden();
    expect($post->fresh()->title)->toBe('Ours');
});

it('shows a resident an active emergency at the top of their dashboard', function () {
    ($this->post)(['title' => 'Typhoon now', 'category' => 'emergency']);
    ($this->post)(['title' => 'Over', 'category' => 'emergency', 'expires_at' => now()->subDay()]);
    ($this->post)(['title' => 'Assembly', 'category' => 'event']);

    $this->actingAs($this->account)->get('/dashboard')->assertInertia(fn (Assert $page) => $page
        ->has('emergencies', 1)
        ->where('emergencies.0.title', 'Typhoon now'));
});

it('lets staff fix an expired post without touching its date, and keeps that date', function () {
    $post = ($this->post)(['title' => 'Clean-up drive', 'category' => 'event', 'expires_at' => now()->subDays(3)]);
    $stored = $post->fresh()->expires_at;

    $this->actingAs($this->staff)->put("/announcements/{$post->id}", [
        'title' => 'Clean-up drive, thank you all',
        'content' => 'Details',
        'category' => 'event',
        'expires_at' => $stored->copy()->setTimezone('Asia/Manila')->toDateString(),
    ])->assertSessionHasNoErrors()->assertRedirect('/announcements');

    $post->refresh();
    expect($post->title)->toBe('Clean-up drive, thank you all')
        ->and($post->expires_at->equalTo($stored))->toBeTrue();
});

it('keeps an ended emergency ended when staff fix its text later', function () {
    $post = ($this->post)(['title' => 'Typhoon now', 'category' => 'emergency']);
    $this->actingAs($this->staff)->post("/announcements/{$post->id}/end");
    $ended = $post->fresh()->expires_at;

    $this->travel(1)->days();

    $this->actingAs($this->staff)->put("/announcements/{$post->id}", [
        'title' => 'Typhoon now',
        'content' => 'Details, with the right evacuation center',
        'category' => 'emergency',
        'expires_at' => $ended->copy()->setTimezone('Asia/Manila')->toDateString(),
    ])->assertSessionHasNoErrors()->assertRedirect('/announcements');

    expect($post->fresh()->content)->toBe('Details, with the right evacuation center')
        ->and($post->fresh()->expires_at->equalTo($ended))->toBeTrue();
    $this->actingAs($this->account)->get('/dashboard')->assertInertia(fn (Assert $page) => $page->has('emergencies', 0));
    $this->actingAs($this->account)->get('/announcements')->assertInertia(fn (Assert $page) => $page->has('announcements.data', 0));
});

it('keeps a post up all through the Philippine day staff pick as its expiry', function () {
    // 02:00 UTC is 10:00 in Manila, the same calendar day.
    $this->travelTo(Carbon::parse('2026-10-14 02:00:00', 'UTC'));
    $post = ($this->post)(['title' => 'Free check-up today', 'category' => 'health']);

    $this->actingAs($this->staff)->put("/announcements/{$post->id}", [
        'title' => 'Free check-up today',
        'content' => 'Details',
        'category' => 'health',
        'expires_at' => '2026-10-14',
    ])->assertSessionHasNoErrors()->assertRedirect('/announcements');

    expect($post->fresh()->expires_at->toDateTimeString())->toBe('2026-10-14 15:59:59');
    $this->actingAs($this->account)->get('/announcements')->assertInertia(fn (Assert $page) => $page
        ->has('announcements.data', 1)
        ->where('announcements.data.0.is_active', true));
    $this->actingAs($this->staff)->get("/announcements/{$post->id}/edit")->assertInertia(fn (Assert $page) => $page
        ->where('announcement.expires_at', '2026-10-14')
        ->where('today', '2026-10-14'));

    // 16:30 UTC is 00:30 the next day in Manila.
    $this->travelTo(Carbon::parse('2026-10-14 16:30:00', 'UTC'));
    $this->actingAs($this->account)->get('/announcements')->assertInertia(fn (Assert $page) => $page->has('announcements.data', 0));
    $this->actingAs($this->staff)->get('/announcements')->assertInertia(fn (Assert $page) => $page->where('announcements.data.0.is_active', false));
});

it('shows an older post saved at midnight UTC on the same day in the edit form', function () {
    $post = ($this->post)(['title' => 'Old style', 'category' => 'general', 'expires_at' => '2026-10-20 00:00:00']);

    $this->actingAs($this->staff)->get("/announcements/{$post->id}/edit")->assertInertia(fn (Assert $page) => $page
        ->where('announcement.expires_at', '2026-10-20'));
});

it('refuses a newly picked expiry day that has already passed in the Philippines', function () {
    // 20:00 UTC on the 13th is already 04:00 on the 14th in Manila.
    $this->travelTo(Carbon::parse('2026-10-13 20:00:00', 'UTC'));
    $post = ($this->post)(['title' => 'Assembly', 'category' => 'event']);
    $body = ['title' => 'Assembly', 'content' => 'Details', 'category' => 'event'];

    $this->actingAs($this->staff)->put("/announcements/{$post->id}", [...$body, 'expires_at' => '2026-10-13'])
        ->assertSessionHasErrors('expires_at');
    $this->actingAs($this->staff)->post('/announcements', [...$body, 'expires_at' => '2026-10-13'])
        ->assertSessionHasErrors('expires_at');

    expect($post->fresh()->expires_at)->toBeNull()
        ->and(Announcement::count())->toBe(1);
});

it('lets staff post with today as the expiry day, and residents still see it', function () {
    $this->travelTo(Carbon::parse('2026-10-13 20:00:00', 'UTC'));

    $this->actingAs($this->staff)->post('/announcements', [
        'title' => 'Water interruption today',
        'content' => 'Details',
        'category' => 'general',
        'expires_at' => '2026-10-14',
    ])->assertSessionHasNoErrors()->assertRedirect();

    expect(Announcement::first()->expires_at->toDateTimeString())->toBe('2026-10-14 15:59:59');
    $this->actingAs($this->account)->get('/announcements')->assertInertia(fn (Assert $page) => $page->has('announcements.data', 1));
});

it('cuts a very long search down before looking it up', function () {
    ($this->post)(['title' => 'Dengue drive', 'category' => 'health']);

    $this->actingAs($this->account)->get('/announcements?search='.str_repeat('a', 5000))->assertInertia(fn (Assert $page) => $page
        ->where('filters.search', str_repeat('a', 100))
        ->has('announcements.data', 0));
});
