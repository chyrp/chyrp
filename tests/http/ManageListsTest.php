<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\Response;
use Chyrp\Tests\TestCase;

/**
 * The Manage lists sort by their headers, only by the columns each page
 * allows, and keep the search while doing so. Their searches suggest
 * name:value pairs, and they say why a list is empty.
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
        'manage_tags'        => ['title', 'posted'],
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

    public function testSortingKeepsTheSearch(): void {
        $xpath = self::document($this->page($this->admin(), '/admin/?action=manage_posts&query=chyrp%20status:draft&page=1'));
        $href = $xpath->query("//th/a[@class='sort-link'][contains(@href, 'sort=title')]")->item(0)?->getAttribute('href');

        $this->assertNotNull($href, 'The Title header is not a link.');
        parse_str(parse_url($href, PHP_URL_QUERY), $params);
        $this->assertSame(['action' => 'manage_posts', 'query' => 'chyrp status:draft', 'sort' => 'title', 'dir' => 'asc'], $params);

        $xpath = self::document($this->page($this->admin(), '/admin/?action=manage_posts&query=status:draft&sort=title&dir=desc'));
        $form = '//div[@class="list-top"]//form';
        $this->assertCount(1, $xpath->query("$form//input[@type='hidden'][@name='sort'][@value='title']"), 'The search loses the sorting.');
        $this->assertCount(1, $xpath->query("$form//input[@type='hidden'][@name='dir'][@value='desc']"));
        $this->assertCount(1, $xpath->query("$form//input[@name='query'][@value='status:draft']"));
    }

    public function testTheSearchSuggestsOnlyNameValuePairs(): void {
        $token = bin2hex(random_bytes(4));
        $public = $this->createPost("Chyrp status public-$token", 'Body.');
        $draft = $this->createPost("Chyrp status draft-$token", 'Body.', 'draft');

        $xpath = self::document($this->page($this->admin(), "/admin/?action=manage_posts&query=$token"));
        $this->assertSame(0, $xpath->query('//nav[@class="list-tabs"]|//div[@class="list-top"]//details|//div[@class="list-top"]//select')->length,
                          'The tabs or More filters are still there.');
        $options = $xpath->query('//ul[@id="list-suggest"]/li');
        $this->assertGreaterThan(0, $options->length);

        foreach ($options as $option)
            $this->assertMatchesRegularExpression('/^[a-z_]+:\S+( [a-z_]+:\S+)*$/', $option->getAttribute('data-token'));

        $tokens = array_map(fn($option) => $option->getAttribute('data-token'), iterator_to_array($options));
        foreach (['status:draft', 'status:private', 'status:registered_only', 'author:me'] as $expected)
            $this->assertContains($expected, $tokens);

        $this->assertNotEmpty(array_filter($tokens, fn($token) => str_contains($token, ' month:')), 'The months are not suggested.');

        $response = $this->page($this->admin(), "/admin/?action=manage_posts&query=$token%20status:draft");
        $this->assertSame([$draft], self::rows($response, 'post'));
        $this->assertCount(1, self::document($response)->query('//div[@class="list-chips"]//a[@class="list-chip"][starts-with(normalize-space(.), "status:draft")]'));
        $this->assertSame([$public], self::rows($this->page($this->admin(), "/admin/?action=manage_posts&query=$token%20status:public"), 'post'));
        $this->assertSame([], self::rows($this->page($this->admin(), "/admin/?action=manage_posts&query=$token%20status:nonsense"), 'post'));
    }

    public function testTheBottomPagerMatchesTheTopOne(): void {
        $token = bin2hex(random_bytes(4));
        for ($i = 0; $i <= 25; $i++)
            $this->createPost("Chyrp pager $i-$token", 'Body.');

        $xpath = self::document($this->page($this->admin(), "/admin/?action=manage_posts&query=$token"));
        $this->assertSame(0, $xpath->query('//div[@class="pagination"]')->length);
        $bottom = $xpath->query('//div[@class="list-bottom"]/div[@class="list-pager"]');
        $this->assertCount(1, $bottom);
        $this->assertSame(trim($xpath->query('//div[@class="list-top"]//span[@class="list-range"]')->item(0)->textContent),
                          trim($xpath->query('.//span[@class="list-range"]', $bottom->item(0))->item(0)->textContent));
        $this->assertStringContainsString('page=2', $xpath->query('.//a[@rel="next"]', $bottom->item(0))->item(0)->getAttribute('href'));

        $second = self::document($this->page($this->admin(), "/admin/?action=manage_posts&query=$token&page=2"));
        $this->assertSame(0, $second->query('//div[@class="list-bottom"]//a[@rel="next"]')->length);
        $this->assertCount(1, $second->query('//div[@class="list-bottom"]//a[@rel="prev"]'));
    }

    public function testAnEmptyListSaysWhyAndOffersToClear(): void {
        $xpath = self::document($this->page($this->admin(), '/admin/?action=manage_posts&query=no-such-post-'.bin2hex(random_bytes(4))));

        $this->assertSame(0, $xpath->query('//*[.="Need more detail?" or starts-with(., "Last 25")]')->length);
        $this->assertStringStartsWith('No posts match.', trim($xpath->query('//td[contains(@class, "list-empty-cell")]')->item(0)?->textContent ?? ''));
        $this->assertCount(1, $xpath->query('//td[contains(@class, "list-empty-cell")]//a[@href="?action=manage_posts"]'));
        $this->assertCount(1, $xpath->query('//div[@class="list-chips"]//a[@class="list-chip"]'));
    }

    public function testPostTagsIsATableSearchedByTag(): void {
        $restore = $this->setModule('tags', true);
        $token = bin2hex(random_bytes(4));

        try {
            $tagged = $this->createPost("Chyrp tags B-$token", 'Body.', 'public', ['tags' => "chyrp-tag-$token, other-$token"]);
            $plain = $this->createPost("Chyrp tags A-$token", 'Body.');

            $response = $this->page($this->admin(), "/admin/?action=manage_tags&query=$token&sort=title&dir=asc");
            $this->assertSame([$plain, $tagged], self::rows($response, 'post'));

            $xpath = self::document($response);
            $this->assertCount(1, $xpath->query('//table[contains(@class, "post_tags")]//th[contains(@class, "toggler")]'));
            $this->assertCount(1, $xpath->query("//tr[@id='post_$tagged']//input[@type='checkbox'][@value='$tagged']"));
            $this->assertSame(['Post', 'Posted'], array_map(fn($link) => trim($link->textContent), iterator_to_array($xpath->query('//th/a[@class="sort-link"]'))));
            $link = $xpath->query("//tr[@id='post_$tagged']//td[@class='tags']/a[.='chyrp-tag-$token']")->item(0);
            $this->assertSame("?action=manage_tags&query=tags%3Achyrp-tag-$token", $link?->getAttribute('href'));

            $tokens = array_map(fn($option) => $option->getAttribute('data-token'), iterator_to_array($xpath->query('//ul[@id="list-suggest"]/li')));
            $this->assertContains('status:draft', $tokens);
            $this->assertEmpty(array_filter($tokens, fn($token) => str_starts_with($token, 'tags:')), 'The tags are suggested, though the cloud above shows them.');

            $this->assertSame([$tagged], self::rows($this->page($this->admin(), "/admin/?action=manage_tags&query=tags:chyrp-tag-$token"), 'post'));

            $bulk = $this->admin()->post('/admin/?action=bulk_tag', ['hash' => $this->hash(), 'name' => "bulk-$token", 'post[0]' => (string) $plain]);
            $this->assertSame(302, $bulk->status);
            $this->assertSame([$plain], self::rows($this->page($this->admin(), "/admin/?action=manage_tags&query=tags:bulk-$token"), 'post'));
        } finally {
            $restore();
        }
    }

    public function testTheSpamSearchSuggestsPairs(): void {
        $restore = $this->setModule('comments', true);

        try {
            $xpath = self::document($this->page($this->admin(), '/admin/?action=manage_spam'));
            $tokens = array_map(fn($option) => $option->getAttribute('data-token'), iterator_to_array($xpath->query('//ul[@id="list-suggest"]/li')));
            $this->assertContains('day:today', $tokens);
            $this->assertStringContainsString('day:', $xpath->query('//input[@id="query"]')->item(0)->getAttribute('placeholder'));
        } finally {
            $restore();
        }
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
