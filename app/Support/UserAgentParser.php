<?php

namespace App\Support;

class UserAgentParser
{
    /**
     * @return array{device_type: string|null, platform: string|null}
     */
    public static function parse(?string $userAgent): array
    {
        if ($userAgent === null || trim($userAgent) === '') {
            return [
                'device_type' => null,
                'platform' => null,
            ];
        }

        $ua = $userAgent;
        $lower = mb_strtolower($ua);

        $deviceType = 'desktop';
        if (preg_match('/ipad|tablet|kindle|playbook|silk|(android(?!.*mobile))/i', $ua)) {
            $deviceType = 'tablet';
        } elseif (preg_match('/mobi|iphone|ipod|android.*mobile|blackberry|opera mini|windows phone/i', $ua)) {
            $deviceType = 'mobile';
        }

        $platform = match (true) {
            str_contains($lower, 'android') => 'android',
            str_contains($lower, 'iphone'), str_contains($lower, 'ipad'), str_contains($lower, 'ipod'), str_contains($lower, 'ios') => 'ios',
            str_contains($lower, 'windows') => 'windows',
            str_contains($lower, 'mac os'), str_contains($lower, 'macintosh') => 'macos',
            str_contains($lower, 'cros') => 'chromeos',
            str_contains($lower, 'linux') => 'linux',
            default => null,
        };

        return [
            'device_type' => $deviceType,
            'platform' => $platform,
        ];
    }
}
