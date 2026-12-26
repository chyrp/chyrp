<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/** Core's pages run no inline scripts, so that script-src 'self' works on them (#865; needs admin credentials). */
final class InlineScriptsTest extends TestCase {
    private const MODULE_LINKS_LEFT = ['javascript:likes.toggle(', 'javascript:add_tag('];

    private const ADMIN_PAGES = ['/', '/admin/?action=write_post', '/admin/?action=manage_posts', '/admin/?action=manage_pages',
                                 '/admin/?action=modules', '/admin/?action=feathers', '/admin/?action=general_settings',
                                 '/admin/?action=bookmarklet', '/admin/?action=bookmarklet&done'];

    private function assertNoInlineScripts(string $path, string $body): void {
        $page = \Dom\HTMLDocument::createFromString($body, LIBXML_NOERROR);

        foreach ($page->querySelectorAll('script:not([src])') as $script)
            $this->assertSame('application/json', $script->getAttribute('type'), "$path has an inline script: ".substr($script->textContent, 0, 80));

        foreach ($page->querySelectorAll('*') as $element)
            foreach ($element->attributes as $attribute)
                $this->assertStringStartsNotWith('on', strtolower($attribute->name), "$path has an event handler attribute on <{$element->localName}>.");

        foreach ($page->querySelectorAll('[href]') as $link) {
            $href = trim($link->getAttribute('href'));
            if (stripos($href, 'javascript:') !== 0)
                continue;

            $left = array_filter(self::MODULE_LINKS_LEFT, fn($start) => str_starts_with($href, $start));
            $this->assertNotEmpty($left, "$path links $href.");
        }
    }

    public function testGuestPagesRunNoInlineScripts(): void {
        foreach (['/', '/?action=search&query=a', '/?action=login', '/?action=archive'] as $path)
            $this->assertNoInlineScripts($path, $this->page($this->guest(), $path)->body);
    }

    public function testAdminPagesRunNoInlineScripts(): void {
        foreach (self::ADMIN_PAGES as $path)
            $this->assertNoInlineScripts($path, $this->page($this->admin(), $path)->body);
    }

    public function testTheBookmarkletPagesUseTheirScript(): void {
        foreach (['/admin/?action=bookmarklet', '/admin/?action=bookmarklet&done'] as $path)
            $this->assertMatchesRegularExpression('~<script src="[^"]*/admin/themes/default/bookmarklet\.js\?v=\d+"~', $this->page($this->admin(), $path)->body, $path);

        $done = \Dom\HTMLDocument::createFromString($this->page($this->admin(), '/admin/?action=bookmarklet&done')->body, LIBXML_NOERROR);
        $countdown = $done->getElementById('countdown');
        $this->assertSame('or wait 1 seconds.', $countdown->getAttribute('data-one'));
        $this->assertSame('or wait 2 seconds.', $countdown->getAttribute('data-two'));
        $this->assertNotNull($done->getElementById('close_window'));
    }

    public function testTheSavedColorSchemeComesFromStaticFiles(): void {
        $this->assertMatchesRegularExpression('~<script src="[^"]*/admin/themes/default/color_scheme\.js\?v=\d+"~', $this->page($this->admin(), '/admin/?action=write_post')->body);
        $this->assertStringContainsString('localStorage.getItem("chyrp-admin-theme")', $this->page($this->admin(), '/admin/themes/default/color_scheme.js')->body);
        $this->assertStringContainsString('localStorage.getItem("stardust-theme")', $this->page($this->guest(), '/themes/stardust/javascripts/theme.js')->body);
    }
}
