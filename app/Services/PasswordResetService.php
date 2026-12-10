<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/**
 * Password reset by email, shared by the web pages and the API.
 */
class PasswordResetService
{
    /**
     * Same answer whether or not the address is registered, so the form cannot be used
     * to find out who has an account.
     */
    public const LINK_SENT = 'If an account exists for this email, we have sent a link to reset its password.';

    /**
     * Emails a reset link when the address belongs to an account. Unknown addresses and
     * repeated requests are answered the same way by the caller.
     */
    public function sendLink(string $email): void
    {
        Password::sendResetLink(['email' => User::normalizeEmail($email)]);
    }

    /**
     * Sets the new password and signs the account out everywhere: API tokens and web
     * sessions are deleted, and the remember-me cookie stops working.
     *
     * @return bool false when the token is invalid or expired
     */
    public function reset(string $email, string $token, string $password): bool
    {
        $status = Password::reset(
            [
                'email' => User::normalizeEmail($email),
                'token' => $token,
                'password' => $password,
            ],
            function (User $user, string $password): void {
                DB::transaction(function () use ($user, $password): void {
                    $user->forceFill([
                        'password' => $password,
                        'remember_token' => Str::random(60),
                        // The emailed link proves the address belongs to the user.
                        'email_verified_at' => $user->email_verified_at ?? now(),
                    ])->save();

                    $user->tokens()->delete();

                    if (config('session.driver') === 'database') {
                        DB::table(config('session.table', 'sessions'))->where('user_id', $user->getKey())->delete();
                    }
                });

                event(new PasswordReset($user));
            },
        );

        return $status === Password::PASSWORD_RESET;
    }
}
