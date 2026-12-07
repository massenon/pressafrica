<?php

namespace Tests\Feature;

use App\Models\Media;
use App\Models\User;
use App\Support\Chrome;
use App\Support\ImageVariants;
use App\Support\MediaStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Responsive WebP variants: generated at upload, rebuilt by media:variants, announced in srcset with real widths. */
class ImageVariantsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        ImageVariants::forget();
    }

    private function webp(string $path, int $width, int $height = 0): void
    {
        $img = imagecreatetruecolor($width, $height ?: (int) round($width * 0.66));
        imagefilledrectangle($img, 0, 0, $width, $height ?: $width, imagecolorallocate($img, 30, 90, 160));
        ob_start();
        imagewebp($img, null, 80);
        Storage::disk('public')->put($path, (string) ob_get_clean());
        imagedestroy($img);
        ImageVariants::forget();
    }

    private function widthsOf(string $srcset): array
    {
        preg_match_all('/ (\d+)w/', $srcset, $m);

        return array_map('intval', $m[1]);
    }

    public function test_an_upload_gets_smaller_siblings_but_never_an_upscaled_one(): void
    {
        $stored = MediaStore::store(UploadedFile::fake()->image('photo.jpg', 1500, 1000));
        $disk = Storage::disk('public');

        $this->assertSame(1500, $stored['width']);
        foreach ([240, 320, 420, 560, 720, 860, 1280] as $w) {
            $disk->assertExists(ImageVariants::variantPath($stored['path'], $w));
            $this->assertSame($w, ImageVariants::width(ImageVariants::variantPath($stored['path'], $w)));
        }
        $this->assertSame([240, 320, 420, 560, 720, 860, 1280, 1500], $this->widthsOf((string) ImageVariants::srcset($stored['path'])));

        $small = MediaStore::store(UploadedFile::fake()->image('small.png', 300, 200));
        $disk->assertExists(ImageVariants::variantPath($small['path'], 240));
        $disk->assertMissing(ImageVariants::variantPath($small['path'], 320));
    }

    public function test_srcset_announces_real_widths_and_is_null_without_a_smaller_file(): void
    {
        // A file named "-860" that is really 784 px wide must not be announced as 860w (that made browsers pick it wrongly).
        $this->webp('media/import/algerie-420.webp', 420);
        $this->webp('media/import/algerie-860.webp', 784);
        $media = new Media(['path' => 'media/import/algerie-860.webp', 'mime' => 'image/webp']);
        $this->assertSame([420, 784], $this->widthsOf((string) $media->srcset()));

        $this->webp('media/tiny.webp', 200);
        $this->assertNull((new Media(['path' => 'media/tiny.webp', 'mime' => 'image/webp']))->srcset());
    }

    public function test_the_command_fills_the_gaps_once_and_a_dry_run_writes_nothing(): void
    {
        $this->webp('media/import/photo-1280.webp', 1280);
        $this->webp('media/import/photo-860.webp', 860);
        $this->webp('media/import/photo-420.webp', 420);
        Media::create(['path' => 'media/import/photo-1280.webp', 'mime' => 'image/webp', 'size' => 1, 'width' => 1280, 'height' => 845]);
        $disk = Storage::disk('public');

        $this->artisan('media:variants --dry-run')->assertSuccessful();
        $disk->assertMissing('media/import/photo-240.webp');

        $this->artisan('media:variants')->expectsOutputToContain('Done: 1 image(s), 4 file(s)')->assertSuccessful();
        foreach ([240, 320, 560, 720] as $w) {
            $disk->assertExists("media/import/photo-$w.webp");
        }
        ImageVariants::forget();
        $this->artisan('media:variants')->expectsOutputToContain('Done: 0 image(s), 0 file(s)')->assertSuccessful();
        $this->artisan('media:variants --recompress')->assertSuccessful();
        $this->artisan('media:variants --recompress')->expectsOutputToContain('Done: 0 image(s), 0 file(s)')->assertSuccessful();
    }

    public function test_deleting_a_media_file_deletes_its_variants(): void
    {
        $stored = MediaStore::store(UploadedFile::fake()->image('x.jpg', 900, 600));
        $disk = Storage::disk('public');
        $disk->assertExists(ImageVariants::variantPath($stored['path'], 240));

        MediaStore::delete($stored['path']);
        $disk->assertMissing($stored['path']);
        $disk->assertMissing(ImageVariants::variantPath($stored['path'], 240));
    }

    public function test_the_admin_upload_page_serves_a_srcset_for_new_covers(): void
    {
        $this->seed(\Database\Seeders\RolesSeeder::class);
        $this->actingAs(User::factory()->create()->assignRole('editor'));
        $this->post('/admin/media', ['files' => [UploadedFile::fake()->image('une.jpg', 1400, 900)], 'alt_fr' => 'Une'])->assertRedirect();

        $media = Media::firstOrFail();
        $this->assertGreaterThanOrEqual(6, count($this->widthsOf((string) $media->srcset())));
    }

    public function test_the_logo_markup_uses_the_measured_slots_once_the_small_widths_exist(): void
    {
        if (! is_file(public_path('assets/img/site/logo-300.webp'))) {
            $this->markTestSkipped('public/assets is generated (php artisan site:assets); the logo widths are not there.');
        }
        $html = Chrome::render('header', 'fr');

        $this->assertStringContainsString('logo-160.webp 160w', $html);
        $this->assertStringContainsString('sizes="(min-width:1024px) 150px, 96px"', $html);
        $this->assertStringNotContainsString('sizes="(min-width:768px) 150px, 112px"', $html);
    }
}
