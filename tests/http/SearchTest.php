<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/** Search terms of the form name:value filter only on real columns, and no search text becomes SQL. */
final class SearchTest extends TestCase {
    private function search(string $query): string {
        $body = $this->searchPage($this->guest(), $query)->body;
        $this->assertStringNotContainsString('Database Error', $body, "The search \"$query\" failed.");
        return $body;
    }

    public function testFieldNamesAreNotRunAsSql(): void {
        $title = self::marker('search');
        $id = $this->createPost($title, 'A post to search for.');
        try {
            $this->assertStringContainsString($title, $this->search($title), 'A plain search missed the post.');
            $this->assertStringContainsString($title, $this->search("id:$id"), 'A search on a real column missed the post.');

            foreach (['id)OR(1:1', 'id)OR(1=1)OR(1:1', 'nosuchcolumn:1', 'pinned:-0)OR(1=1)# :pinned', 'year:0)OR(1=1)# :YEAR_created_at_'] as $query)
                $this->assertStringNotContainsString($title, $this->search($query), "The search \"$query\" listed the post.");
        } finally {
            $this->deletePost($id);
        }
    }

    public function testKeywordsFitTheirColumnsType(): void {
        $title = self::marker('typed search');
        $token = self::token($title);
        $id = $this->createPost($title, 'A post for typed keywords.');
        try {
            foreach (["id:$id", "pinned:0 $token", 'year:'.date('Y')." $token"] as $query)
                $this->assertStringContainsString($title, $this->search($query), "The search \"$query\" missed the post.");

            foreach (['id:abc', 'id:99999999999', 'pinned:abc', 'pinned:""', 'created_at:abc', 'created_at:"2026-01-01 +300000 years"',
                      'year:abc', 'year:1e999', 'year:1'.str_repeat('0', 400), 'pinned:"'."\t".'"', 'month:1)'] as $keyword) {
                $this->assertStringNotContainsString($title, $this->search("$keyword $token"), "The search \"$keyword\" listed the post.");

                $list = $this->page($this->admin(), '/admin/?action=manage_posts&query='.urlencode("$keyword $token"));
                $this->assertStringNotContainsString('Database Error', $list->body, "The admin search \"$keyword\" failed.");
                $this->assertStringNotContainsString("id=\"post_$id\"", $list->body, "The admin search \"$keyword\" listed the post.");
            }
        } finally {
            $this->deletePost($id);
        }
    }
}
