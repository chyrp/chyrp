<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/**
 * Categories can't share a URL: adding or editing one to another's URL shows a
 * warning instead of a database error. Manage → Categories is laid out like the
 * other Manage pages, with a search and its own column triggers, and an empty
 * name is refused with a warning (#812). Its search takes name:value pairs,
 * and it shows 25 categories a page (#838). The Categorize module is enabled
 * for the test if it isn't.
 */
final class CategorizeTest extends TestCase {
    private bool $enabled_here = false;

    protected function setUp(): void {
        if (str_contains($this->page($this->admin(), '/admin/?action=modules')->body, 'action=disable&amp;module=categorize&amp;'))
            return;

        $response = $this->admin()->get('/admin/?action=enable&module=categorize&hash='.$this->hash());
        $this->assertSame(302, $response->status, "The Categorize module couldn't be enabled.");
        $this->enabled_here = true;
    }

    protected function tearDown(): void {
        if ($this->enabled_here)
            $this->assertSame(302, $this->admin()->get('/admin/?action=disable&module=categorize&hash='.$this->hash())->status,
                              "The Categorize module couldn't be disabled again.");
    }

    /** @return int[] The IDs of the categories whose name contains the token. */
    private function ids(string $token): array {
        $ids = [];
        for ($page = 1; ; $page++) {
            $body = $this->page($this->admin(), '/admin/?action=manage_category&query='.rawurlencode($token)."&page=$page")->body;
            preg_match_all('~<tr id="category_(\d+)"[^>]*>\s*<td class="main">\s*<div>[^<]*'.preg_quote($token, '~').'~', $body, $matches);
            $ids = array_merge($ids, array_map('intval', $matches[1]));

            if (!str_contains($body, 'rel="next"'))
                return $ids;
        }
    }

    private function add(string $name, string $clean = ''): \Chyrp\Tests\Response {
        return $this->admin()->post('/admin/?action=add_category',
                                    ['hash' => $this->hash(), 'add' => '1', 'name' => $name, 'clean' => $clean, 'show_on_home' => 'on']);
    }

    private function edit(int $id, string $name, string $clean = ''): \Chyrp\Tests\Response {
        return $this->admin()->post('/admin/?action=edit_category',
                                    ['hash' => $this->hash(), 'update' => '1', 'id' => (string) $id, 'name' => $name, 'clean' => $clean]);
    }

    private function remove(int|string $id): void {
        $this->admin()->post('/admin/?action=destroy_category', ['hash' => $this->hash(), 'id' => (string) $id, 'destroy' => 'indubitably']);
    }

    private static function document(\Chyrp\Tests\Response $response): \DOMXPath {
        $document = new \DOMDocument();
        @$document->loadHTML('<?xml encoding="utf-8">'.$response->body);
        return new \DOMXPath($document);
    }

    public function testTheListIsLaidOutLikeTheOtherManagePages(): void {
        $token = bin2hex(random_bytes(4));
        $restore = $this->setModule('test_columns', true);
        try {
            $this->assertSame(302, $this->add("Chyrp test $token", "chyrp-test-$token")->status);

            $page = $this->page($this->admin(), '/admin/?action=manage_category');
            $xpath = self::document($page);
            $this->assertCount(0, $xpath->query('//*[contains(@class, "table_head")]'));
            $this->assertCount(0, $xpath->query('//div[@id="content"]//h2[.="Need more detail?"]'));
            $this->assertCount(1, $xpath->query('//div[@class="list-top"]//form//input[@name="action"][@value="manage_category"]'));
            $this->assertCount(1, $xpath->query('//div[@class="list-top"]//a[contains(@class, "button")][contains(@href, "add_category")]'));
            $this->assertCount(1, $xpath->query('//label[@for="query"]'));
            $this->assertCount(0, $xpath->query('//table//*[@border or @cellspacing or @cellpadding or @width]'));
            $this->assertStringNotContainsString('Test Comments Column', $page->body);
            $this->assertCount(1, $xpath->query('//table//th[.="Test Categories Column"]'));

            $id = $this->ids($token)[0];
            $this->assertSame("chyrp-test-$token", trim($xpath->query("//tr[@id='category_$id']/td[@class='test_categories_column']")->item(0)?->textContent ?? ''));

            $found = self::document($this->page($this->admin(), '/admin/?action=manage_category&query='.strtoupper("chyrp-test-$token")));
            $this->assertCount(1, $found->query('//tbody/tr[starts-with(@id, "category_")]'), "Searching by the address didn't find just the category.");

            $none = self::document($this->page($this->admin(), '/admin/?action=manage_category&query=no-such-category-'.$token));
            $this->assertCount(0, $none->query('//tbody/tr[starts-with(@id, "category_")]'));
            $empty = $none->query('//tbody/tr[@class="last"]/td')->item(0);
            $this->assertStringStartsWith('No categories match.', trim($empty->textContent));
            $this->assertSame('6', $empty->getAttribute('colspan'), "The empty row doesn't span every column.");
        } finally {
            $restore();
            foreach ($this->ids($token) as $id)
                $this->remove($id);
        }
    }

    public function testDeletingAsksFirst(): void {
        $token = bin2hex(random_bytes(4));
        $this->assertSame(302, $this->add("Tom &amp; <b>Jerry</b> $token", "chyrp-test-$token")->status);
        $id = (int) $this->findCategory("chyrp-test-$token");
        $post = $this->createPost(self::marker('categorized'), 'A post.', 'public', ['option[category_id]' => (string) $id]);
        try {
            $link = self::document($this->page($this->admin(), '/admin/?action=manage_category&query='.$token))->query("//tr[@id='category_$id']//a[@class='delete_link']")->item(0);
            $this->assertStringNotContainsString('hash', $link->getAttribute('href'));

            foreach ([$link->getAttribute('href'), "/admin/?action=delete_category&id=$id&hash=".$this->hash()] as $address) {
                $question = $this->page($this->admin(), strstr($address, '/admin/'));
                $xpath = self::document($question);
                $this->assertStringContainsString("Are you sure you want to delete the category “Tom & <b>Jerry</b> {$token}”?", $xpath->evaluate('string(//h1[contains(., "sure")])'));
                $this->assertStringContainsString('1 post will have no category.', $xpath->evaluate('string(//form[@method="post"])'));
                $this->assertSame((string) $id, $question->inputValue('id'));
                $this->assertSame($id, $this->findCategory("chyrp-test-$token"), 'Opening an address deleted the category.');
            }

            $destroy = '/admin/?action=destroy_category';
            $this->assertSame(302, $this->admin()->post($destroy, ['id' => (string) $id, 'hash' => $this->hash(), 'destroy' => 'bollocks'])->status);
            $this->assertSame(403, $this->admin()->post($destroy, ['id' => (string) $id, 'destroy' => 'indubitably'])->status);
            $this->assertSame(403, $this->admin()->get("$destroy&id=$id&hash=".$this->hash())->status);
            $this->assertSame($id, $this->findCategory("chyrp-test-$token"));

            $this->assertSame(302, $this->admin()->post($destroy, ['id' => (string) $id, 'hash' => $question->inputValue('hash'), 'destroy' => 'indubitably'])->status);
            $this->assertNull($this->findCategory("chyrp-test-$token"));
            $this->assertStringContainsString('Category not found.', $this->page($this->admin(), (string) strstr($this->admin()->get("/admin/?action=delete_category&id=$id")->header('location'), '/admin/'))->body);
        } finally {
            $this->deletePost($post);
            $this->remove($id);
        }
    }

    private function findCategory(string $clean): ?int {
        $body = $this->page($this->admin(), '/admin/?action=manage_category&query='.rawurlencode("url:$clean"))->body;
        return preg_match('~<tr id="category_(\d+)"~', $body, $m) ? (int) $m[1] : null;
    }

    public function testAnEmptyNameIsRefused(): void {
        $token = bin2hex(random_bytes(4));
        try {
            $added = $this->admin()->post('/admin/?action=add_category',
                                          ['hash' => $this->hash(), 'add' => '1', 'name' => '', 'clean' => "kept-$token"]);
            $this->assertSame(200, $added->status);
            $this->assertStringContainsString('Please enter a name for the category.', $added->body);
            $this->assertSame("kept-$token", $added->inputValue('clean'));
            $this->assertSame([], $added->phpErrors());

            $this->assertSame(302, $this->add("Chyrp test $token")->status);
            $id = $this->ids($token)[0];

            $edited = $this->admin()->post('/admin/?action=edit_category',
                                           ['hash' => $this->hash(), 'update' => '1', 'id' => (string) $id, 'name' => '', 'clean' => "kept-$token"]);
            $this->assertSame(200, $edited->status);
            $this->assertStringContainsString('Please enter a name for the category.', $edited->body);
            $this->assertSame((string) $id, $edited->inputValue('id'), 'The id was lost.');
            $this->assertSame("kept-$token", $edited->inputValue('clean'));
            $this->assertSame([], $edited->phpErrors());

            $form = self::document($edited);
            foreach ($form->query('//form[@id="edit_category"]//label[@for]') as $label)
                $this->assertCount(1, $form->query('//*[@id="'.$label->getAttribute('for').'"]'), 'A label points at no field.');
            $this->assertCount(1, $form->query('//form[@id="edit_category"]//p[@class="buttons"]/button'));
        } finally {
            foreach ($this->ids($token) as $id)
                $this->remove($id);
        }
    }

    public function testACategoryCantTakeAnotherOnesUrl(): void {
        $token = bin2hex(random_bytes(4));
        try {
            $this->assertSame(302, $this->add("Chyrp test $token")->status);

            $taken = $this->add("chyrp test $token!");
            $this->assertSame(200, $taken->status);
            $this->assertStringContainsString('A category with that URL already exists.', $taken->body);
            $this->assertStringNotContainsString('Database Error', $taken->body);
            $this->assertSame("chyrp test $token!", $taken->inputValue('name'), 'The typed name was lost.');
            $this->assertCount(1, $this->ids($token), 'A category with a taken URL was added.');

            $this->assertSame(302, $this->add("Other $token")->status);
            $other = max($this->ids($token));

            $edited = $this->edit($other, "Other $token", "chyrp-test-$token");
            $this->assertStringContainsString('A category with that URL already exists.', $edited->body);
            $this->assertStringNotContainsString('Database Error', $edited->body);
            $this->assertSame("other-$token", $this->page($this->admin(), "/admin/?action=edit_category&id=$other")->inputValue('clean'),
                              'Editing a category to a taken URL changed it.');

            $this->assertSame(302, $this->edit($other, "Other $token renamed", "other-$token")->status,
                              "Saving a category with its own URL didn't work.");
        } finally {
            foreach ($this->ids($token) as $id)
                $this->remove($id);
        }
    }

    public function testNamesAreShownAsText(): void {
        $token = bin2hex(random_bytes(4));
        $this->assertSame(302, $this->add("Tom & <b data-marker=\"$token\">x</b>", "chyrp-test-$token")->status);
        preg_match('~edit_category&amp;id=(\d+)(?!.*edit_category&amp;id=)~s', $this->page($this->admin(), '/admin/?action=manage_category')->body, $category);
        $title = self::marker('category name');
        $id = $this->createPost($title, 'A post in a category.', 'public', ['option[category_id]' => $category[1]]);
        try {
            foreach (['/admin/?action=manage_category', '/admin/?action=manage_posts&query='.self::token($title), '/?action=view&url=chyrp-test-category-name-'.self::token($title)] as $path) {
                $body = $this->page($this->admin(), $path)->body;
                $this->assertStringContainsString('Tom &amp; &lt;b data-marker', $body, $path);
                $this->assertStringNotContainsString('<b data-marker', $body, $path);
            }
        } finally {
            $this->deletePost($id);
            $this->remove($category[1]);
        }
    }

    public function testImportedCategoriesGetAPlainAddress(): void {
        foreach (['plain-%d0%bf-' => '~^plain-%d0%bf-TOKEN$~', 'x" data-marker="1" ' => '~^x-data-marker[a-z0-9-]*TOKEN$~'] as $address => $saved) {
            $token = bin2hex(random_bytes(4));
            $title = self::marker('category import');
            $this->assertSame(302, $this->admin()->post('/admin/?action=import_wordpress', [
                'hash' => $this->hash(), 'media_url' => '',
                'xml_file' => new \CURLStringFile('<?xml version="1.0" encoding="UTF-8" ?><rss version="2.0" '.
                    'xmlns:excerpt="http://wordpress.org/export/1.2/excerpt/" xmlns:content="http://purl.org/rss/1.0/modules/content/" '.
                    'xmlns:wp="http://wordpress.org/export/1.2/"><channel><title>Test</title><generator>https://wordpress.org/?v=6.7</generator>'.
                    "<item><title>$title</title><category domain=\"category\" nicename=\"".htmlspecialchars($address.$token)."\"><![CDATA[Imported $token]]></category>".
                    '<content:encoded><![CDATA[Body]]></content:encoded><wp:post_date>2019-05-06 07:08:09</wp:post_date><wp:post_name>chyrp-test-'.self::token($title).
                    '</wp:post_name><wp:status>publish</wp:status><wp:post_type>post</wp:post_type></item></channel></rss>', 'wordpress.xml', 'text/xml'),
            ])->status);

            $post = $this->findId('post', $title);
            $ids = $this->ids($token);
            try {
                $this->assertCount(1, $ids);
                $this->assertMatchesRegularExpression(str_replace('TOKEN', $token, $saved),
                                                      (string) $this->page($this->admin(), "/admin/?action=edit_category&id=$ids[0]")->inputValue('clean'));
            } finally {
                $this->deletePost($post);
                foreach ($ids as $category)
                    $this->remove($category);
            }
        }
    }

    public function testACategoryOfHiddenPostsIsUnknown(): void {
        $token = 'chyrptest'.bin2hex(random_bytes(4));
        $this->assertSame(302, $this->add($token)->status);
        $category = max($this->ids($token));
        $title = self::marker('category');
        $posts = [];
        try {
            $posts[] = $this->createPost($title, 'Text.', 'private', ['option[category_id]' => (string) $category]);
            $page = $this->guest()->get("/?action=category&name=$token")->body;
            $this->assertStringContainsString('Invalid Category', $page);
            $this->assertStringNotContainsString($title, $page);
            $this->assertStringContainsString($title, $this->page($this->admin(), "/?action=category&name=$token")->body);

            $posts[] = $this->createPost("$title shown", 'Text.', 'public', ['option[category_id]' => (string) $category]);
            $page = $this->page($this->guest(), "/?action=category&name=$token")->body;
            $this->assertStringContainsString("$title shown", $page);
            $this->assertStringNotContainsString('Invalid Category', $page);
        } finally {
            array_map($this->deletePost(...), $posts);
            $this->remove($category);
        }
    }

    public function testNameValuePairsFilterTheList(): void {
        $token = bin2hex(random_bytes(4));
        try {
            $this->assertSame(302, $this->add("Chyrp home $token", "chyrp-home-$token")->status);
            $this->assertSame(302, $this->add("Chyrp away $token", "chyrp-away-$token")->status);
            $away = $this->ids("Chyrp away $token")[0];
            $this->assertSame(302, $this->edit($away, "Chyrp away $token", "chyrp-away-$token")->status);
            $home = $this->ids("Chyrp home $token")[0];

            $rows = fn(string $query) => array_map('intval', preg_match_all('~<tr id="category_(\d+)"~', $this->page($this->admin(), '/admin/?action=manage_category&query='.rawurlencode($query))->body, $m) ? $m[1] : []);
            $this->assertSame([$away], $rows("$token home:no"));
            $this->assertSame([$home], $rows("$token home:yes"));
            $this->assertSame([$home], $rows("url:chyrp-home-$token"));
            $this->assertSame([$away], $rows("name:\"Chyrp away $token\""));
            $this->assertSame([], $rows('url:chyrp-home'));
            $this->assertSame([], $rows("$token feather:text"));

            $xpath = self::document($this->page($this->admin(), '/admin/?action=manage_category'));
            $tokens = array_map(fn($option) => $option->getAttribute('data-token'), iterator_to_array($xpath->query('//ul[@id="list-suggest"]/li')));
            $this->assertSame(['home:yes', 'home:no'], $tokens);
            $this->assertStringContainsString('home:', $xpath->query('//input[@id="query"]')->item(0)->getAttribute('placeholder'));
            $this->assertCount(1, $xpath->query('//button[contains(@class, "list-help-button")]'));
            $this->assertCount(0, $xpath->query('//div[@id="list-help"]//code[starts-with(., "year:") or starts-with(., "day:")]'),
                               'The help offers dates on a list that has none.');
        } finally {
            foreach ($this->ids($token) as $id)
                $this->remove($id);
        }
    }

    public function testTheListIsShownTwentyFiveAtATime(): void {
        $token = bin2hex(random_bytes(4));
        try {
            for ($i = 1; $i <= 26; $i++)
                $this->assertSame(302, $this->add("Chyrp page $i $token", "chyrp-page-$i-$token")->status);

            $first = self::document($this->page($this->admin(), '/admin/?action=manage_category&query='.$token));
            $this->assertCount(25, $first->query('//tbody/tr[starts-with(@id, "category_")]'));
            $this->assertSame('1–25 of 26', trim($first->query('//div[@class="list-bottom"]//span[@class="list-range"]')->item(0)?->textContent ?? ''));
            $this->assertStringContainsString('page=2', $first->query('//div[@class="list-bottom"]//a[@rel="next"]')->item(0)?->getAttribute('href') ?? '');

            $second = self::document($this->page($this->admin(), '/admin/?action=manage_category&query='.$token.'&page=2'));
            $this->assertCount(1, $second->query('//tbody/tr[starts-with(@id, "category_")]'));
        } finally {
            foreach ($this->ids($token) as $id)
                $this->remove($id);
        }
    }
}
