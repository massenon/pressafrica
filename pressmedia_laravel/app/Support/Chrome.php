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

    /** Start of each dialog of the footer fragment: the menu panel and the search, newsletter and login modals. */
    private const DIALOGS = ['<div class="offcanvas" id="offcanvas"', '<div class="modal modal-search" id="search-overlay"', '<div class="modal" id="newsletter-modal"', '<div class="modal" id="login-modal"'];

    /** The cookie banner follows the dialogs and stays in the page: it opens by itself on a first visit. */
    private const AFTER_DIALOGS = '<div class="cookie" id="cookie-banner"';

    /**
     * The four dialogs are hidden until a button opens them, yet they were ~160 elements on every page. They are wrapped in
     * <template data-dialog>: the browser does not build them, and app.js (unpackDialogs) puts them back in the same place
     * on the first opening, so the markup, ids and handlers are the prototype's own. Markup the prototype did not produce
     * (a missing marker) is left untouched.
     */
    private static function lazyDialogs(string $html): string
    {
        $starts = [];
        foreach (self::DIALOGS as $marker) {
            if (($at = strpos($html, $marker)) === false) {
                return $html;
            }
            $starts[] = $at;
        }
        $end = strpos($html, self::AFTER_DIALOGS);
        if ($end === false || $end < max($starts)) {
            return $html;
        }
        sort($starts);
        $starts[] = $end;
        $out = substr($html, 0, $starts[0]);
        for ($i = 0; $i < count($starts) - 1; $i++) {
            $out .= '<template data-dialog>'.rtrim(substr($html, $starts[$i], $starts[$i + 1] - $starts[$i])).'</template>';
        }

        return $out.substr($html, $end);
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

        $html = file_get_contents($file);
        if ($part === 'footer') {
            $html = self::lazyDialogs($html);
        }

        return strtr($html, $fixes + [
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
