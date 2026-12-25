<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/** Feeds have as many posts as "Feed Posts Limit" allows, and pages as many as "Posts Per Page" (#702). */
final class FeedLimitTest extends TestCase {
    private const SETTINGS = '/admin/?action=content_settings';

    /** Sets both limits in the content settings, and returns a function that changes them back. */
    private function setLimits(int $page, int|string $feed): \Closure {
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

        $set = fn(array $limits) => $this->assertSame(302, $this->admin()->post(self::SETTINGS, $limits + $fields)->status);
        $set(['posts_per_page' => (string) $page, 'feed_items' => (string) $feed]);
        return fn() => $set([]);
    }

    public function testAnEmptyFeedLimitShowsAllPosts(): void {
        $limits = $this->setLimits(5, '');
        $marker = self::marker('empty feed limit');
        $id = null;

        try {
            $id = $this->createPost($marker, 'A post for the feed.');
            $this->assertStringContainsString(self::token($marker), $this->page($this->guest(), '/?action=feed')->body);
        } finally {
            if ($id !== null)
                $this->deletePost($id);
            $limits();
        }
    }

    public static function categorize(): array {
        return ['Categorize off' => [false], 'Categorize on' => [true]];
    }

    #[DataProvider('categorize')]
    public function testFeedsAndPagesHaveTheirOwnLimit(bool $categorize): void {
        $modules = [$this->setModule('categorize', $categorize), $this->setModule('tags', true)];
        $limits = $this->setLimits(2, 4);
        $token = bin2hex(random_bytes(4));
        $category = null;
        $ids = [];

        try {
            $fields = ['tags' => "feed$token"];
            if ($categorize) {
                $this->assertSame(302, $this->admin()->post('/admin/?action=add_category', [
                    'hash' => $this->hash(), 'add' => '1', 'name' => "Feed $token", 'clean' => "feed-$token", 'show_on_home' => 'on',
                ])->status);
                $this->assertSame(1, preg_match("~Feed $token.*?edit_category&amp;id=(\d+)~s",
                                                $this->page($this->admin(), '/admin/?action=manage_category')->body, $match));
                $fields['option[category_id]'] = $category = $match[1];
            }

            for ($i = 0; $i < 5; $i++)
                $ids[] = $this->createPost(self::marker("feed limit $i"), "A post for the feeds, $token.", 'public', $fields);

            $addresses = ['/?', '/?action=index&', '/?action=archive&'.date('\y\e\a\r=Y&\m\o\n\t\h=m&'),
                          "/?action=search&query=$token&", "/?action=tag&name=feed$token&"];
            if ($categorize)
                $addresses[] = "/?action=category&name=feed-$token&";

            foreach ($addresses as $address) {
                $feed = $this->page($this->guest(), $address.'feed');
                $this->assertSame(4, substr_count($feed->body, '<entry>'), "{$address}feed");
                $this->assertSame(2, substr_count($this->page($this->guest(), $address)->body, '<article class="post '), $address);
            }

            $paths = ['/feed/', date('/\a\r\c\h\i\v\e/Y/m/\f\e\e\d/'), "/search/$token/feed/", "/tag/feed$token/feed/"];
            if ($categorize)
                $paths[] = "/category/feed-$token/feed/";

            foreach ($paths as $path)
                $this->assertSame(4, substr_count($this->page($this->guest(), $path)->body, '<entry>'), $path);
        } finally {
            foreach ($ids as $id)
                $this->deletePost($id);
            if ($category !== null)
                $this->admin()->get("/admin/?action=delete_category&id=$category&hash=".$this->hash());

            $limits();
            foreach ($modules as $restore)
                $restore();
        }
    }
}
