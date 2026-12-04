<?php

namespace Tests\Feature;

use App\Models\SystemSetting;
use App\Models\User;
use App\Support\TutorialMedia;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TutorialVideoManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_admin_can_view_or_upload_tutorial_videos(): void
    {
        $this->get('/admin/tutorial-videos')->assertRedirect('/login');
        $user = User::factory()->create();
        $this->actingAs($user)->get('/admin/tutorial-videos')->assertForbidden();
        $this->actingAs($user)->post('/admin/tutorial-videos/en', ['video' => $this->mp4()])->assertForbidden();
    }

    public function test_uploads_are_independent_and_replacement_preserves_other_locale(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin);
        config(['services.shiftrix.tutorial_video_url' => 'https://media.example.com/old.mp4']);

        $this->get('/admin/tutorial-videos')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Admin/TutorialVideos')
            ->where('videos.fr.videoUrl', 'https://media.example.com/old.mp4')
            ->etc());

        $this->post('/admin/tutorial-videos/en', ['video' => $this->mp4()])->assertRedirect();
        $first = SystemSetting::valueFor('tutorial_video_en');
        Storage::disk('public')->assertExists($first);
        $this->assertStringContainsString($first, app(TutorialMedia::class)->forLocale('en')['videoUrl']);
        $this->assertSame('https://media.example.com/old.mp4', app(TutorialMedia::class)->forLocale('fr')['videoUrl']);

        $this->post('/admin/tutorial-videos/en', ['video' => $this->mp4()])->assertRedirect();
        $second = SystemSetting::valueFor('tutorial_video_en');
        $this->assertNotSame($first, $second);
        Storage::disk('public')->assertMissing($first);
        Storage::disk('public')->assertExists($second);

        $this->post('/admin/tutorial-videos/fr', ['video' => $this->mp4()])->assertRedirect();
        $this->assertStringContainsString('tutorials/fr/', app(TutorialMedia::class)->forLocale('fr')['videoUrl']);
        Storage::disk('public')->delete(SystemSetting::valueFor('tutorial_video_fr'));
        $this->assertSame('https://media.example.com/old.mp4', app(TutorialMedia::class)->forLocale('fr')['videoUrl']);
    }

    public function test_invalid_upload_keeps_current_video(): void
    {
        Storage::fake('public');
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $this->post('/admin/tutorial-videos/en', ['video' => $this->mp4()]);
        $existing = SystemSetting::valueFor('tutorial_video_en');

        $this->post('/admin/tutorial-videos/en', ['video' => UploadedFile::fake()->createWithContent('bad.mp4', 'not video')])
            ->assertSessionHasErrors('video');
        $this->assertSame($existing, SystemSetting::valueFor('tutorial_video_en'));
        Storage::disk('public')->assertExists($existing);
        $this->post('/admin/tutorial-videos/es', ['video' => $this->mp4()])->assertNotFound();
    }

    private function mp4(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('tutorial.mp4', "\0\0\0\x18ftypisom\0\0\0\0isommp41");
    }
}
