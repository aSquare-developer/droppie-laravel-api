<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Web\EmailVerificationController as WebEmailVerificationController;
use App\Services\EmailVerificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EmailVerificationController extends Controller
{
    public function send(Request $request, EmailVerificationService $verification): JsonResponse
    {
        if ($request->user()->hasVerifiedEmail()) {
            return response()->json(['message' => 'Your email address is already verified.']);
        }

        if (! $verification->sendLink($request->user())) {
            return response()->json(['message' => WebEmailVerificationController::NOT_SENT], 503);
        }

        return response()->json(['message' => 'We have sent a new verification link.']);
    }
}
