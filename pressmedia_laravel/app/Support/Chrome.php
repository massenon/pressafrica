<?php

namespace App\Support;

/**
 * Prints the prototype's page chrome (resources/chrome/*.html, exported by tools/export_chrome.py).
 * The fragments are trusted, generated markup; only the markers are replaced, with escaped values.
 */
class Chrome
{
    /** Base URL the prototype generator wrote into absolute links (JSON-LD of fixed pages). */
    private const PROTOTYPE_SITE = 'https://www.africaglobalpress.example';

    /**
     * The prototype's logo markup announces two files and a wrong slot ("768px"/"112px"), so a 150 px logo downloaded the
     * 420 px file (Lighthouse "Improve image delivery"). Measured in Chrome: 150 px from 1024 px up, 96 px below, 68 px in the
     * mobile bar. php artisan site:assets writes the extra widths; the swap only happens once they exist.
     */
    private const LOGO_SRCSET = 'srcset="/assets/img/site/logo-420.webp 420w, /assets/img/site/logo-860.webp 607w"';

    private static function logoFixes(): array
    {
        if (! is_file(public_path('assets/img/site/logo-300.webp'))) {
            return [];
        }
        $set = 'srcset="/assets/img/site/logo-160.webp 160w, /assets/img/site/logo-220.webp 220w, /assets/img/site/logo-300.webp 300w, '
            .'/assets/img/site/logo-420.webp 420w, /assets/img/site/logo-860.webp 607w"';

        return [
            self::LOGO_SRCSET.' sizes="(min-width:768px) 150px, 112px"' => $set.' sizes="(min-width:1024px) 150px, 96px"',
            self::LOGO_SRCSET.' sizes="96px"' => $set.' sizes="68px"',
            self::LOGO_SRCSET.' sizes="112px"' => $set.' sizes="112px"',
        ];
    }

    public static function render(string $part, string $lang, array $alternates = [], array $extra = []): string
    {
        $file = resource_path("chrome/$part".($part === 'sprite' ? '' : "-$lang").'.html');
        $date = now()->locale($lang)->isoFormat($lang === 'fr' ? 'dddd D MMMM YYYY' : 'dddd, MMMM D, YYYY');

        $fixes = self::logoFixes();
        if ($part === 'home-static') {
            // Category tiles and the Africa map of the home page: slots measured in Chrome (see ImageSizes).
            $fixes += [
                'sizes="(min-width:1024px) 400px, 100vw"' => 'sizes="'.ImageSizes::HOME_TILE.'"',
                'sizes="(min-width:1024px) 560px, 100vw"' => 'sizes="'.ImageSizes::HOME_MAP.'"',
            ];
        }

        return strtr(file_get_contents($file), $fixes + [
            '%%ALT_FR%%' => e($alternates['fr'] ?? url('fr')),
            '%%ALT_EN%%' => e($alternates['en'] ?? url('en')),
            '%%DATE%%' => e($date),
            self::PROTOTYPE_SITE => rtrim(url('/'), '/'),
        ] + $extra);
    }

    /** Fixed page keys by language and slug (resources/chrome/pages.json, from tools/export_chrome.py). */
    public static function pages(): array
    {
        static $pages;

        return $pages ??= json_decode(file_get_contents(resource_path('chrome/pages.json')), true);
    }
}
