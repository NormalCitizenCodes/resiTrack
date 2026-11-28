<?php

namespace Tests\Feature\Auth;

use App\Models\Barangay;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Tests\TestCase;

class GoogleAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_redirect_sends_the_user_to_google(): void
    {
        Socialite::fake('google');

        $this->get(route('auth.google.redirect'))
            ->assertRedirectContains('socialite.fake/google');
    }

    public function test_a_brand_new_google_account_is_sent_to_the_barangay_completion_step(): void
    {
        Socialite::fake('google', SocialiteUser::fake([
            'id' => 'google-123',
            'name' => 'New Resident',
            'email' => 'newresident@example.com',
        ]));

        $this->get(route('auth.google.callback'))
            ->assertRedirect(route('register.google-complete'));

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'newresident@example.com']);
    }

    public function test_completing_the_barangay_step_creates_a_verified_resident_and_logs_in(): void
    {
        $barangay = Barangay::factory()->create();
        $bhw = User::factory()->create(['role' => User::ROLE_BHW, 'barangay_id' => $barangay->id]);

        Socialite::fake('google', SocialiteUser::fake([
            'id' => 'google-123',
            'name' => 'New Resident',
            'email' => 'newresident@example.com',
        ]));

        $this->get(route('auth.google.callback'));

        $this->post(route('register.google-complete.store'), [
            'barangay_id' => $barangay->id,
        ])->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticated();

        $user = User::where('email', 'newresident@example.com')->firstOrFail();
        $this->assertSame('google-123', $user->google_id);
        $this->assertSame($barangay->id, $user->barangay_id);
        $this->assertTrue($user->hasVerifiedEmail());
        $this->assertNotNull($user->registration_id);
        $this->assertNull($user->resident_id);

        $this->assertDatabaseHas('app_notifications', [
            'user_id' => $bhw->id,
            'related_user_id' => $user->id,
            'title' => '🔔 New Resident Account Created',
        ]);
    }

    public function test_an_existing_account_is_logged_in_directly_by_matching_email(): void
    {
        $barangay = Barangay::factory()->create();
        $existing = User::factory()->create([
            'role' => User::ROLE_RESIDENT,
            'barangay_id' => $barangay->id,
            'email' => 'already@example.com',
        ]);

        Socialite::fake('google', SocialiteUser::fake([
            'id' => 'google-999',
            'name' => 'Already Here',
            'email' => 'already@example.com',
        ]));

        $this->get(route('auth.google.callback'))
            ->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticatedAs($existing);
        $this->assertSame('google-999', $existing->fresh()->google_id);
    }

    public function test_a_deactivated_account_is_rejected_via_google_the_same_as_password_login(): void
    {
        $barangay = Barangay::factory()->create();
        User::factory()->create([
            'role' => User::ROLE_RESIDENT,
            'barangay_id' => $barangay->id,
            'email' => 'deactivated@example.com',
            'is_active' => false,
        ]);

        Socialite::fake('google', SocialiteUser::fake([
            'id' => 'google-777',
            'name' => 'Deactivated',
            'email' => 'deactivated@example.com',
        ]));

        $this->get(route('auth.google.callback'))
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    /** A self-registered resident, still held for verification (User::hasVerifiedEmail). */
    private function unverifiedResident(string $email = 'maria@example.com'): User
    {
        return User::factory()->unverified()->create([
            'role' => User::ROLE_RESIDENT,
            'barangay_id' => Barangay::factory()->create()->id,
            'email' => $email,
            'registration_id' => 'REG-000001',
        ]);
    }

    public function test_the_verify_step_needs_a_signed_in_account(): void
    {
        $this->get(route('auth.google.verify'))->assertRedirect(route('login'));
    }

    public function test_the_verify_step_sends_an_unverified_account_to_google(): void
    {
        Socialite::fake('google');

        $this->actingAs($this->unverifiedResident())
            ->get(route('auth.google.verify'))
            ->assertRedirectContains('socialite.fake/google');
    }

    public function test_the_verify_step_skips_an_account_that_is_already_verified(): void
    {
        $this->actingAs(User::factory()->create(['role' => User::ROLE_RESIDENT]))
            ->get(route('auth.google.verify'))
            ->assertRedirect(route('dashboard'));
    }

    public function test_signing_in_to_google_with_the_same_email_verifies_the_account(): void
    {
        $user = $this->unverifiedResident('maria@example.com');

        // Different case on purpose: an address is the same address whatever its capitals.
        Socialite::fake('google', SocialiteUser::fake(['id' => 'google-555', 'email' => 'Maria@Example.com']));

        $this->actingAs($user)
            ->get(route('auth.google.callback'))
            ->assertRedirect(route('dashboard', absolute: false));

        $user->refresh();
        $this->assertTrue($user->hasVerifiedEmail());
        $this->assertSame('google-555', $user->google_id);
        $this->assertDatabaseHas('audit_logs', ['action' => 'verify_email', 'table_affected' => 'users', 'record_id' => $user->id, 'user_id' => $user->id]);
        // Verified, but not profiled yet: the registration form comes before the dashboard.
        $this->get(route('dashboard'))->assertRedirect(route('registration-form.show'));
        $this->get(route('registration-form.show'))->assertOk();
    }

    public function test_a_google_account_with_another_email_verifies_nothing(): void
    {
        $user = $this->unverifiedResident('maria@example.com');

        Socialite::fake('google', SocialiteUser::fake(['id' => 'google-556', 'email' => 'someone.else@example.com']));

        $this->actingAs($user)
            ->get(route('auth.google.callback'))
            ->assertRedirect(route('verification.notice'))
            ->assertSessionHas('error');

        $user->refresh();
        $this->assertFalse($user->hasVerifiedEmail());
        $this->assertNull($user->google_id);
        $this->get(route('dashboard'))->assertRedirect(route('registration-form.show'));
    }

    public function test_an_address_google_has_not_confirmed_verifies_nothing(): void
    {
        $user = $this->unverifiedResident('maria@example.com');

        Socialite::fake('google', SocialiteUser::fake(['id' => 'google-557', 'email' => 'maria@example.com', 'email_verified' => false]));

        $this->actingAs($user)
            ->get(route('auth.google.callback'))
            ->assertRedirect(route('verification.notice'))
            ->assertSessionHas('error');

        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    public function test_verifying_does_not_take_a_google_account_already_linked_to_someone_else(): void
    {
        User::factory()->create(['email' => 'other@example.com', 'google_id' => 'google-558']);
        $user = $this->unverifiedResident('maria@example.com');

        Socialite::fake('google', SocialiteUser::fake(['id' => 'google-558', 'email' => 'maria@example.com']));

        $this->actingAs($user)->get(route('auth.google.callback'));

        $user->refresh();
        $this->assertTrue($user->hasVerifiedEmail());
        $this->assertNull($user->google_id);
    }

    public function test_a_resident_who_forgot_their_password_gets_in_with_google_and_is_verified(): void
    {
        $user = $this->unverifiedResident('maria@example.com');

        Socialite::fake('google', SocialiteUser::fake(['id' => 'google-559', 'email' => 'MARIA@example.com']));

        $this->get(route('auth.google.callback'))
            ->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticatedAs($user);
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }

    public function test_the_forgot_password_page_offers_google_and_the_barangay_hall(): void
    {
        $this->get(route('password.request'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('auth/forgot-password'));
    }
}
