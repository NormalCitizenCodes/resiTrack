<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Fortify\Features;
use Tests\TestCase;

class VerificationNotificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->skipUnlessFortifyHas(Features::emailVerification());
    }

    /**
     * resiTrack sends no email (User::sendEmailVerificationNotification is a no-op): the
     * free host blocks outbound SMTP. Fortify's resend route still exists, but no page
     * links to it any more, and hitting it directly sends nothing.
     */
    public function test_the_resend_route_sends_no_email(): void
    {
        Notification::fake();

        // Only a self-registered resident (registration_id set) is actually
        // gated by verification - see App\Models\User::hasVerifiedEmail().
        $user = User::factory()->unverified()->create([
            'role' => User::ROLE_RESIDENT,
            'registration_id' => 'REG-000001',
        ]);

        $this->actingAs($user)->post(route('verification.send'));

        Notification::assertNothingSent();
        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    public function test_does_not_send_verification_notification_if_email_is_verified(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('verification.send'))
            ->assertRedirect(route('dashboard', absolute: false));

        Notification::assertNothingSent();
    }
}
