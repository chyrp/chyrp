<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\Client;
use Chyrp\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/** The links on a 404 page are the site's, also when a module's controller refused the address (#693). */
final class NotFoundLinksTest extends TestCase {
    private const ROUTES = '/admin/?action=route_settings';

    /** Turns clean URLs on or off, and returns a function that changes it back. */
    private function setCleanUrls(bool $clean): \Closure {
        $form = $this->page($this->admin(), self::ROUTES);
        $before = (bool) preg_match('~<input[^>]* name="clean_urls"[^>]* checked~', $form->body);
        $fields = ['post_url' => $form->inputValue('post_url'), 'hash' => $this->hash()];
        $set = fn(bool $on) => $this->assertSame(302, $this->admin()->post(self::ROUTES, $fields + ($on ? ['clean_urls' => 'on'] : []))->status);

        $set($clean);
        return fn() => $set($before);
    }

    /** The addresses in a 404 page's links and forms. */
    private function links(Client $client, string $address): array {
        preg_match_all('~<(?:a|link|form)\b[^>]* (?:href|action)="([^"]*)"~', $this->page($client, $address, 404)->body, $links);
        return $links[1];
    }

    public static function urlModes(): array {
        return ['query URLs' => [false], 'clean URLs' => [true]];
    }

    #[DataProvider('urlModes')]
    public function testAControllerWithABase(bool $clean): void {
        if (!str_contains($this->page($this->admin(), '/admin/?action=modules')->body, 'module=test_base&amp;'))
            $this->markTestSkipped('Needs the module in tests/modules/test_base, which tests/site.sh copies to the test site.');

        $title = self::marker('not found');
        $token = self::token($title);
        $this->createPage($title, 'A page in the sidebar.');
        $undo = [$this->setModule('test_base', true), $this->setModule('tags', true), $this->setCleanUrls($clean)];
        $this->createPost($title, 'A post in the archives.', 'public', ['tags' => "refused$token"]);
        $guest = $this->guest();

        try {
            $expected = $this->links($guest, "/missing-$token/");
            $login = $guest->url($clean ? '/login/' : '/?action=login');
            $this->assertContains($login, $expected);
            foreach ($clean ? ["-$token/", "/tag/refused$token/", '/archive/2'] : ["=page&amp;url=chyrp-test-not-found-$token", "=tag&amp;name=refused$token", '=archive&amp;year=2'] as $part)
                $this->assertStringContainsString($part, implode("\n", $expected), 'The sidebar has too few links to compare.');

            $this->assertSame($expected, $this->links($guest, '/test_base/'));
            $this->assertSame($expected, $this->links($guest, '/test_base/?action=index'));
            $this->assertSame($this->links($guest, "/missing-$token/?name=other"), $this->links($guest, '/test_base/tag/?name=other'));
            $this->assertSame($this->links($guest, '/?action=missing'), $this->links($guest, '/test_base/'));
            $this->assertContains($guest->url($clean ? '/controls/' : '/?action=controls'), $this->links($this->admin(), '/test_base/'));
        } finally {
            foreach ($undo as $restore)
                $restore();
        }
    }
}
