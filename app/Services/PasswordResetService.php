<?php

namespace App\Services;

use App\Models\PasswordResetOtp;
use App\Models\User;
use App\Notifications\PasswordResetOtpNotification;
use Carbon\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

class PasswordResetService
{
    /**
     * Generate and send a 6-digit OTP to the user's email address using Laravel Notification.
     */
    public function generateAndSendOtp(string $email): array
    {
        // Replace existing OTP for email
        PasswordResetOtp::where('email', $email)->delete();

        // Generate 6-digit random numeric OTP
        $rawOtp = (string) random_int(100000, 999999);
        $hashedOtp = Hash::make($rawOtp);
        $expiresAt = Carbon::now()->addMinutes(10);

        PasswordResetOtp::create([
            'email' => $email,
            'otp' => $hashedOtp,
            'expires_at' => $expiresAt,
            'verified_at' => null,
        ]);

        // Send Notification synchronously via Mail channel
        $user = User::where('email', $email)->first();

        if ($user) {
            $user->notify(new PasswordResetOtpNotification($rawOtp, 10));
        } else {
            Notification::route('mail', $email)->notify(new PasswordResetOtpNotification($rawOtp, 10));
        }

        return [
            'success' => true,
            'message' => 'OTP sent successfully to your email address.',
            'expires_at' => $expiresAt->toIso8601String(),
        ];
    }

    /**
     * Verify the provided OTP for the given email address.
     */
    public function verifyOtp(string $email, string $otp): array
    {
        $otpRecord = PasswordResetOtp::where('email', $email)->first();

        if (! $otpRecord) {
            return [
                'success' => false,
                'message' => 'No OTP request found for this email address.',
            ];
        }

        // Check if already verified (prevent reuse)
        if ($otpRecord->verified_at !== null) {
            return [
                'success' => false,
                'message' => 'This OTP has already been verified. Please proceed to reset your password or request a new OTP.',
            ];
        }

        // Check expiry
        if (Carbon::now()->isAfter($otpRecord->expires_at)) {
            return [
                'success' => false,
                'message' => 'OTP has expired. Please request a new OTP.',
            ];
        }

        // Verify Hash
        if (! Hash::check($otp, $otpRecord->otp)) {
            return [
                'success' => false,
                'message' => 'Invalid OTP code provided.',
            ];
        }

        // Mark OTP as verified
        $otpRecord->update([
            'verified_at' => Carbon::now(),
        ]);

        return [
            'success' => true,
            'message' => 'OTP verified successfully.',
        ];
    }

    /**
     * Resend OTP for the given email address.
     */
    public function resendOtp(string $email): array
    {
        return $this->generateAndSendOtp($email);
    }

    /**
     * Reset the user's password using a verified OTP.
     */
    public function resetPassword(string $email, string $otp, string $newPassword): array
    {
        $otpRecord = PasswordResetOtp::where('email', $email)->first();

        if (! $otpRecord) {
            return [
                'success' => false,
                'message' => 'No OTP request found for this email address.',
            ];
        }

        // Check if OTP was verified
        if ($otpRecord->verified_at === null) {
            return [
                'success' => false,
                'message' => 'OTP has not been verified yet.',
            ];
        }

        // Check expiry
        if (Carbon::now()->isAfter($otpRecord->expires_at)) {
            return [
                'success' => false,
                'message' => 'OTP session has expired. Please request a new OTP.',
            ];
        }

        // Verify Hash matches record
        if (! Hash::check($otp, $otpRecord->otp)) {
            return [
                'success' => false,
                'message' => 'Invalid OTP provided for password reset.',
            ];
        }

        $user = User::where('email', $email)->first();

        if (! $user) {
            return [
                'success' => false,
                'message' => 'User not found.',
            ];
        }

        // Update User Password
        $user->update([
            'password' => Hash::make($newPassword),
        ]);

        // Delete OTP after successful password reset
        $otpRecord->delete();

        return [
            'success' => true,
            'message' => 'Password reset successfully. You can now log in with your new password.',
        ];
    }
}
