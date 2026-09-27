<?php

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Models\User;
use App\Services\GuestFormThrottle;
use App\Services\NotificationService;
use Illuminate\Support\Facades\Validator;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules, ProfileValidationRules;

    /**
     * Validate and create a newly registered user.
     *
     * @param  array<string, string>  $input
     */
    public function create(array $input): User
    {
        // Fortify's own /register route has no rate limiting at all by default
        // (unlike login/2FA/passkeys, which it throttles out of the box). Each
        // registration fans out real notifications to every BHW in the
        // barangay, so an unthrottled script here is a genuine spam vector,
        // not just a nuisance.
        GuestFormThrottle::assertNotExceeded('register', 'email');

        Validator::make($input, [
            ...$this->profileRules(),
            'barangay_id' => ['required', 'integer', 'exists:barangays,id'],
            'password' => $this->passwordRules(),
        ], [
            'email.unique' => 'An account with this email already exists. Please log in with your email and password.',
        ])->validate();

        $user = User::create([
            'name' => $input['name'],
            'email' => $input['email'],
            'password' => $input['password'],
            'barangay_id' => $input['barangay_id'],
        ]);

        $user->update([
            'registration_id' => 'REG-'.str_pad((string) $user->id, 6, '0', STR_PAD_LEFT),
        ]);

        // No verification email is sent (see User::sendEmailVerificationNotification):
        // the new account verifies itself with Google, or barangay staff verify it.
        NotificationService::notifyNewResidentRegistration($user);

        return $user;
    }
}
