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

    public function test_unknown_email_gets_the_same_answer_as_a_registered_one(): void
    {
        $response = $this->from(route('password.request'))
            ->post(route('password.email'), ['email' => 'not-registered@example.com']);

        $response->assertRedirect(route('password.request'))
            ->assertSessionHasNoErrors();
        $unknown = session('status');

        $resident = User::factory()->create(['role' => User::ROLE_RESIDENT]);
        $this->post(route('password.email'), ['email' => $resident->email])->assertSessionHas('status', $unknown);
        // Asking again, and a closed account, answer the same too.
        $this->post(route('password.email'), ['email' => $resident->email])->assertSessionHas('status', $unknown);
        $closed = User::factory()->create(['role' => User::ROLE_RESIDENT, 'is_active' => false]);
        $this->post(route('password.email'), ['email' => $closed->email])->assertSessionHas('status', $unknown);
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

        // Approving goes back to the requests list, where the new password form shows inline. The
        // token stays in the reviewer's session: never in the address, never in the page.
        $response = $this->actingAs($bhw)->post(route('account-recovery.approve', $recoveryRequest));
        $response->assertRedirect(route('account-recovery.index', ['highlight' => $recoveryRequest->id]));

        $recoveryRequest->refresh();
        expect($recoveryRequest->status)->toBe(PasswordRecoveryRequest::STATUS_APPROVED);

        // It survives a refresh, or switching tabs and coming back.
        foreach (range(1, 2) as $visit) {
            $this->actingAs($bhw)
                ->get(route('account-recovery.index', ['highlight' => $recoveryRequest->id]))
                ->assertInertia(fn ($page) => $page
                    ->component('account-recovery/index')
                    ->where('canSetPassword', [$recoveryRequest->id])
                    ->missing('recoveryToken'));
        }

        $this->actingAs($bhw)
            ->post(route('account-recovery.password.update', $recoveryRequest), [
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
            ->assertSessionHasNoErrors();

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
