<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/** A post has the same ID in an export as in the site's feed, with clean URLs on and off (#586). */
final class ExportIdTest extends TestCase {
    private const ROUTES = '/admin/?action=route_settings';

    private function saveRoutes(array $fields): void {
        $this->assertSame(302, $this->admin()->post(self::ROUTES, $fields + ['hash' => $this->hash()])->status);
    }

    private function exportedId(int $id, string $token): string {
        $zip = tempnam(sys_get_temp_dir(), 'chyrp');
        file_put_contents($zip, $this->admin()->post('/admin/?action=export', ['posts' => 'on', 'filter_posts' => "id:$id"])->body);
        $archive = new \ZipArchive();
        $opened = $archive->open($zip);
        $atom = ($opened === true) ? (string) $archive->getFromName('posts.atom') : '';
        unlink($zip);
        return $this->entryId($atom, $token);
    }

    private function entryId(string $atom, string $token): string {
        $feed = simplexml_load_string($atom);
        $this->assertNotFalse($feed, "The feed isn't valid XML.");
        foreach ($feed->entry as $entry)
            if (str_contains((string) $entry->title, $token))
                return (string) $entry->id;
        $this->fail("The post isn't in the feed.");
    }

    public function testTheIdIsTheOneInTheFeed(): void {
        $routes = new \DOMDocument();
        @$routes->loadHTML($this->page($this->admin(), self::ROUTES)->body);
        $xpath = new \DOMXPath($routes);
        $before = ['post_url' => $xpath->evaluate('string(//input[@name="post_url"]/@value)')]
                + ($xpath->evaluate('boolean(//input[@name="clean_urls"][@checked])') ? ['clean_urls' => 'on'] : []);
        $this->assertNotSame('', $before['post_url']);

        $title = self::marker('export ID');
        $token = self::token($title);
        $id = $this->createPost($title, 'A post to export.');
        try {
            foreach ([[], ['clean_urls' => 'on']] as $clean) {
                $this->saveRoutes(['post_url' => $before['post_url']] + $clean);
                $exported = $this->exportedId($id, $token);
                $this->assertSame($this->entryId($this->page($this->guest(), '/?feed')->body, $token), $exported);
                $this->assertStringNotContainsString('/admin', $exported);
                $this->assertStringContainsString($clean ? "/id/$id" : "id=$id", $exported);
            }
        } finally {
            $this->saveRoutes($before);
            $this->deletePost($id);
        }
    }
}
