<?php

namespace App\Support;

/**
 * Per page type stylesheet inlined in the <head> (resources/critical/<type>.css, built by scripts/build-critical-css.mjs):
 * the rules of app.min.css that the page can use. The layout then loads the full app.min.css without blocking the first
 * paint. Safety net: a type without a file, a manifest built from another app.min.css (the prototype was rebuilt and
 * the script not re-run) or a page showing a flash message gets null, and the layout keeps the blocking full stylesheet.
 * Off unless CRITICAL_CSS=true (config cache.critical_css): the measurements did not show a net gain, see docs/IMAGES-ET-CACHE.md.
 */
class CriticalCss
{
    public const DIR = 'resources/critical';

    /** Page type from the body class set by the view (and the media view of a "landing" section), null when not covered. */
    public static function type(?string $bodyClass, ?string $mediaView = null): ?string
    {
        $c = ' '.trim((string) $bodyClass).' ';
        foreach (['home', 'article', 'about', 'contact', 'search', 'legal'] as $t) {
            if (str_contains($c, " page-$t ")) {
                return $t;
            }
        }
        if (! str_contains($c, ' page-cat ')) {
            return null;
        }
        if (str_contains($c, ' page-thematic ')) {
            return 'thematic';
        }
        if (str_contains($c, ' page-archive ')) {
            return 'archive';
        }

        return str_contains($c, ' page-landing ') && $mediaView ? 'landing-'.$mediaView : null;
    }

    /** The inline stylesheet of a type, or null when the full stylesheet must be used instead. */
    public static function for(?string $type): ?string
    {
        if (! config('cache.critical_css') || ! $type || ! preg_match('/^[a-z-]+$/', $type)) {
            return null;
        }
        static $manifest;
        $manifest ??= self::manifest();
        $file = base_path(self::DIR."/$type.css");
        if (! $manifest || ! isset($manifest['types'][$type]) || ! is_file($file)) {
            return null;
        }
        $full = public_path('assets/css/app.min.css');
        static $hash = [];
        $hash[$full] ??= is_file($full) ? md5_file($full) : null;
        if ($hash[$full] === null || $hash[$full] !== ($manifest['source'] ?? null)) {
            return null;
        }
        $css = (string) file_get_contents($file);

        // Font addresses are written from the site root; keep them valid under a sub-folder or an asset host.
        return str_replace('url(/assets/', 'url('.rtrim(asset('assets'), '/').'/', $css);
    }

    private static function manifest(): ?array
    {
        $file = base_path(self::DIR.'/manifest.json');

        return is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
    }
}
