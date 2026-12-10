<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\ResetPasswordRequest;
use App\Services\PasswordResetService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PasswordResetController extends Controller
{
    public function showRequestForm(): View
    {
        return view('auth.forgot-password');
    }

    public function sendLink(Request $request, PasswordResetService $passwords): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
        ]);

        $passwords->sendLink($validated['email']);

        return back()->with('success', PasswordResetService::LINK_SENT);
    }

    public function showResetForm(Request $request, string $token): View
    {
        return view('auth.reset-password', [
            'token' => $token,
            'email' => (string) $request->query('email', ''),
        ]);
    }

    public function reset(ResetPasswordRequest $request, PasswordResetService $passwords): RedirectResponse
    {
        $validated = $request->validated();

        if (! $passwords->reset($validated['email'], $validated['token'], $validated['password'])) {
            return back()
                ->withErrors(['email' => 'This password reset link is invalid or has expired. Request a new one.'])
                ->onlyInput('email');
        }

        return redirect()
            ->route('login')
            ->with('success', 'Your password has been changed. Sign in with the new password.');
    }
}
