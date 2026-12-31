<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\ForgotPasswordRequest;
use App\Http\Requests\Api\ResendOtpRequest;
use App\Http\Requests\Api\ResetPasswordRequest;
use App\Http\Requests\Api\VerifyOtpRequest;
use App\Services\PasswordResetService;
use Illuminate\Http\JsonResponse;

class ForgotPasswordController extends Controller
{
    public function __construct(
        private readonly PasswordResetService $passwordResetService
    ) {}

    /**
     * Send OTP for forgot password request.
     */
    public function forgotPassword(ForgotPasswordRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $result = $this->passwordResetService->generateAndSendOtp($validated['email']);

        return response()->json($result, $result['success'] ? 200 : 400);
    }

    /**
     * Verify OTP entered by user.
     */
    public function verifyOtp(VerifyOtpRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $result = $this->passwordResetService->verifyOtp(
            $validated['email'],
            $validated['otp']
        );

        return response()->json($result, $result['success'] ? 200 : 400);
    }

    /**
     * Resend OTP code with rate limiting.
     */
    public function resendOtp(ResendOtpRequest $request): JsonResponse
    {
        $request->ensureIsNotRateLimited();

        $validated = $request->validated();

        $result = $this->passwordResetService->resendOtp($validated['email']);

        return response()->json($result, $result['success'] ? 200 : 400);
    }

    /**
     * Reset user password using verified OTP.
     */
    public function resetPassword(ResetPasswordRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $result = $this->passwordResetService->resetPassword(
            $validated['email'],
            $validated['otp'],
            $validated['password']
        );

        return response()->json($result, $result['success'] ? 200 : 400);
    }
}
