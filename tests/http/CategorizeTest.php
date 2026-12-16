<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/**
 * Categories can't share a URL: adding or editing one to another's URL shows a
 * warning instead of a database error. The Categorize module is enabled for
 * the test if it isn't.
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
        preg_match_all('~<td class="name">\s*<div>[^<]*'.preg_quote($token, '~').'[^<]*</div>\s*</td>\s*<td class="controls"><a href="[^"]*edit_category&amp;id=(\d+)~',
                       $this->page($this->admin(), '/admin/?action=manage_category')->body, $matches);
        return array_map('intval', $matches[1]);
    }

    private function add(string $name, string $clean = ''): \Chyrp\Tests\Response {
        return $this->admin()->post('/admin/?action=add_category',
                                    ['hash' => $this->hash(), 'add' => '1', 'name' => $name, 'clean' => $clean, 'show_on_home' => 'on']);
    }

    private function edit(int $id, string $name, string $clean = ''): \Chyrp\Tests\Response {
        return $this->admin()->post('/admin/?action=edit_category',
                                    ['hash' => $this->hash(), 'update' => '1', 'id' => (string) $id, 'name' => $name, 'clean' => $clean]);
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
                $this->admin()->get("/admin/?action=delete_category&id=$id&hash=".$this->hash());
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
            $this->admin()->get("/admin/?action=delete_category&id=$category[1]&hash=".$this->hash());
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
                    $this->admin()->get("/admin/?action=delete_category&id=$category&hash=".$this->hash());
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
            $this->admin()->post('/admin/?action=delete_category', ['hash' => $this->hash(), 'id' => (string) $category, 'delete' => '1']);
        }
    }
}
