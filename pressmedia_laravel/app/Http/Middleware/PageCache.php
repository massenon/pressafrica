<?php

namespace App\Http\Middleware;

use App\Support\CommentGuard;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Symfony\Component\HttpFoundation\Response;

/**
 * Public pages rendered once and served from a file cache to visitors (production showed 2-3 s per page on the shared
 * host, ~45 queries each). Signed-in staff, flash messages and non-HTML answers bypass it. Per-visitor tokens (CSRF,
 * the comment form's signed render time) are put back on every hit. Any content change empties it (AppServiceProvider).
 */
class PageCache
{
    public const TTL = 600;

    private const CSRF = '%%PAGE_CACHE_CSRF%%';

    public function handle(Request $request, Closure $next): Response
    {
        // X-Page-Cache says what happened on every public page: hit, miss, off (PAGE_CACHE=false), bypass (staff, flash
        // message, validation errors, non-GET) or error (the store is not writable). A page without the header means this
        // middleware did not run at all, which is how an old deploy or a stale config cache shows up in production.
        if (($why = $this->bypassReason($request)) !== null) {
            return $this->tag($next($request), $why);
        }
        $key = $this->key($request);
        try {
            $html = Cache::store('pages')->get($key);
        } catch (\Throwable $e) {
            report($e);

            return $this->tag($next($request), 'error');
        }
        if (is_string($html)) {
            return $this->tag(response($this->personalise($html), 200, ['Content-Type' => 'text/html; charset=UTF-8']), 'hit');
        }

        $response = $next($request);
        $state = 'bypass';   // errors, redirects and non-HTML answers are never stored
        if ($response->getStatusCode() === 200 && str_starts_with((string) $response->headers->get('Content-Type'), 'text/html')) {
            try {
                Cache::store('pages')->put($key, str_replace(csrf_token(), self::CSRF, (string) $response->getContent()), self::TTL);
                $state = 'miss';
            } catch (\Throwable $e) {
                report($e);
                $state = 'error';
            }
        }

        return $this->tag($response, $state);
    }

    private function tag(Response $response, string $state): Response
    {
        $response->headers->set('X-Page-Cache', $state);

        return $response;
    }

    /** Empties the cache: a new version makes every stored page unreachable; old files are pruned daily. */
    public static function flush(): void
    {
        $store = Cache::store('pages');
        $store->forever('version', (int) $store->get('version', 0) + 1);
    }

    /** Deletes stored pages older than a day (scheduled): entries of past versions are never read again. */
    public static function prune(): int
    {
        $dir = config('cache.stores.pages.path');
        $n = 0;
        foreach (is_dir($dir) ? File::allFiles($dir) : [] as $f) {
            if ($f->getMTime() < time() - 86400 && $f->getFilename() !== '.gitignore') {
                File::delete($f->getPathname());
                $n++;
            }
        }

        return $n;
    }

    /**
     * Path plus only the query parameters that change the HTML (page, reply). Campaign and click-id parameters
     * (utm_*, fbclid, gclid...) all share the one stored page instead of each adding an entry, and ?reply= is bounded
     * to a number so it cannot be used to fill the cache with arbitrary strings.
     */
    private function key(Request $request): string
    {
        $keep = [];
        if (($page = (int) $request->query('page')) > 1) {
            $keep['page'] = $page;
        }
        if (($reply = (int) $request->query('reply')) > 0) {
            $keep['reply'] = $reply;
        }

        return 'page:'.Cache::store('pages')->get('version', 0).':'.sha1($request->getPathInfo().'?'.http_build_query($keep));
    }

    /** Null when the page may be stored and served from the cache, else the X-Page-Cache value to report. */
    private function bypassReason(Request $request): ?string
    {
        if (! config('cache.pages_enabled')) {
            return 'off';
        }
        $personal = ! $request->isMethod('GET') || $request->user() !== null
            || ! empty($request->session()->get('_flash.old')) || $request->session()->has('errors');

        return $personal ? 'bypass' : null;
    }

    private function personalise(string $html): string
    {
        $html = str_replace(self::CSRF, csrf_token(), $html);

        // CommentGuard rejects forms filled in under 3 s after render; give each visitor a fresh render time.
        return preg_replace_callback('/(name="ft" value=")[^"]*(")/', fn ($m) => $m[1].CommentGuard::token().$m[2], $html);
    }
}
