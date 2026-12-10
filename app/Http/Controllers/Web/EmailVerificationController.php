<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\EmailVerificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class EmailVerificationController extends Controller
{
    public const NOT_SENT = 'We could not send the email right now. Try again in a minute.';

    public function notice(Request $request): View|RedirectResponse
    {
        if ($request->user()->hasVerifiedEmail()) {
            return redirect()->route('dashboard');
        }

        return view('auth.verify-email', ['email' => $request->user()->email]);
    }

    public function send(Request $request, EmailVerificationService $verification): RedirectResponse
    {
        if ($request->user()->hasVerifiedEmail()) {
            return redirect()->route('dashboard');
        }

        if (! $verification->sendLink($request->user())) {
            return back()->withErrors(['email' => self::NOT_SENT]);
        }

        return back()->with('success', 'We have sent a new verification link to '.$request->user()->email.'.');
    }

    /**
     * The link works without signing in, so it can be opened on any device (for example from the
     * mobile app's account). The signed URL proves it came from our email.
     */
    public function verify(Request $request, EmailVerificationService $verification, string $id, string $hash): RedirectResponse
    {
        $signedIn = $request->user();
        $user = $signedIn !== null && (string) $signedIn->getKey() === $id ? $signedIn : User::query()->findOrFail($id);

        abort_unless($verification->verify($user, $hash), 403, 'This verification link is invalid.');

        $message = 'Your email address is verified.';

        if ($request->user()?->is($user)) {
            return redirect()->route('dashboard')->with('success', $message);
        }

        return redirect()->route('login')->with('success', $message.' You can sign in now.');
    }
}
