{{-- Public layout: the prototype's <head>, chrome (resources/chrome, from tools/export_chrome.py) and assets (php artisan site:assets). --}}
@php($lang = app()->getLocale())
<!doctype html>
<html lang="{{ $lang }}" data-theme="light">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $meta['title'] }}</title>
<meta name="description" content="{{ $meta['description'] }}">
<meta name="robots" content="{{ ($meta['robots'] ?? null) ?: 'index,follow,max-image-preview:large,max-snippet:-1,max-video-preview:-1' }}">
<link rel="canonical" href="{{ $meta['canonical'] }}">
@foreach ($alternates as $l => $href)
<link rel="alternate" hreflang="{{ $l }}" href="{{ $href }}">
@endforeach
@if ($alternates)
<link rel="alternate" hreflang="x-default" href="{{ $alternates['fr'] ?? reset($alternates) }}">
@endif
@if (! empty($meta['prev']))<link rel="prev" href="{{ $meta['prev'] }}">
@endif
@if (! empty($meta['next']))<link rel="next" href="{{ $meta['next'] }}">
@endif
@if (\App\Support\Settings::get('rssFeed'))<link rel="alternate" type="application/rss+xml" title="Africa Global Press ({{ strtoupper($lang) }})" href="{{ url($lang.'/feed.xml') }}">
@endif
@php($og = isset($meta['image']) ? ['image' => $meta['image'], 'width' => $meta['image_w'] ?? null, 'height' => $meta['image_h'] ?? null, 'alt' => $meta['image_alt'] ?? $meta['title']] : \App\Support\Assets::ogDefault())
<meta property="og:site_name" content="Africa Global Press">
<meta property="og:type" content="{{ $meta['og_type'] ?? 'website' }}">
<meta property="og:title" content="{{ $meta['title'] }}">
<meta property="og:description" content="{{ $meta['description'] }}">
<meta property="og:url" content="{{ $meta['canonical'] }}">
<meta property="og:locale" content="{{ __('site.og_locale') }}">
<meta property="og:locale:alternate" content="{{ __('site.og_locale_alt') }}">
<meta property="og:image" content="{{ $og['image'] }}">
@if ($og['width'] && $og['height'])<meta property="og:image:width" content="{{ $og['width'] }}">
<meta property="og:image:height" content="{{ $og['height'] }}">
@endif
<meta property="og:image:alt" content="{{ $og['alt'] }}">
@stack('meta')
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:site" content="@africaglobalpress">
<meta name="twitter:title" content="{{ $meta['title'] }}">
<meta name="twitter:description" content="{{ $meta['description'] }}">
<meta name="twitter:image" content="{{ $og['image'] }}">
<meta name="twitter:image:alt" content="{{ $og['alt'] }}">
<meta name="theme-color" content="{{ \App\Support\Settings::get('pwaTheme') }}">
<meta name="color-scheme" content="light dark">
@if (\App\Support\Settings::get('pwa'))<link rel="manifest" href="/manifest.webmanifest">@endif
<link rel="icon" href="/assets/icons/favicon.ico?v=2" sizes="48x48">
<link rel="icon" href="/assets/icons/favicon.svg?v=2" type="image/svg+xml" sizes="any">
<link rel="icon" href="/assets/icons/favicon-32.png?v=2" type="image/png" sizes="32x32">
<link rel="apple-touch-icon" href="/assets/icons/apple-touch-icon.png?v=2">
<link rel="preload" href="/assets/fonts/Alegreya-normal-400-latin.woff2" as="font" type="font/woff2" crossorigin>
<link rel="preload" href="/assets/fonts/EncodeSans-normal-400-latin.woff2" as="font" type="font/woff2" crossorigin>
@stack('preload')
{{-- Page type stylesheet (scripts/build-critical-css.mjs), inlined; none for a type without file, a stale manifest or a page
     showing a message: those keep the blocking full stylesheet. --}}
@php($fullCss = \App\Support\Assets::v('/assets/css/app.min.css'))
@php($critType = (($critical ?? true) === false || ($errors ?? null)?->any() || session()->hasOldInput() || session()->has('status')) ? null : \App\Support\CriticalCss::type($bodyClass ?? null, $mediaView ?? null))
@php($crit = \App\Support\CriticalCss::for($critType))
@if ($crit !== null)
<style data-critical="{{ $critType }}" data-turbo-track="dynamic">{!! $crit !!}</style>
@else
<link rel="stylesheet" href="{{ $fullCss }}">
@endif
{{-- Small Laravel-only stylesheet inlined: one render-blocking request less (Lighthouse mobile). --}}
<style id="agp-cm">{!! file_get_contents(public_path('css/agp-comments.css')) !!}</style>
@if ($crit !== null)
{{-- Full stylesheet: kept off the critical path. The page type sheet above already styles everything this page can show,
     and parsing the 79 kB again plus restyling the whole document right after the first paint is a 600 ms long task on a
     throttled phone (measured: TBT up). It is requested when the visitor first touches, types or scrolls (once the browser is
     idle) or when Turbo starts a visit, and inserted before the comments sheet (same cascade order as the blocking
     version). Until then Turbo swaps the page type sheets (data-turbo-track="dynamic"); once the full one is in, the
     page type sheets are dropped. Turbo never removes a stylesheet, so it stays for every later visit. The script is identical
     on every page, so Turbo does not run it twice. --}}
<script>(function(d,w){var h=d.head,l,ok=0,E=["pointerdown","keydown","touchstart","scroll"];function rm(){d.querySelectorAll("style[data-critical]").forEach(function(s){s.remove()})}function go(){if(l)return;E.forEach(function(e){w.removeEventListener(e,idle,true)});d.removeEventListener("turbo:before-fetch-request",go);l=d.createElement("link");l.rel="stylesheet";l.href={!! json_encode($fullCss) !!};l.onload=function(){ok=1;rm()};h.insertBefore(l,d.getElementById("agp-cm"))}function idle(){(w.requestIdleCallback||w.setTimeout)(go,{timeout:1500})}E.forEach(function(e){w.addEventListener(e,idle,{capture:true,passive:true})});d.addEventListener("turbo:before-fetch-request",go);new MutationObserver(function(){if(ok)rm()}).observe(h,{childList:true})})(document,window)</script>
<noscript><link rel="stylesheet" href="{{ $fullCss }}"></noscript>
@endif
{{-- Light by default; the visitor's saved choice wins; the OS preference is never read (INV-07). --}}
<script>(function(d){try{var t=localStorage.getItem("agp-theme");d.setAttribute("data-theme",t==="dark"?"dark":"light")}catch(e){d.setAttribute("data-theme","light")}d.classList.add("js")})(document.documentElement)</script>
<script src="{{ \App\Support\Assets::v('/assets/js/vendor/turbo.min.js') }}" defer></script>
<meta name="turbo-prefetch" content="true">
<meta name="view-transition" content="same-origin">
<meta name="csrf-token" content="{{ csrf_token() }}">
<script type="application/ld+json">{!! json_encode(['@context' => 'https://schema.org', '@type' => 'WebSite', '@id' => url('/').'/#website', 'url' => url($lang), 'name' => 'Africa Global Press', 'inLanguage' => $lang, 'publisher' => ['@id' => url('/').'/#org']], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
<script type="application/ld+json">{!! json_encode(['@context' => 'https://schema.org', '@type' => 'Organization', '@id' => url('/').'/#org', 'name' => 'Africa Global Press', 'url' => url('/').'/', 'logo' => ['@type' => 'ImageObject', 'url' => url('assets/img/site/logo-860.webp'), 'width' => 607, 'height' => 411], 'sameAs' => ['https://www.facebook.com/africaglobalpress', 'https://x.com/africaglobalpress', 'https://www.instagram.com/africaglobalpress/', 'https://www.pinterest.com/africaglobalpress/']], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
@stack('jsonld')
@if (\App\Support\Settings::get('ga4Enabled') && ($ga = \App\Support\Settings::get('ga4MeasurementId')))
{{-- GA4 (off by default, Q7): denied until the visitor accepts "analytics" in the cookie banner; the prototype's app.js
     then loads the library (data-consent-cat). One page_view per Turbo visit, none before consent. --}}
<script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments)}gtag('consent','default',{analytics_storage:'denied',ad_storage:'denied',ad_user_data:'denied',ad_personalization:'denied'});
(function(){var on=false,id=@json($ga);function pv(){gtag('event','page_view',{page_location:location.href,page_title:document.title})}
document.addEventListener('agp:consent',function(e){if(on||!e.detail||!e.detail.analytics)return;on=true;gtag('consent','update',{analytics_storage:'granted'});gtag('js',new Date());gtag('config',id,{anonymize_ip:true,send_page_view:false});pv()});
document.addEventListener('turbo:load',function(){if(on)pv()})})();</script>
<script type="text/plain" data-consent-cat="analytics" data-src="https://www.googletagmanager.com/gtag/js?id={{ $ga }}"></script>
@endif
</head>
<body class="{{ $bodyClass ?? '' }}" id="top" data-lang="{{ $lang }}" data-home="/{{ $lang }}"@if (\App\Support\Settings::get('pwa')) data-sw="/sw.js"@endif>
{!! \App\Support\Chrome::render('sprite', $lang) !!}
@php($navMarkers = \App\Support\Navigation::markers($lang))
{!! \App\Support\Chrome::render('header', $lang, $alternates, $navMarkers) !!}
@yield('after_header')
<main id="main" tabindex="-1">
@yield('main')
</main>
{!! \App\Support\Chrome::render('footer', $lang, $alternates, $navMarkers) !!}
<script src="{{ \App\Support\Assets::v('/assets/js/app.js') }}" defer></script>
<script src="{{ \App\Support\Assets::v('/js/agp-server.js') }}" defer></script>
</body>
</html>
