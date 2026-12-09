<?php

namespace Tests\Feature;

use App\Support\Chrome;
use Tests\TestCase;

/** The menu panel and the three modals wait in <template data-dialog> (DOM weight, Lighthouse TBT); the cookie banner does not. */
class LazyDialogsTest extends TestCase
{
    public function test_footer_dialogs_are_templates_and_the_cookie_banner_is_not(): void
    {
        foreach (['fr', 'en'] as $lang) {
            $html = Chrome::render('footer', $lang);

            $this->assertSame(4, substr_count($html, '<template data-dialog>'), "$lang: four dialogs wrapped");
            $plain = file_get_contents(resource_path("chrome/footer-$lang.html"));
            $this->assertSame(substr_count($plain, '</template>') + 4, substr_count($html, '</template>'), 'the topics popup template was already there');
            foreach (['id="offcanvas"', 'id="search-overlay"', 'id="newsletter-modal"', 'id="login-modal"'] as $id) {
                $this->assertMatchesRegularExpression('#<template data-dialog><div [^>]*'.preg_quote($id, '#').'#', $html, "$lang: $id inside a template");
            }
            // The banner stays a real element after the last template, the footer before the first one.
            $this->assertGreaterThan(strrpos($html, '<template data-dialog>'), strpos($html, 'id="cookie-banner"'));
            $this->assertLessThan(strpos($html, '<template data-dialog>'), strpos($html, 'class="site-footer"'));
            // Nothing was lost: same number of dialog roots and of links as the unwrapped fragment.
            $this->assertSame(substr_count($plain, '<a '), substr_count($html, '<a '));
            $this->assertSame(substr_count($plain, '<div'), substr_count($html, '<div'));
        }
    }

    public function test_fragments_without_the_dialogs_are_left_alone(): void
    {
        $this->assertStringNotContainsString('<template', Chrome::render('header', 'fr'));
    }
}
