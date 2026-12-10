<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Throwable;

class EmailVerificationService
{
    /**
     * Sends the verification link. A mail failure is reported but never breaks the caller
     * (registration has already created the account), the user can ask for a new link.
     */
    public function sendLink(User $user): bool
    {
        if ($user->hasVerifiedEmail()) {
            return true;
        }

        try {
            $user->sendEmailVerificationNotification();
        } catch (Throwable $exception) {
            report($exception);

            return false;
        }

        return true;
    }

    /**
     * Marks the email verified when the hash in a (signed) link matches the user's current email,
     * so a link sent to an old address stops working once the email changes.
     */
    public function verify(User $user, string $hash): bool
    {
        if (! hash_equals(sha1($user->getEmailForVerification()), $hash)) {
            return false;
        }

        if ($user->markEmailAsVerified()) {
            event(new Verified($user));
        }

        return true;
    }
}
