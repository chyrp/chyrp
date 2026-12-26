<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Stardust's canonical link names the page's own address, and is left out
 * where that address isn't clear (#905; needs admin credentials).
 */
final class CanonicalTest extends TestCase {
    private const SETTINGS = '/admin/?action=content_settings';
    private const ROUTES = '/admin/?action=route_settings';

    /** Sets Posts Per Page, and returns a function that changes it back. */
    private function setPostsPerPage(int $per_page): \Closure {
        $form = new \DOMDocument();
        @$form->loadHTML('<?xml encoding="utf-8">'.$this->page($this->admin(), self::SETTINGS)->body);
        $xpath = new \DOMXPath($form);

        $fields = [];
        foreach ($xpath->query('//form[@id="content_settings"]//input') as $input)
            if ($input->getAttribute('type') != 'checkbox')
                $fields[$input->getAttribute('name')] = $input->getAttribute('value');
            elseif ($input->hasAttribute('checked'))
                $fields[$input->getAttribute('name')] = 'on';
        foreach ($xpath->query('//form[@id="content_settings"]//select') as $select)
            $fields[$select->getAttribute('name')] = $xpath->evaluate('string(.//option[@selected]/@value)', $select);

        $set = fn(array $change) => $this->assertSame(302, $this->admin()->post(self::SETTINGS, $change + $fields)->status);
        $set(['posts_per_page' => (string) $per_page]);
        return fn() => $set([]);
    }

    /** Turns clean URLs on or off, and returns a function that changes it back. */
    private function setCleanUrls(bool $clean): \Closure {
        $form = $this->page($this->admin(), self::ROUTES);
        $before = (bool) preg_match('~<input[^>]* name="clean_urls"[^>]* checked~', $form->body);
        $fields = ['post_url' => $form->inputValue('post_url'), 'hash' => $this->hash()];
        $set = fn(bool $on) => $this->assertSame(302, $this->admin()->post(self::ROUTES, $fields + ($on ? ['clean_urls' => 'on'] : []))->status);
        $set($clean);
        return fn() => $set($before);
    }

    /** The canonical addresses a page names, without the site's own address in front. */
    private function canonical(string $path, int $status = 200): array {
        preg_match_all('~<link rel="canonical" href="([^"]*)"~', $this->page($this->guest(), $path, $status)->body, $m);
        return array_map(fn($href) => preg_replace('~^https?://[^/]+~', '', html_entity_decode($href, ENT_QUOTES)), $m[1]);
    }

    private function nextLink(string $path): string {
        preg_match('~<a\s+rel="next"[^>]*href="([^"]*)"~', $this->page($this->guest(), $path)->body, $m);
        return isset($m[1]) ? preg_replace('~^https?://[^/]+~', '', html_entity_decode($m[1], ENT_QUOTES)) : '';
    }

    private function address(string $path): string {
        return preg_replace('~^https?://[^/]+~', '', (string) $this->guest()->get($path)->header('location'));
    }

    public static function urlModes(): array {
        return ['dirty URLs' => [false], 'clean URLs' => [true]];
    }

    #[DataProvider('urlModes')]
    public function testEachPageNamesItsOwnAddress(bool $clean): void {
        $this->createPost('Canonical older '.bin2hex(random_bytes(4)), 'Words.');
        $newer = $this->createPost('Canonical newer '.bin2hex(random_bytes(4)), 'Words.');
        $this->createPage('Canonical page '.bin2hex(random_bytes(4)), 'Words.');
        $restore = [];

        try {
            $restore[] = $this->setPostsPerPage(1);
            $restore[] = $this->setCleanUrls($clean);
            $post_address = $this->address("/?action=id&id=$newer");
            $this->assertNotSame('', $post_address);
            $this->assertSame([$post_address], $this->canonical($post_address));

            preg_match('~<a href="([^"]*)">Canonical page ~', $this->page($this->guest(), '/')->body, $link);
            $this->assertNotEmpty($link, "The page isn't in the page list.");
            $page_address = preg_replace('~^https?://[^/]+~', '', html_entity_decode($link[1], ENT_QUOTES));
            $this->assertSame([$page_address], $this->canonical($page_address));

            $this->assertSame(['/'], $this->canonical('/'));
            $this->assertSame([], $this->canonical('/?utm_source=x'));
            $this->assertSame([], $this->canonical($clean ? '/no-such-page-'.bin2hex(random_bytes(4)).'/' : '/?action=view&url=no-such-post-'.bin2hex(random_bytes(4)), 404));

            if ($clean) {
                $this->assertSame(['/archive/'], $this->canonical('/archive/'));
                $this->assertSame(['/page/2/'], $this->canonical('/page/2'));
                $this->assertSame(['/page/2/'], $this->canonical('/page/2/'));
                $this->assertSame([], $this->canonical('/archive/?page=2'));
                $this->assertSame([], $this->canonical('/page/2/?utm_source=x'));
                $this->assertSame('/page/2/', $this->nextLink('/'));
                $this->assertSame('/page/2/?utm_source=x', $this->nextLink('/?utm_source=x'));
                $this->assertSame([$page_address], $this->canonical(rtrim($page_address, '/')));
            } else {
                $this->assertSame([], $this->canonical('/?action=archive'));
                $this->assertSame([], $this->canonical('/?page=2'));
                $this->assertSame('/?page=2', $this->nextLink('/'));
            }
        } finally {
            foreach (array_reverse($restore) as $undo)
                $undo();
        }
    }
}
