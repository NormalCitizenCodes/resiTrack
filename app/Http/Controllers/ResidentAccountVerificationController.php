<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Barangay staff verify a self-registered resident's account for someone who cannot
 * verify it with Google, usually at the Barangay Hall or over the phone. resiTrack sends
 * no email, so this and Google are the only ways a new account gets past verification
 * before a BHW completes profiling (which verifies it too).
 */
class ResidentAccountVerificationController extends Controller
{
    public function store(Request $request, User $account): RedirectResponse
    {
        // Only self-registered residents are ever held for verification (User::hasVerifiedEmail).
        abort_unless($account->role === User::ROLE_RESIDENT && $account->registration_id !== null, 404);
        abort_unless($account->barangay_id === $request->user()->barangay_id, 403, 'This account belongs to another barangay.');

        if ($account->hasVerifiedEmail()) {
            return back()->with('success', "{$account->name}'s account is already verified.");
        }

        // email_verified_at is deliberately not mass-fillable, so it is set directly.
        $account->forceFill(['email_verified_at' => now()])->save();

        AuditLogger::record('verify_email', 'users', $account->id, null, ['name' => $account->name, 'via' => 'staff']);

        return back()->with('success', "{$account->name}'s account is verified. They can now sign in and use resiTrack.");
    }
}
