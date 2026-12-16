<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/** Stylesheets and scripts of the site and the admin have a version, load with it, and gz.php answers 304 for a current copy. */
final class AssetVersionsTest extends TestCase {
    /** @return string[] The addresses of a page's stylesheets and scripts. */
    private function assets(string $body): array {
        preg_match_all('~<(?:link rel="stylesheet" href|script src)="([^"]+)"~', $body, $matches);
        return array_map('html_entity_decode', $matches[1]);
    }

    private function assertVersioned(array $assets): void {
        $this->assertNotEmpty($assets);
        foreach ($assets as $url) {
            if (!str_contains($url, '/includes/') and !str_contains($url, '/themes/') and !str_contains($url, '/modules/') and !str_contains($url, '/feathers/'))
                continue;
            $this->assertMatchesRegularExpression('~\.(css|js|php)(\?|\?[^?]*&)v=\d{9,}$~', $url);
            $this->assertSame(200, $this->admin()->get($url)->status, $url);
        }
    }

    public function testTheSitesFilesHaveAVersion(): void {
        $assets = $this->assets($this->page($this->guest(), '/')->body);
        $this->assertNotEmpty(preg_grep('~/themes/[^?]+\.css\?v=~', $assets), 'The theme has no stylesheet.');
        $this->assertNotEmpty(preg_grep('~gz\.php\?file=jquery\.js&v=~', $assets));
        $this->assertVersioned($assets);
    }

    public function testTheAdminsFilesHaveAVersion(): void {
        foreach (['write_post', 'bookmarklet', 'manage_posts'] as $action)
            $this->assertVersioned($this->assets($this->page($this->admin(), "/admin/?action=$action")->body));
    }

    /** @return array{int, string} */
    private function conditional(string $date): array {
        $client = $this->guest();
        $client->sendHeader("If-Modified-Since: $date");
        $response = $client->get('/includes/lib/gz.php?file=jquery.js');
        return [$response->status, substr($response->body, 0, 100)];
    }

    public function testACurrentCopyIsntSentAgain(): void {
        $response = $this->guest()->get('/includes/lib/gz.php?file=jquery.js&v=1');
        $this->assertSame(200, $response->status);
        $modified = $response->header('last-modified');
        $this->assertMatchesRegularExpression('~^\w{3}, \d\d \w{3} \d{4} [\d:]{8} GMT$~', $modified);

        $again = $this->conditional($modified);
        $this->assertSame([304, ''], $again);
        $this->assertSame(200, $this->conditional('Mon, 01 Jan 2001 00:00:00 GMT')[0]);
        $this->assertSame(200, $this->conditional('nonsense')[0]);
    }
}
