<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SystemSetting;
use App\Services\AdminAudit;
use App\Support\TutorialMedia;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class TutorialVideoController extends Controller
{
    private const MAX_KB = 524288;

    public function index(TutorialMedia $media): Response
    {
        $free = @disk_free_space(storage_path('app/public'));

        return Inertia::render('Admin/TutorialVideos', [
            'videos' => ['en' => $media->forLocale('en'), 'fr' => $media->forLocale('fr')],
            'uploaded' => ['en' => $media->uploadedPath('en') !== null, 'fr' => $media->uploadedPath('fr') !== null],
            'maxUploadMb' => 512,
            'serverUploadMb' => min($this->iniMb('upload_max_filesize'), $this->iniMb('post_max_size')),
            'freeStorageMb' => $free === false ? null : (int) floor($free / 1048576),
        ]);
    }

    public function store(Request $request, string $locale): RedirectResponse
    {
        abort_unless(in_array($locale, ['en', 'fr'], true), 404);
        $request->validate(['video' => ['required', 'file', 'max:'.self::MAX_KB]]);

        $video = $request->file('video');
        $extension = strtolower($video->getClientOriginalExtension());
        $handle = fopen($video->getRealPath(), 'rb');
        $header = $handle ? fread($handle, 12) : false;
        if ($handle) {
            fclose($handle);
        }
        $valid = is_string($header) && match ($extension) {
            'mp4', 'm4v' => strlen($header) >= 12 && substr($header, 4, 4) === 'ftyp'
                && in_array($video->getMimeType(), ['video/mp4', 'application/mp4', 'video/x-m4v'], true),
            'webm' => str_starts_with($header, "\x1A\x45\xDF\xA3") && $video->getMimeType() === 'video/webm',
            'ogv' => str_starts_with($header, 'OggS') && $video->getMimeType() === 'video/ogg',
            default => false,
        };
        if (! $valid) {
            throw ValidationException::withMessages(['video' => __('ui.tutorial_video.invalid_video')]);
        }

        $free = @disk_free_space(storage_path('app/public'));
        if ($free !== false && $free < $video->getSize() + 104857600) {
            throw ValidationException::withMessages(['video' => __('ui.tutorial_video.no_space')]);
        }

        $path = "tutorials/{$locale}/".bin2hex(random_bytes(16)).'.'.$extension;
        if (! Storage::disk('public')->putFileAs("tutorials/{$locale}", $video, basename($path))) {
            throw ValidationException::withMessages(['video' => __('ui.tutorial_video.store_failed')]);
        }

        $key = "tutorial_video_{$locale}";
        $old = SystemSetting::valueFor($key);
        try {
            DB::transaction(function () use ($key, $path, $locale): void {
                SystemSetting::updateOrCreate(['key' => $key], ['value' => $path]);
                SystemSetting::whereKey("tutorial_video_{$locale}_fallback_suppressed")->delete();
            });
        } catch (\Throwable $exception) {
            Storage::disk('public')->delete($path);
            throw $exception;
        }

        if (is_string($old) && preg_match('#^tutorials/(en|fr)/[a-f0-9]{32}\.(mp4|m4v|webm|ogv)$#', $old)) {
            Storage::disk('public')->delete($old);
        }
        app(AdminAudit::class)->record($request, 'tutorial.video_uploaded', null, ['locale' => $locale]);

        return back()->with('success', __('ui.tutorial_video.uploaded'));
    }

    public function destroy(Request $request, TutorialMedia $media, string $locale): RedirectResponse
    {
        abort_unless(in_array($locale, ['en', 'fr'], true), 404);

        $path = $media->uploadedPath($locale);
        if ($path === null) {
            return back()->with('error', __('ui.tutorial_video.nothing_to_remove'));
        }

        try {
            DB::transaction(function () use ($locale, $path): void {
                $setting = SystemSetting::whereKey("tutorial_video_{$locale}")->lockForUpdate()->first();
                if ($setting?->value !== $path) {
                    throw new \RuntimeException('Tutorial video changed during removal.');
                }

                SystemSetting::updateOrCreate(
                    ['key' => "tutorial_video_{$locale}_fallback_suppressed"],
                    ['value' => '1'],
                );
                if (! Storage::disk('public')->delete($path)) {
                    throw new \RuntimeException('Tutorial video file could not be deleted.');
                }
                $setting->delete();
            });
        } catch (\Throwable $exception) {
            report($exception);

            return back()->with('error', __('ui.tutorial_video.remove_failed'));
        }

        app(AdminAudit::class)->record($request, 'tutorial.video_removed', null, ['locale' => $locale]);

        return back()->with('success', __('ui.tutorial_video.removed'));
    }

    private function iniMb(string $key): int
    {
        $value = trim((string) ini_get($key));
        $number = (float) $value;

        return match (strtolower(substr($value, -1))) {
            'g' => (int) floor($number * 1024),
            'm' => (int) floor($number),
            'k' => (int) floor($number / 1024),
            default => (int) floor($number / 1048576),
        };
    }
}
