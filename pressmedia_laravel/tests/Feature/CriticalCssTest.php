<?php

namespace Tests\Feature;

use App\Support\CriticalCss;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CriticalCssTest extends TestCase
{
    use RefreshDatabase;

    public function test_page_types_come_from_the_body_class(): void
    {
        $this->assertSame('home', CriticalCss::type('page-home'));
        $this->assertSame('article', CriticalCss::type('page-article'));
        $this->assertSame('thematic', CriticalCss::type('page-cat page-thematic'));
        $this->assertSame('archive', CriticalCss::type('page-cat page-archive'));
        $this->assertSame('landing-podcasts', CriticalCss::type('page-cat page-landing', 'podcasts'));
        $this->assertSame('landing-soon', CriticalCss::type('page-cat page-landing', 'soon'));
        foreach (['about', 'contact', 'search', 'legal'] as $t) {
            $this->assertSame($t, CriticalCss::type("page-$t"));
        }
        // Not covered: no class, a landing page without media view, unknown classes.
        $this->assertNull(CriticalCss::type(null));
        $this->assertNull(CriticalCss::type('page-cat page-landing'));
        $this->assertNull(CriticalCss::type('page-homepage'));
    }

    public function test_every_type_has_a_file_listed_in_the_manifest(): void
    {
        $manifest = json_decode((string) file_get_contents(base_path(CriticalCss::DIR.'/manifest.json')), true);
        $this->assertNotEmpty($manifest['source']);
        foreach (['home', 'article', 'thematic', 'archive', 'landing-podcasts', 'landing-videos', 'landing-magazine', 'landing-directory', 'landing-soon', 'about', 'contact', 'search', 'legal'] as $type) {
            $this->assertArrayHasKey($type, $manifest['types'], $type);
            $this->assertFileExists(base_path(CriticalCss::DIR."/$type.css"));
            $this->assertLessThan(60000, filesize(base_path(CriticalCss::DIR."/$type.css")), "$type is not much smaller than app.min.css");
        }
    }

    public function test_off_by_default_the_page_keeps_the_blocking_full_sheet(): void
    {
        $this->seed(RolesSeeder::class);
        $html = $this->get('/fr')->assertOk()->getContent();

        $this->assertStringNotContainsString('data-critical', $html);
        $this->assertMatchesRegularExpression('~<link rel="stylesheet" href="[^"]*app\.min\.css~', $html);
        $this->assertNull(CriticalCss::for('home'));
    }

    public function test_inline_sheet_then_non_blocking_full_sheet_when_the_manifest_matches(): void
    {
        $this->needsBuiltAssets();
        config(['cache.critical_css' => true]);
        $this->seed(RolesSeeder::class);
        $html = $this->get('/fr')->assertOk()->getContent();

        $this->assertStringContainsString('<style data-critical="home" data-turbo-track="dynamic">', $html);
        // The only stylesheet link left in the page flow is inside <noscript>; the script inserts the full one before #agp-cm.
        $this->assertSame(0, preg_match('~<link rel="stylesheet" href="[^"]*app\.min\.css~', preg_replace('~<noscript>.*?</noscript>~s', '', $html)));
        $this->assertStringContainsString('getElementById("agp-cm")', $html);
        $this->assertStringContainsString('<noscript><link rel="stylesheet" href="', $html);
        $this->assertStringContainsString('<style id="agp-cm">', $html);
    }

    public function test_a_page_showing_a_message_or_without_a_file_keeps_the_blocking_sheet(): void
    {
        $this->needsBuiltAssets();
        config(['cache.critical_css' => true]);
        $this->seed(RolesSeeder::class);
        $html = $this->withSession(['status' => 'Merci'])->get('/fr')->assertOk()->getContent();

        $this->assertStringNotContainsString('data-critical', $html);
        $this->assertStringContainsString('<link rel="stylesheet" href="', $html);
        $this->assertNotNull(CriticalCss::for('home'));
        $this->assertNull(CriticalCss::for('unknown-type'));
        $this->assertNull(CriticalCss::for('../manifest'));
    }

    private function needsBuiltAssets(): void
    {
        $css = public_path('assets/css/app.min.css');
        $manifest = json_decode((string) @file_get_contents(base_path(CriticalCss::DIR.'/manifest.json')), true);
        if (! is_file($css) || md5_file($css) !== ($manifest['source'] ?? null)) {
            $this->markTestSkipped('public/assets (php artisan site:assets) missing or not the build the critical files come from.');
        }
    }
}
