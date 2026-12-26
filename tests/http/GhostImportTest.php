<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\Response;
use Chyrp\Tests\TestCase;

/**
 * Import → Ghost brings in the posts, pages, tags and authors of Ghost's JSON
 * export, in the 5.x shape and the older one (#890). The exports are in
 * tests/fixtures/. The Tags module is enabled for each test if it isn't.
 */
final class GhostImportTest extends TestCase {
    private bool $enabled_here = false;

    protected function setUp(): void {
        if (str_contains($this->page($this->admin(), '/admin/?action=modules')->body, 'action=disable&amp;module=tags&amp;'))
            return;

        $response = $this->admin()->get('/admin/?action=enable&module=tags&hash='.$this->hash());
        $this->assertSame(302, $response->status, "The Tags module couldn't be enabled.");
        $this->enabled_here = true;
    }

    protected function tearDown(): void {
        if ($this->enabled_here)
            $this->assertSame(302, $this->admin()->get('/admin/?action=disable&module=tags&hash='.$this->hash())->status,
                              "The Tags module couldn't be disabled again.");
    }

    public function testAGhost5ExportIsImported(): void {
        $token = bin2hex(random_bytes(4));
        $page = $this->import('ghost-5.json', $token, 'https://old.example.test/');
        $this->assertStringContainsString('Imported 6 posts and 2 pages from Ghost.', $page->body);

        $posts = $this->found('post', $token);
        $pages = $this->found('page', $token);
        $users = $this->users($token);
        try {
            $this->assertSame(["Ghost draft $token", "Ghost members $token", "Ghost odd slug $token", "Ghost paid scheduled $token",
                               "Ghost published $token", "Ghost scheduled $token"], self::sorted($posts));
            $this->assertSame(["Ghost draft page $token", "Ghost page $token"], self::sorted($pages));
            $this->assertSame(["ghost-owner-$token", "jane-$token"], self::sorted($users));

            $published = $this->exported('posts', array_search("Ghost published $token", $posts));
            $this->assertSame('public', $published['status']);
            $this->assertSame("ghost-published-$token", $published['url']);
            $this->assertSame('1', $published['pinned']);
            $this->assertSame("jane-$token", $published['login']);
            $this->assertSame(gmmktime(10, 20, 30, 1, 3, 2024), $published['published']);

            $guest = $this->guest();
            $view = $guest->get("/?action=view&url=ghost-published-$token");
            $this->assertCleanResponse($view);
            $this->assertStringContainsString("Published body $token", $view->body);
            $this->assertStringContainsString('src="https://old.example.test/content/images/2024/01/photo.jpg"', $view->body);
            $this->assertStringContainsString("<figure><img src=\"https://old.example.test/content/images/2024/01/feature.jpg\" alt=\"Alt $token\"></figure>", $view->body);
            $this->assertStringContainsString("href=\"https://old.example.test/ghost-page-$token/\"", $view->body);
            $this->assertStringNotContainsString('__GHOST_URL__', $view->body);

            $tags = $this->storedTags(array_search("Ghost published $token", $posts));
            $this->assertStringContainsString("News $token", $tags);
            $this->assertStringContainsString("Travel & Food $token", $tags);
            $this->assertStringNotContainsString('#', $tags);

            foreach (["Ghost draft $token" => ['draft', "ghost-draft-$token"],
                      "Ghost scheduled $token" => ['scheduled', "ghost-scheduled-$token"],
                      "Ghost members $token" => ['registered_only', "ghost-members-$token"],
                      "Ghost paid scheduled $token" => ['draft', "ghost-paid-$token"],
                      "Ghost odd slug $token" => ['draft', "ghost-oddslug-$token"]] as $title => [$status, $url]) {
                $saved = $this->exported('posts', array_search($title, $posts));
                $this->assertSame($status, $saved['status'], $title);
                $this->assertSame($url, $saved['url'], $title);
                $this->assertStringNotContainsString("body $token", $guest->get("/?action=view&url=$url")->body, "Guests see $title.");
            }

            $draft = $this->exported('posts', array_search("Ghost draft $token", $posts));
            $this->assertStringContainsString("Plain first line $token &amp; more.", html_entity_decode($draft['content']));
            $this->assertSame("ghost-owner-$token", $draft['login']);

            $public = $guest->get("/?action=page&url=ghost-page-$token");
            $this->assertCleanResponse($public);
            $this->assertStringContainsString("Page body $token", $public->body);
            $this->assertStringNotContainsString("Draft page body $token", $guest->get("/?action=page&url=ghost-draft-page-$token")->body);
        } finally {
            foreach (array_keys($posts) as $id)
                $this->deletePost($id);
            foreach (array_keys($pages) as $id)
                $this->deletePage($id);
            foreach (array_keys($users) as $id)
                $this->deleteUser($id);
        }
    }

    public function testAnOlderExportIsImported(): void {
        $token = bin2hex(random_bytes(4));
        $page = $this->import('ghost-0.json', $token, 'https://old.example.test');
        $this->assertStringContainsString('Imported 2 posts and 1 page from Ghost.', $page->body);

        $posts = $this->found('post', $token);
        $pages = $this->found('page', $token);
        $users = $this->users($token);
        try {
            $this->assertSame(["Old Ghost draft $token", "Old Ghost post $token"], self::sorted($posts));
            $this->assertSame(["Old Ghost page $token"], array_values($pages));

            $post = $this->exported('posts', array_search("Old Ghost post $token", $posts));
            $this->assertSame('public', $post['status']);
            $this->assertSame('1', $post['pinned']);
            $this->assertSame("old-ghost-post-$token", $post['url']);
            $this->assertSame(1388318310, $post['published']);
            $this->assertSame("Getting Started $token", $this->storedTags(array_search("Old Ghost post $token", $posts)));
            $this->assertStringContainsString('<figure><img src="https://old.example.test/content/images/old.png" alt=""></figure>',
                                              $this->guest()->get("/?action=view&url=old-ghost-post-$token")->body);

            $this->assertSame('draft', $this->exported('posts', array_search("Old Ghost draft $token", $posts))['status']);
            $this->assertStringContainsString("Old page body $token", $this->guest()->get("/?action=page&url=old-ghost-page-$token")->body);
        } finally {
            foreach (array_keys($posts) as $id)
                $this->deletePost($id);
            foreach (array_keys($pages) as $id)
                $this->deletePage($id);
            foreach (array_keys($users) as $id)
                $this->deleteUser($id);
        }
    }

    public function testAGhost3ExportGetsTheOldAddressForItsFiles(): void {
        $token = bin2hex(random_bytes(4));
        $page = $this->import('ghost-3.json', $token, 'https://old.example.test');
        $this->assertStringContainsString('Imported 1 post and 1 page from Ghost.', $page->body);

        $posts = $this->found('post', $token);
        $pages = $this->found('page', $token);
        $users = $this->users($token);
        try {
            $view = $this->guest()->get("/?action=view&url=ghost-three-$token");
            $this->assertCleanResponse($view);
            foreach (['<figure><img src="https://old.example.test/content/images/2020/01/feature.jpg" alt=""></figure>',
                      '<a href="https://old.example.test/content/files/2020/01/notes.pdf">Notes</a>',
                      '<img src="https://old.example.test/content/images/2020/01/photo.jpg"',
                      'srcset="https://old.example.test/content/images/size/w600/2020/01/photo.jpg 600w, https://old.example.test/content/images/size/w1000/2020/01/photo.jpg 1000w',
                      '<a href="/about/">About</a>',
                      '<a href="//cdn.example.test/content/x.js">CDN</a>'] as $part)
                $this->assertStringContainsString($part, $view->body);

            $this->assertStringContainsString('<figure><img src="https://images.example.test/page.jpg" alt=""></figure>',
                                              $this->guest()->get("/?action=page&url=ghost-three-page-$token")->body);
        } finally {
            foreach (array_keys($posts) as $id)
                $this->deletePost($id);
            foreach (array_keys($pages) as $id)
                $this->deletePage($id);
            foreach (array_keys($users) as $id)
                $this->deleteUser($id);
        }
    }

    public function testFilesThatCantBeImportedAreRefused(): void {
        $token = bin2hex(random_bytes(4));
        $ghost = str_replace('TOKEN', $token, file_get_contents(__DIR__.'/../fixtures/ghost-5.json'));
        $three = str_replace('TOKEN', $token, file_get_contents(__DIR__.'/../fixtures/ghost-3.json'));

        foreach (['not Ghost' => ['{"posts":[{"title":"x"}]}', '', 'This file is not a Ghost export.'],
                  'not JSON' => ['<rss></rss>', '', 'This file is not a Ghost export.'],
                  'no address' => [$ghost, '', 'Ghost left its own address out of this export. Fill in the old address.'],
                  'no address for files at the root' => [$three, '', 'Ghost left its own address out of this export. Fill in the old address.'],
                  'a bad address' => [$ghost, 'javascript:alert(1)', 'The old address must be a web address']] as $case => [$file, $address, $message]) {
            $response = $this->admin()->post('/admin/?action=import_ghost', [
                'hash' => $this->hash(), 'ghost_url' => $address,
                'json_file' => new \CURLStringFile($file, 'ghost.json', 'application/json'),
            ]);
            $this->assertSame(302, $response->status, $case);
            $this->assertStringContainsString('source=ghost', (string) $response->header('location'), $case);

            $page = $this->admin()->follow($response);
            $this->assertCleanResponse($page);
            $this->assertMatchesRegularExpression('~<details name="import-source" id="import-ghost" open>.*?<p class="message boo" role="alert">'.
                                                  preg_quote($message, '~').'~s', $page->body, $case);
        }

        $this->assertSame([], $this->found('post', $token), 'A refused file left posts behind.');

        $response = $this->admin()->post('/admin/?action=import_ghost', ['hash' => $this->hash(), 'ghost_url' => '']);
        $this->assertStringContainsString('Choose a Ghost export file.', $this->admin()->follow($response)->body);
    }

    private function import(string $fixture, string $token, string $address = ''): Response {
        $response = $this->admin()->post('/admin/?action=import_ghost', [
            'hash' => $this->hash(), 'ghost_url' => $address,
            'json_file' => new \CURLStringFile(str_replace('TOKEN', $token, file_get_contents(__DIR__."/../fixtures/$fixture")),
                                               'ghost.json', 'application/json'),
        ]);
        $this->assertSame([], $response->phpErrors(), 'PHP errors importing from Ghost.');
        $this->assertSame(302, $response->status, "Importing from Ghost didn't finish: ".substr(strip_tags($response->body), 0, 500));
        $this->assertStringContainsString('source=ghost', (string) $response->header('location'));

        $page = $this->admin()->follow($response);
        $this->assertCleanResponse($page);
        return $page;
    }

    /** The posts or pages in Manage whose titles hold the token, as id => title. */
    private function found(string $type, string $token): array {
        preg_match_all('~<tr id="'.$type.'_(\d+)"[^>]*>\s*<td class="main"><a [^>]*>([^<]*'.$token.')</a>~',
                       $this->page($this->admin(), "/admin/?action=manage_{$type}s&query=$token")->body, $matches);

        return array_combine(array_map('intval', $matches[1]), array_map('html_entity_decode', $matches[2]));
    }

    /** The users in Manage whose logins hold the token, as id => login. */
    private function users(string $token): array {
        preg_match_all('~<tr id="user_(\d+)"[^>]*>(?:(?!</tr>).)*?\(([^()<\s]*'.$token.')\)~s',
                       $this->page($this->admin(), "/admin/?action=manage_users&query=$token")->body, $matches);

        return array_combine(array_map('intval', $matches[1]), $matches[2]);
    }

    private static function sorted(array $values): array {
        sort($values);
        return $values;
    }

    private function storedTags(int $post): string {
        return html_entity_decode((string) $this->page($this->admin(), "/admin/?action=edit_tags&id=$post")->inputValue('tags'), ENT_QUOTES);
    }

    /** What an export of a post or page says of it. */
    private function exported(string $type, int $id): array {
        $zip = tempnam(sys_get_temp_dir(), 'chyrp');
        file_put_contents($zip, $this->admin()->post('/admin/?action=export', [$type => 'on', "filter_$type" => "id:$id"])->body);
        $archive = new \ZipArchive();
        $this->assertTrue($archive->open($zip) === true, "The export isn't a zip.");
        $feed = simplexml_load_string((string) $archive->getFromName("$type.atom"));
        $archive->close();
        unlink($zip);

        $this->assertNotFalse($feed, "The $type export isn't XML.");
        $this->assertCount(1, $feed->entry);
        $entry = $feed->entry[0];
        $chyrp = $entry->children('http://chyrp.net/export/1.0/');

        return ['status'    => (string) $chyrp->status,
                'url'       => (string) $chyrp->url,
                'pinned'    => (string) $chyrp->pinned,
                'published' => strtotime((string) $entry->published),
                'login'     => (string) $entry->author->children('http://chyrp.net/export/1.0/')->login,
                'content'   => (string) $entry->content->asXML()];
    }
}
