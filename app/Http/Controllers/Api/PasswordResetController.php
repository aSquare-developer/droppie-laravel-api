<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ResetPasswordRequest;
use App\Services\PasswordResetService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PasswordResetController extends Controller
{
    public function forgot(Request $request, PasswordResetService $passwords): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
        ]);

        $passwords->sendLink($validated['email']);

        return response()->json(['message' => PasswordResetService::LINK_SENT]);
    }

    public function reset(ResetPasswordRequest $request, PasswordResetService $passwords): JsonResponse
    {
        $validated = $request->validated();

        if (! $passwords->reset($validated['email'], $validated['token'], $validated['password'])) {
            return response()->json([
                'message' => 'This password reset link is invalid or has expired.',
                'errors' => ['email' => ['This password reset link is invalid or has expired.']],
            ], 422);
        }

        return response()->json(['message' => 'Your password has been changed. Sign in with the new password.']);
    }
}
