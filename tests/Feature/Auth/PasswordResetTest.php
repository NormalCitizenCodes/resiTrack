<?php

namespace Tests\Feature\Auth;

use App\Models\AppNotification;
use App\Models\Barangay;
use App\Models\PasswordRecoveryRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Fortify\Features;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->skipUnlessFortifyHas(Features::resetPasswords());
    }

    public function test_reset_password_link_screen_can_be_rendered()
    {
        $response = $this->get(route('password.request'));

        $response->assertOk();
    }

    public function test_resident_email_is_directed_to_barangay_recovery_assistance(): void
    {
        $resident = User::factory()->create(['role' => User::ROLE_RESIDENT]);

        $this->from(route('password.request'))
            ->post(route('password.email'), ['email' => $resident->email])
            ->assertRedirect(route('password.request'))
            ->assertSessionHas('status', fn (string $status): bool => str_contains($status, 'Barangay Office') && str_contains($status, 'BHW'));
    }

    public function test_unknown_email_is_directed_to_barangay_for_registration(): void
    {
        $response = $this->from(route('password.request'))
            ->post(route('password.email'), ['email' => 'not-registered@example.com']);

        $response->assertRedirect(route('password.request'))
            ->assertSessionHasErrors('email', 'No account is registered with this email address. Please visit the Barangay Office or ask a BHW to register for an account.');
    }

    public function test_bhw_can_approve_recovery_and_resident_can_set_a_new_password(): void
    {
        $barangay = Barangay::factory()->create();
        $bhw = User::factory()->create(['role' => User::ROLE_BHW, 'barangay_id' => $barangay->id]);
        $resident = User::factory()->create(['role' => User::ROLE_RESIDENT, 'barangay_id' => $barangay->id]);

        $this->post(route('password.email'), ['email' => $resident->email]);

        $recoveryRequest = PasswordRecoveryRequest::firstOrFail();
        expect($recoveryRequest->status)->toBe(PasswordRecoveryRequest::STATUS_PENDING);
        expect(AppNotification::where('user_id', $bhw->id)->where('type', 'password_recovery')->exists())->toBeTrue();

        // Approving redirects back to the requests list (the new password form
        // shows up inline there) rather than to a separate page. The token is
        // a query param, not a one-time session flash, so it survives a
        // refresh or a tab switch instead of vanishing after one request.
        $response = $this->actingAs($bhw)->post(route('account-recovery.approve', $recoveryRequest));
        $response->assertRedirect();
        parse_str(parse_url($response->headers->get('Location'), PHP_URL_QUERY) ?? '', $query);
        $token = $query['token'];
        expect($token)->not->toBeEmpty();

        $recoveryRequest->refresh();
        expect($recoveryRequest->status)->toBe(PasswordRecoveryRequest::STATUS_APPROVED);

        // Simulates refreshing the page (or switching tabs and coming back) -
        // the token must still be there, not just on the immediate next request.
        $this->actingAs($bhw)
            ->get(route('account-recovery.index', ['highlight' => $recoveryRequest->id, 'token' => $token]))
            ->assertInertia(fn ($page) => $page
                ->component('account-recovery/index')
                ->where('recoveryToken', $token));
        $this->actingAs($bhw)
            ->get(route('account-recovery.index', ['highlight' => $recoveryRequest->id, 'token' => $token]))
            ->assertInertia(fn ($page) => $page
                ->component('account-recovery/index')
                ->where('recoveryToken', $token));

        $this->actingAs($bhw)
            ->post(route('account-recovery.password.update', ['token' => $token]), [
                'password' => 'new-password-123',
                'password_confirmation' => 'new-password-123',
            ])
            ->assertRedirect(route('account-recovery.index', ['highlight' => $recoveryRequest->id]))
            ->assertSessionHas('success');

        expect(Hash::check('new-password-123', $resident->refresh()->password))->toBeTrue();
        expect($recoveryRequest->refresh()->recovery_token_hash)->toBeNull();
    }

    public function test_repeated_recovery_requests_for_the_same_account_do_not_spam_bhws(): void
    {
        $barangay = Barangay::factory()->create();
        $bhw = User::factory()->create(['role' => User::ROLE_BHW, 'barangay_id' => $barangay->id]);
        $resident = User::factory()->create(['role' => User::ROLE_RESIDENT, 'barangay_id' => $barangay->id]);

        $this->post(route('password.email'), ['email' => $resident->email]);
        $this->post(route('password.email'), ['email' => $resident->email]);
        $this->post(route('password.email'), ['email' => $resident->email]);

        expect(PasswordRecoveryRequest::where('user_id', $resident->id)->count())->toBe(1);
        expect(AppNotification::where('user_id', $bhw->id)->where('type', 'password_recovery')->count())->toBe(1);
    }

    public function test_password_recovery_requests_are_rate_limited_per_ip(): void
    {
        $barangay = Barangay::factory()->create();
        $residents = User::factory()->count(6)->create(['role' => User::ROLE_RESIDENT, 'barangay_id' => $barangay->id]);

        foreach ($residents->take(5) as $resident) {
            $this->post(route('password.email'), ['email' => $resident->email])
                ->assertSessionDoesntHaveErrors('email');
        }

        $this->post(route('password.email'), ['email' => $residents->last()->email])
            ->assertSessionHasErrors('email');

        expect(PasswordRecoveryRequest::count())->toBe(5);
    }

    public function test_bhw_forgot_password_is_reviewed_by_their_barangay_admin(): void
    {
        $barangay = Barangay::factory()->create();
        $admin = User::factory()->create(['role' => User::ROLE_BARANGAY_ADMIN, 'barangay_id' => $barangay->id]);
        $bhw = User::factory()->create(['role' => User::ROLE_BHW, 'barangay_id' => $barangay->id]);

        $this->post(route('password.email'), ['email' => $bhw->email]);

        $recoveryRequest = PasswordRecoveryRequest::firstOrFail();
        expect($recoveryRequest->reviewer_role)->toBe(User::ROLE_BARANGAY_ADMIN);
        expect(AppNotification::where('user_id', $admin->id)->where('type', 'password_recovery')->exists())->toBeTrue();

        // A fellow bhw is not the reviewer for this one.
        $otherBhw = User::factory()->create(['role' => User::ROLE_BHW, 'barangay_id' => $barangay->id]);
        $this->actingAs($otherBhw)->post(route('account-recovery.approve', $recoveryRequest))->assertForbidden();

        $this->actingAs($admin)->post(route('account-recovery.approve', $recoveryRequest))->assertRedirect();
        expect($recoveryRequest->refresh()->status)->toBe(PasswordRecoveryRequest::STATUS_APPROVED);
    }

    public function test_bhw_forgot_password_falls_back_to_super_admin_when_the_barangay_has_no_admin(): void
    {
        $barangay = Barangay::factory()->create();
        $bhw = User::factory()->create(['role' => User::ROLE_BHW, 'barangay_id' => $barangay->id]);
        $superAdmin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);

        $this->post(route('password.email'), ['email' => $bhw->email]);

        $recoveryRequest = PasswordRecoveryRequest::firstOrFail();
        expect($recoveryRequest->reviewer_role)->toBe(User::ROLE_SUPER_ADMIN);
        expect(AppNotification::where('user_id', $superAdmin->id)->where('type', 'password_recovery')->exists())->toBeTrue();
    }

    public function test_barangay_admin_forgot_password_is_reviewed_by_super_admin(): void
    {
        $barangay = Barangay::factory()->create();
        $admin = User::factory()->create(['role' => User::ROLE_BARANGAY_ADMIN, 'barangay_id' => $barangay->id]);
        $otherAdmin = User::factory()->create(['role' => User::ROLE_BARANGAY_ADMIN, 'barangay_id' => Barangay::factory()->create()->id]);
        $superAdmin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);

        $this->post(route('password.email'), ['email' => $admin->email]);

        $recoveryRequest = PasswordRecoveryRequest::firstOrFail();
        expect($recoveryRequest->reviewer_role)->toBe(User::ROLE_SUPER_ADMIN);
        expect(AppNotification::where('user_id', $superAdmin->id)->where('type', 'password_recovery')->exists())->toBeTrue();

        // Another barangay admin (even a peer) cannot approve it, regardless of barangay.
        $this->actingAs($otherAdmin)->post(route('account-recovery.approve', $recoveryRequest))->assertForbidden();

        $this->actingAs($superAdmin)->post(route('account-recovery.approve', $recoveryRequest))->assertRedirect();
        expect($recoveryRequest->refresh()->status)->toBe(PasswordRecoveryRequest::STATUS_APPROVED);
    }

    public function test_super_admin_cannot_request_recovery_through_the_public_form(): void
    {
        $superAdmin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);

        $this->from(route('password.request'))
            ->post(route('password.email'), ['email' => $superAdmin->email])
            ->assertSessionHasErrors('email', 'Super Admin accounts cannot be recovered here. Contact the system administrator directly.');

        expect(PasswordRecoveryRequest::count())->toBe(0);
    }

    public function test_password_cannot_be_reset_with_invalid_token(): void
    {
        $user = User::factory()->create();

        $response = $this->post(route('password.update'), [
            'token' => 'invalid-token',
            'email' => $user->email,
            'password' => 'newpassword123',
            'password_confirmation' => 'newpassword123',
        ]);

        $response->assertSessionHasErrors('email');
    }
}
