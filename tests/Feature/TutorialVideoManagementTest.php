<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\InventoryImport;
use App\Models\Product;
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
        $this->delete('/admin/tutorial-videos/en')->assertRedirect('/login');
        $user = User::factory()->create();
        $this->actingAs($user)->get('/admin/tutorial-videos')->assertForbidden();
        $this->actingAs($user)->post('/admin/tutorial-videos/en', ['video' => $this->mp4()])->assertForbidden();
        $this->actingAs($user)->delete('/admin/tutorial-videos/en')->assertForbidden();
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

    public function test_webm_upload_replaces_mp4_and_can_be_removed(): void
    {
        Storage::fake('public');
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $this->post('/admin/tutorial-videos/en', ['video' => $this->mp4()])->assertSessionHasNoErrors();
        $old = SystemSetting::valueFor('tutorial_video_en');

        $webm = new UploadedFile(dirname(__DIR__).'/Fixtures/video/sample.webm', 'tutorial.webm', 'video/webm', null, true);
        $this->post('/admin/tutorial-videos/en', ['video' => $webm])->assertSessionHasNoErrors();

        $path = SystemSetting::valueFor('tutorial_video_en');
        $this->assertStringEndsWith('.webm', $path);
        Storage::disk('public')->assertMissing($old);
        Storage::disk('public')->assertExists($path);
        $this->assertStringContainsString($path, app(TutorialMedia::class)->forLocale('en')['videoUrl']);

        $this->delete('/admin/tutorial-videos/en')->assertSessionHasNoErrors();
        Storage::disk('public')->assertMissing($path);
    }

    public function test_unactivated_nfc_url_serves_the_selected_language_and_latest_upload(): void
    {
        Storage::fake('public');
        config(['services.shiftrix.tutorial_video_url' => null]);
        $this->createUnactivatedProduct();

        $this->get('/?id=CARD-10017')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Track/Tutorial')->where('locale', 'en')->where('videoUrl', null)->etc());

        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $this->post('/admin/tutorial-videos/en', ['video' => $this->mp4('English')])->assertSessionHasNoErrors();
        $this->post('/admin/tutorial-videos/fr', ['video' => $this->mp4('French')])->assertSessionHasNoErrors();
        $enPath = SystemSetting::valueFor('tutorial_video_en');
        $frPath = SystemSetting::valueFor('tutorial_video_fr');
        $this->post('/logout')->assertRedirect('/');

        $this->get('/?id=CARD-10017')->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertInertia(fn (Assert $page) => $page->component('Track/Tutorial')
                ->where('locale', 'en')->where('videoType', 'file')
                ->where('videoUrl', fn ($url) => str_contains($url, $enPath))->etc());
        $this->post('/locale/fr')->assertRedirect();
        $this->get('/?id=CARD-10017')->assertInertia(fn (Assert $page) => $page
            ->where('locale', 'fr')->where('videoUrl', fn ($url) => str_contains($url, $frPath))->etc());
        $this->post('/locale/en')->assertRedirect();
        $this->get('/?id=CARD-10017')->assertInertia(fn (Assert $page) => $page
            ->where('locale', 'en')->where('videoUrl', fn ($url) => str_contains($url, $enPath))->etc());

        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $this->post('/admin/tutorial-videos/en', ['video' => $this->mp4('Replacement')])->assertSessionHasNoErrors();
        $newEnPath = SystemSetting::valueFor('tutorial_video_en');
        $this->assertNotSame($enPath, $newEnPath);
        Storage::disk('public')->assertMissing($enPath);
        Storage::disk('public')->assertExists($newEnPath);
        $this->post('/logout')->assertRedirect('/');
        $this->get('/?id=CARD-10017')->assertInertia(fn (Assert $page) => $page
            ->where('locale', 'en')->where('videoUrl', fn ($url) => str_contains($url, $newEnPath))->etc());
    }

    public function test_removal_is_independent_suppresses_fallback_and_allows_later_upload(): void
    {
        Storage::fake('public');
        config(['services.shiftrix.tutorial_video_url' => 'https://media.example.com/legacy.mp4']);
        $this->createUnactivatedProduct();
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $this->post('/admin/tutorial-videos/en', ['video' => $this->mp4('English')])->assertSessionHasNoErrors();
        $this->post('/admin/tutorial-videos/fr', ['video' => $this->mp4('French')])->assertSessionHasNoErrors();
        $englishPath = SystemSetting::valueFor('tutorial_video_en');
        $frenchPath = SystemSetting::valueFor('tutorial_video_fr');

        $this->get('/admin/tutorial-videos')->assertInertia(fn (Assert $page) => $page
            ->where('uploaded.en', true)->where('uploaded.fr', true)->etc());
        $this->delete('/admin/tutorial-videos/en')->assertRedirect()
            ->assertSessionHas('success', 'Tutorial video removed. Customers will see the setup placeholder.');
        Storage::disk('public')->assertMissing($englishPath);
        Storage::disk('public')->assertExists($frenchPath);
        $this->assertDatabaseMissing('system_settings', ['key' => 'tutorial_video_en']);
        $this->assertDatabaseHas('system_settings', ['key' => 'tutorial_video_en_fallback_suppressed', 'value' => '1']);
        $this->assertNull(app(TutorialMedia::class)->forLocale('en')['videoUrl']);
        $this->assertStringContainsString($frenchPath, app(TutorialMedia::class)->forLocale('fr')['videoUrl']);
        $this->get('/?id=CARD-10017')->assertInertia(fn (Assert $page) => $page
            ->component('Track/Tutorial')->where('locale', 'en')->where('videoUrl', null)->etc());
        $this->get('/admin/tutorial-videos')->assertInertia(fn (Assert $page) => $page
            ->where('uploaded.en', false)->where('uploaded.fr', true)
            ->where('videos.en.videoUrl', null)->etc());

        $this->post('/locale/fr')->assertRedirect();
        $this->get('/?id=CARD-10017')->assertInertia(fn (Assert $page) => $page
            ->where('locale', 'fr')->where('videoUrl', fn ($url) => str_contains($url, $frenchPath))->etc());
        $this->delete('/admin/tutorial-videos/fr')->assertRedirect()
            ->assertSessionHas('success', 'La vidéo tutorielle a été supprimée. Les clients verront le message d’attente.');
        Storage::disk('public')->assertMissing($frenchPath);
        $this->assertDatabaseMissing('system_settings', ['key' => 'tutorial_video_fr']);
        $this->assertNull(app(TutorialMedia::class)->forLocale('fr')['videoUrl']);
        $this->get('/?id=CARD-10017')->assertInertia(fn (Assert $page) => $page
            ->where('locale', 'fr')->where('videoUrl', null)->etc());
        $this->get('/admin/tutorial-videos')->assertInertia(fn (Assert $page) => $page
            ->where('uploaded.en', false)->where('uploaded.fr', false)->etc());

        $this->delete('/admin/tutorial-videos/fr')->assertRedirect()
            ->assertSessionHas('error', 'Aucune vidéo téléversée ne peut être supprimée.');
        $this->post('/admin/tutorial-videos/en', ['video' => $this->mp4('New English')])->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('system_settings', ['key' => 'tutorial_video_en_fallback_suppressed']);
        $this->assertStringContainsString('tutorials/en/', app(TutorialMedia::class)->forLocale('en')['videoUrl']);
        $this->assertNull(app(TutorialMedia::class)->forLocale('fr')['videoUrl']);
    }

    public function test_failed_file_deletion_keeps_the_video_and_configuration(): void
    {
        Storage::fake('public');
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $this->post('/admin/tutorial-videos/en', ['video' => $this->mp4()])->assertSessionHasNoErrors();
        $path = SystemSetting::valueFor('tutorial_video_en');
        $disk = Storage::disk('public');
        $mock = \Mockery::mock($disk)->makePartial();
        $mock->shouldReceive('delete')->once()->with($path)->andReturn(false);
        Storage::shouldReceive('disk')->with('public')->andReturn($mock);

        $this->delete('/admin/tutorial-videos/en')->assertRedirect()
            ->assertSessionHas('error', 'The video could not be removed. Please try again.');
        $this->assertSame($path, SystemSetting::valueFor('tutorial_video_en'));
        $this->assertDatabaseMissing('system_settings', ['key' => 'tutorial_video_en_fallback_suppressed']);
        $disk->assertExists($path);
    }

    private function mp4(string $label = ''): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('tutorial.mp4', "\0\0\0\x18ftypisom\0\0\0\0isommp41".$label);
    }

    private function createUnactivatedProduct(): void
    {
        $import = InventoryImport::create(['original_filename' => 'tutorial-test.xlsx', 'file_sha256' => str_repeat('f', 64), 'total_rows' => 1, 'commercial_rows' => 1, 'backup_rows' => 0, 'status' => 'imported']);
        $batch = Batch::create(['lot_number' => 1, 'code' => 'TUTORIAL-TEST', 'commercial_count' => 1, 'backup_count' => 0, 'total_count' => 1, 'inventory_import_id' => $import->id]);
        Product::create(['batch_id' => $batch->id, 'inventory_import_id' => $import->id, 'code_id' => 'CARD-10017', 'variant' => 'CARD', 'code_sequence' => 10017, 'unit_type' => 'commercial', 'position_in_batch' => 1, 'source_line' => 1, 'status' => 'unclaimed']);
    }
}
