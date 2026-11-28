<?php

use App\Models\AuditLog;
use App\Models\Barangay;
use App\Models\Resident;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->barangay = Barangay::factory()->create();
    $this->otherBarangay = Barangay::factory()->create();

    $this->bhw = User::factory()->create(['role' => User::ROLE_BHW, 'barangay_id' => $this->barangay->id]);
    $this->admin = User::factory()->create(['role' => User::ROLE_BARANGAY_ADMIN, 'barangay_id' => $this->barangay->id]);

    // Self-registered and still held for verification (User::hasVerifiedEmail).
    $this->account = User::factory()->unverified()->create([
        'name' => 'Maria Santos',
        'role' => User::ROLE_RESIDENT,
        'barangay_id' => $this->barangay->id,
        'registration_id' => 'REG-000101',
    ]);
});

it('lets a BHW of the same barangay verify the account, and records it', function () {
    $this->actingAs($this->bhw)
        ->from("/resident-registrations/{$this->account->id}")
        ->post("/resident-accounts/{$this->account->id}/verify-email")
        ->assertRedirect("/resident-registrations/{$this->account->id}")
        ->assertSessionHas('success');

    expect($this->account->fresh()->hasVerifiedEmail())->toBeTrue();

    $log = AuditLog::where('action', 'verify_email')->where('record_id', $this->account->id)->firstOrFail();
    expect($log->user_id)->toBe($this->bhw->id)
        ->and($log->new_value)->toContain('Maria Santos')->toContain('staff');
});

it('lets a barangay admin verify it too', function () {
    $this->actingAs($this->admin)->post("/resident-accounts/{$this->account->id}/verify-email")->assertRedirect();

    expect($this->account->fresh()->hasVerifiedEmail())->toBeTrue();
});

it('keeps staff of another barangay, the super admin and residents out', function () {
    $stranger = User::factory()->create(['role' => User::ROLE_BHW, 'barangay_id' => $this->otherBarangay->id]);
    $this->actingAs($stranger)->post("/resident-accounts/{$this->account->id}/verify-email")->assertForbidden();

    $this->actingAs(User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]))
        ->post("/resident-accounts/{$this->account->id}/verify-email")->assertForbidden();

    $this->actingAs(User::factory()->create(['role' => User::ROLE_RESIDENT, 'barangay_id' => $this->barangay->id]))
        ->post("/resident-accounts/{$this->account->id}/verify-email")->assertForbidden();

    expect($this->account->fresh()->hasVerifiedEmail())->toBeFalse();
});

it('only applies to self-registered resident accounts', function () {
    $staffMade = User::factory()->create(['role' => User::ROLE_RESIDENT, 'barangay_id' => $this->barangay->id, 'registration_id' => null]);
    $colleague = User::factory()->create(['role' => User::ROLE_BHW, 'barangay_id' => $this->barangay->id, 'registration_id' => null]);

    $this->actingAs($this->bhw)->post("/resident-accounts/{$staffMade->id}/verify-email")->assertNotFound();
    $this->actingAs($this->bhw)->post("/resident-accounts/{$colleague->id}/verify-email")->assertNotFound();
});

it('also verifies an already profiled resident whose email became unverified', function () {
    $resident = Resident::factory()->create(['barangay_id' => $this->barangay->id]);
    $this->account->update(['resident_id' => $resident->id]);

    $this->actingAs($this->bhw)->get("/residents/{$resident->id}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('portal.needs_verification', true)
            ->where('portal.account_id', $this->account->id)
            ->where('portal.can_verify', true));

    $this->actingAs($this->bhw)->post("/resident-accounts/{$this->account->id}/verify-email")->assertRedirect();

    expect($this->account->fresh()->hasVerifiedEmail())->toBeTrue();
});

it('tells an already verified account apart without changing it', function () {
    $this->account->forceFill(['email_verified_at' => now()->subDay()])->save();
    $before = $this->account->fresh()->email_verified_at;

    $this->actingAs($this->bhw)->post("/resident-accounts/{$this->account->id}/verify-email")->assertSessionHas('success');

    expect($this->account->fresh()->email_verified_at->equalTo($before))->toBeTrue()
        ->and(AuditLog::where('action', 'verify_email')->exists())->toBeFalse();
});

it('shows staff the verification state on the pending account page, and the button only to those who may use it', function () {
    $this->actingAs($this->bhw)->get("/resident-registrations/{$this->account->id}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('emailVerified', false)->where('canVerify', true));

    $this->actingAs(User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]))
        ->get("/resident-registrations/{$this->account->id}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('emailVerified', false)->where('canVerify', false));
});

it('verifies the account, which still sends the resident to their registration form', function () {
    // Not profiled yet, so the registration form comes first whether or not the email is verified.
    $this->actingAs($this->account)->get('/dashboard')->assertRedirect(route('registration-form.show'));

    $this->actingAs($this->bhw)->post("/resident-accounts/{$this->account->id}/verify-email");

    expect($this->account->fresh()->hasVerifiedEmail())->toBeTrue();
    $this->actingAs($this->account->fresh())->get('/dashboard')->assertRedirect(route('registration-form.show'));
    $this->actingAs($this->account->fresh())->get('/registration-form')->assertOk();
});
