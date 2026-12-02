<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\AppNotification;
use App\Models\Barangay;
use App\Models\User;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

// The bell's dropdown (staff at a computer) reads the newest few through a shared prop that is
// only sent when asked for by name.
beforeEach(function () {
    $this->seed(ReferenceDataSeeder::class);

    $barangay = Barangay::where('name', 'Barangay 22')->firstOrFail();
    $this->staff = User::factory()->create(['role' => User::ROLE_BHW, 'barangay_id' => $barangay->id]);
    $this->other = User::factory()->create(['role' => User::ROLE_BHW, 'barangay_id' => $barangay->id]);

    $this->notice = function (User $user, string $title, int $minutesAgo): AppNotification {
        $notice = AppNotification::create(['user_id' => $user->id, 'title' => $title, 'message' => 'Details', 'type' => 'system', 'action_url' => '/residents', 'is_read' => false]);
        $notice->forceFill(['created_at' => now()->subMinutes($minutesAgo)])->save();

        return $notice;
    };
});

it('leaves the list out of ordinary page loads', function () {
    ($this->notice)($this->staff, 'One', 1);

    $this->actingAs($this->staff)->get('/notifications')->assertOk()->assertInertia(fn ($page) => $page
        ->where('unreadNotifications', 1)
        ->missing('recentNotifications'));
});

it('gives the bell the newest few of the person signed in, and nobody else\'s', function () {
    foreach (range(1, HandleInertiaRequests::RECENT_NOTIFICATIONS + 2) as $age) {
        ($this->notice)($this->staff, "Mine {$age}", $age);
    }

    ($this->notice)($this->other, 'Theirs', 0);

    $this->actingAs($this->staff)->get('/notifications')->assertInertia(fn ($page) => $page
        ->reloadOnly(['recentNotifications', 'unreadNotifications'], fn ($reload) => $reload
            ->where('unreadNotifications', HandleInertiaRequests::RECENT_NOTIFICATIONS + 2)
            ->has('recentNotifications', HandleInertiaRequests::RECENT_NOTIFICATIONS)
            ->where('recentNotifications.0.title', 'Mine 1')
            ->where('recentNotifications.5.title', 'Mine 6')
            ->where('recentNotifications.0.action_url', '/residents')
            ->where('recentNotifications.0.is_read', false)
            // Only what the dropdown prints.
            ->missing('recentNotifications.0.user_id')));
});

it('shows the change at once when one is marked read from the dropdown', function () {
    $notice = ($this->notice)($this->staff, 'Open me', 1);

    $this->actingAs($this->staff)->from('/notifications')->post("/notifications/{$notice->id}/read")->assertRedirect('/notifications');

    $this->get('/notifications')->assertInertia(fn ($page) => $page
        ->reloadOnly(['recentNotifications', 'unreadNotifications'], fn ($reload) => $reload
            ->where('unreadNotifications', 0)
            ->where('recentNotifications.0.is_read', true)));
});
