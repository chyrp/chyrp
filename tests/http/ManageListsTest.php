<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\Response;
use Chyrp\Tests\TestCase;

/**
 * The Manage lists sort by their headers, only by the columns each page
 * allows, and keep the search, tabs and filters while doing so. Their tops
 * show tabs with counts and say why a list is empty.
 */
final class ManageListsTest extends TestCase {
    private const COLUMNS = [
        'manage_posts'       => ['title', 'posted', 'status', 'author'],
        'manage_pages'       => ['title', 'created', 'updated', 'status', 'author'],
        'manage_users'       => ['name', 'email', 'group', 'joined'],
        'manage_groups'      => ['name', 'members'],
        'manage_comments'    => ['post', 'author', 'added', 'status'],
        'manage_spam'        => ['post', 'author', 'added'],
        'manage_attachments' => ['file', 'to'],
        'manage_category'    => ['name', 'url', 'home'],
        'manage_aggregates'  => ['name', 'feather', 'status', 'author', 'updated'],
    ];

    /** @return int[] */
    private static function rows(Response $response, string $kind): array {
        preg_match_all('~<tr id="'.$kind.'_(\d+)"~', $response->body, $m);
        return array_map('intval', $m[1]);
    }

    private static function document(Response $response): \DOMXPath {
        $document = new \DOMDocument();
        @$document->loadHTML('<?xml encoding="utf-8">'.$response->body);
        return new \DOMXPath($document);
    }

    private function modules(): \Closure {
        $restore = array_map(fn($module) => $this->setModule($module, true), ['comments', 'tags', 'attachments', 'categorize', 'aggregator']);
        return function() use ($restore) {
            array_map(fn($undo) => $undo(), array_reverse($restore));
        };
    }

    public function testEveryHeaderSortsBothWays(): void {
        $restore = $this->modules();

        try {
            foreach (self::COLUMNS as $action => $columns)
                foreach ($columns as $column)
                    foreach (['asc', 'desc'] as $dir) {
                        $response = $this->admin()->get("/admin/?action=$action&sort=$column&dir=$dir");
                        $this->assertCleanResponse($response);

                        $th = self::document($response)->query("//th[@aria-sort][a[contains(@href, 'sort=$column&')]]");
                        $this->assertCount(1, $th, "$action: sorting by $column doesn't mark its header.");
                        $this->assertSame(($dir == 'asc') ? 'ascending' : 'descending', $th->item(0)->getAttribute('aria-sort'));
                    }
        } finally {
            $restore();
        }
    }

    public function testPostsAreNewestFirstByDefault(): void {
        $token = bin2hex(random_bytes(4));
        $old = '2001-02-03 04:05:06';
        $pinned = $this->createPost("Chyrp default pinned-$token", 'Body.', 'public', ['pinned' => 'on', 'created_at' => $old, 'original_time' => $old]);
        $new = $this->createPost("Chyrp default new-$token", 'Body.');

        $response = $this->page($this->admin(), "/admin/?action=manage_posts&query=$token");
        $this->assertSame([$new, $pinned], self::rows($response, 'post'), 'A pinned post came before newer ones in Manage.');
        $this->assertSame(self::rows($response, 'post'),
                          self::rows($this->page($this->admin(), "/admin/?action=manage_posts&query=$token&sort=posted&dir=desc"), 'post'));

        $th = self::document($response)->query('//th[@aria-sort]');
        $this->assertCount(1, $th);
        $this->assertSame('descending', $th->item(0)->getAttribute('aria-sort'));
        $this->assertStringContainsString('sort=posted&dir=asc', $th->item(0)->firstChild->getAttribute('href'));
    }

    public function testPostsSortByTitle(): void {
        $token = bin2hex(random_bytes(4));
        $b = $this->createPost("Chyrp sort b-$token", 'Body.');
        $a = $this->createPost("Chyrp sort a-$token", 'Body.');
        $c = $this->createPost("Chyrp sort c-$token", 'Body.');

        $path = "/admin/?action=manage_posts&query=$token";
        $this->assertSame([$a, $b, $c], self::rows($this->page($this->admin(), "$path&sort=title&dir=asc"), 'post'));
        $this->assertSame([$c, $b, $a], self::rows($this->page($this->admin(), "$path&sort=title&dir=desc"), 'post'));
        $this->assertSame([$a, $b, $c], self::rows($this->page($this->admin(), "$path&sort=title"), 'post'),
                          'A title is sorted A to Z first.');
    }

    public function testUsersSortByName(): void {
        $token = bin2hex(random_bytes(4));
        $b = $this->createUser("chyrpsort{$token}b", 'Member', true);
        $a = $this->createUser("chyrpsort{$token}a", 'Member', true);

        $path = "/admin/?action=manage_users&query=chyrpsort$token";
        $this->assertSame([$a, $b], self::rows($this->page($this->admin(), "$path&sort=name&dir=asc"), 'user'));
        $this->assertSame([$b, $a], self::rows($this->page($this->admin(), "$path&sort=name&dir=desc"), 'user'));
        $this->assertSame([$b, $a], self::rows($this->page($this->admin(), $path), 'user'), 'Without sort= users are listed in the order they joined.');
    }

    public function testUnknownSortsAreIgnored(): void {
        $token = bin2hex(random_bytes(4));
        $this->createPost("Chyrp sort b-$token", 'Body.');
        $this->createPost("Chyrp sort a-$token", 'Body.');

        $path = "/admin/?action=manage_posts&query=$token";
        $plain = self::rows($this->page($this->admin(), $path), 'post');

        foreach (['sort=id', 'sort=title%20DESC', 'sort=created_at;SELECT%201', 'sort[]=title', 'dir=asc'] as $query) {
            $response = $this->admin()->get("$path&$query");
            $this->assertCleanResponse($response);
            $this->assertSame($plain, self::rows($response, 'post'), "$query changed the order.");
        }

        $this->assertSame(array_reverse($plain), self::rows($this->page($this->admin(), "$path&sort=posted&dir=asc"), 'post'));
        $this->assertSame($plain, self::rows($this->page($this->admin(), "$path&sort=posted&dir=sideways"), 'post'),
                          'An unknown direction is the column\'s first one.');
    }

    public function testSortingKeepsTheSearchAndTabs(): void {
        $xpath = self::document($this->page($this->admin(), '/admin/?action=manage_posts&query=chyrp&status=draft&page=1'));
        $href = $xpath->query("//th/a[@class='sort-link'][contains(@href, 'sort=title')]")->item(0)?->getAttribute('href');

        $this->assertNotNull($href, 'The Title header is not a link.');
        parse_str(parse_url($href, PHP_URL_QUERY), $params);
        $this->assertSame(['action' => 'manage_posts', 'query' => 'chyrp', 'status' => 'draft', 'sort' => 'title', 'dir' => 'asc'], $params);

        $xpath = self::document($this->page($this->admin(), '/admin/?action=manage_posts&status=draft&sort=title&dir=desc'));
        $form = '//div[@class="list-top"]//form';
        $this->assertCount(1, $xpath->query("$form//input[@type='hidden'][@name='sort'][@value='title']"), 'The search loses the sorting.');
        $this->assertCount(1, $xpath->query("$form//input[@type='hidden'][@name='dir'][@value='desc']"));
        $this->assertCount(1, $xpath->query("$form//input[@type='hidden'][@name='status'][@value='draft']"), 'The search loses the tab.');
    }

    public function testTabsCountAndFilter(): void {
        $token = bin2hex(random_bytes(4));
        $public = $this->createPost("Chyrp tab public-$token", 'Body.');
        $draft = $this->createPost("Chyrp tab draft-$token", 'Body.', 'draft');

        $xpath = self::document($this->page($this->admin(), "/admin/?action=manage_posts&query=$token"));
        $tabs = [];
        foreach ($xpath->query('//nav[@class="list-tabs"]//a') as $tab)
            $tabs[trim($tab->firstChild->textContent)] = trim($xpath->query('.//span[@class="list-tab-count"]', $tab)->item(0)->textContent);

        $this->assertSame(['All' => '2', 'Published' => '1', 'Drafts' => '1'], $tabs);
        $this->assertSame([$draft], self::rows($this->page($this->admin(), "/admin/?action=manage_posts&query=$token&status=draft"), 'post'));
        $this->assertSame([$public], self::rows($this->page($this->admin(), "/admin/?action=manage_posts&query=$token&status=public"), 'post'));
        $this->assertCount(2, self::rows($this->page($this->admin(), "/admin/?action=manage_posts&query=$token&status=nonsense"), 'post'));
    }

    public function testAnEmptyListSaysWhyAndOffersToClear(): void {
        $xpath = self::document($this->page($this->admin(), '/admin/?action=manage_posts&query=no-such-post-'.bin2hex(random_bytes(4))));

        $this->assertSame(0, $xpath->query('//*[.="Need more detail?" or starts-with(., "Last 25")]')->length);
        $this->assertStringStartsWith('No posts match.', trim($xpath->query('//td[contains(@class, "list-empty-cell")]')->item(0)?->textContent ?? ''));
        $this->assertCount(1, $xpath->query('//td[contains(@class, "list-empty-cell")]//a[@href="?action=manage_posts"]'));
        $this->assertCount(1, $xpath->query('//div[@class="list-chips"]//a[@class="list-chip"]'));
    }

    public function testTheSpamSearchStaysOnSpam(): void {
        $restore = $this->setModule('comments', true);

        try {
            $xpath = self::document($this->page($this->admin(), '/admin/?action=manage_spam'));
            $this->assertCount(1, $xpath->query('//div[@class="list-top"]//form//input[@name="action"][@value="manage_spam"]'));
        } finally {
            $restore();
        }
    }
}
