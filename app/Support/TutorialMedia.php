<?php

namespace App\Support;

use App\Models\SystemSetting;
use Illuminate\Support\Facades\Storage;

class TutorialMedia
{
    /**
     * @return array{videoUrl: ?string, videoType: ?string, posterUrl: ?string}
     */
    public function forLocale(string $locale): array
    {
        $locale = $locale === 'fr' ? 'fr' : 'en';
        $stored = $this->uploadedPath($locale);
        if ($stored !== null) {
            return ['videoUrl' => Storage::disk('public')->url($stored), 'videoType' => 'file', 'posterUrl' => null];
        }

        if (SystemSetting::valueFor("tutorial_video_{$locale}_fallback_suppressed") === '1') {
            return ['videoUrl' => null, 'videoType' => null, 'posterUrl' => null];
        }

        $video = "videos/tutorial-{$locale}.mp4";
        $poster = "videos/tutorial-{$locale}-poster.jpg";

        if (is_file(public_path($video))) {
            return [
                'videoUrl' => asset($video),
                'videoType' => 'file',
                'posterUrl' => is_file(public_path($poster)) ? asset($poster) : null,
            ];
        }

        $fallback = trim((string) config('services.shiftrix.tutorial_video_url'));
        $fallback = filter_var($fallback, FILTER_VALIDATE_URL) && parse_url($fallback, PHP_URL_SCHEME) === 'https'
            ? $fallback
            : null;

        return [
            'videoUrl' => $fallback,
            'videoType' => $fallback
                ? (preg_match('/\.(mp4|m4v|webm|ogv)(?:\?.*)?$/i', $fallback) ? 'file' : 'embed')
                : null,
            'posterUrl' => null,
        ];
    }

    public function uploadedPath(string $locale): ?string
    {
        if (! in_array($locale, ['en', 'fr'], true)) {
            return null;
        }

        $stored = SystemSetting::valueFor("tutorial_video_{$locale}");

        return is_string($stored)
            && preg_match("#^tutorials/{$locale}/[a-f0-9]{32}\\.(mp4|m4v|webm|ogv)$#", $stored)
            && Storage::disk('public')->exists($stored)
                ? $stored
                : null;
    }
}
