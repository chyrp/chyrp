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

            $start = microtime(true);
            $this->assertStringNotContainsString($title, $this->search('%'.str_repeat('_%', 2000)), 'A search of only wildcards listed the post.');
            $this->assertLessThan(5.0, microtime(true) - $start, 'A search of many wildcards took too long.');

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

    public function testTodayAndYesterdayFindTheirWholeDay(): void {
        $token = bin2hex(random_bytes(4));
        $day = fn (int $ago): string => gmdate('Y-m-d', time() - $ago * 86400);
        $times = ['today' => $day(0).' 00:00:00', 'late' => $day(1).' 23:59:59', 'early' => $day(1).' 00:00:00', 'older' => $day(2).' 23:59:59'];
        $ids = [];
        try {
            foreach ($times as $name => $time)
                $ids[$name] = $this->createPost($name.$token, 'A post from another day.', 'public', ['created_at' => $time]);

            foreach (['today' => ['today'], 'yesterday' => ['late', 'early']] as $value => $expected)
                foreach (['year', 'month', 'day'] as $field) {
                    $body = $this->search("$field:$value $token");
                    $list = $this->page($this->admin(), '/admin/?action=manage_posts&query='.urlencode("$field:$value $token"))->body;

                    $this->assertSame($expected, array_values(array_filter(array_keys($ids), fn ($name) => str_contains($body, $name.$token))),
                                      "The search \"$field:$value\" listed the wrong posts.");
                    $this->assertSame($expected, array_keys(array_filter($ids, fn ($id) => str_contains($list, "id=\"post_$id\""))),
                                      "The admin search \"$field:$value\" listed the wrong posts.");
                }
        } finally {
            foreach ($ids as $id)
                $this->deletePost($id);
        }
    }

    public function testSearchesIgnoreLetterCase(): void {
        $token = bin2hex(random_bytes(4));
        $title = "Chyrp Über Case$token";
        $id = $this->createPost($title, "A post with Ärger$token in its text.");
        try {
            foreach (["chyrp über case$token", "CHYRP ÜBER CASE$token", "ärger$token", "ÄRGER$token", "title:\"über case$token\""] as $query) {
                $this->assertStringContainsString("Case$token", $this->search($query), "The search \"$query\" missed the post.");

                $list = $this->page($this->admin(), '/admin/?action=manage_posts&query='.urlencode($query))->body;
                $this->assertStringContainsString("id=\"post_$id\"", $list, "The admin search \"$query\" missed the post.");
            }
        } finally {
            $this->deletePost($id);
        }
    }

    public function testAdminSearchesForPagesAndUsersIgnoreLetterCase(): void {
        $token = bin2hex(random_bytes(4));
        $page = $this->createPage("Über Seite$token", 'A page to search for.');
        $user = $this->createUser("chyrp-test-$token", 'Member', true, null, "Chyrp-Test-$token@example.test");
        try {
            foreach (["über seite$token", "ÜBER SEITE$token"] as $query) {
                $list = $this->page($this->admin(), '/admin/?action=manage_pages&query='.urlencode($query))->body;
                $this->assertStringContainsString("Seite$token", $list, "The page search \"$query\" missed the page.");
            }

            foreach (["CHYRP-TEST-$token", "chyrp-test-$token@EXAMPLE.TEST"] as $query) {
                $list = $this->page($this->admin(), '/admin/?action=manage_users&query='.urlencode($query))->body;
                $this->assertStringContainsString("chyrp-test-$token", $list, "The user search \"$query\" missed the user.");
            }
        } finally {
            $this->deletePage($page);
            $this->deleteUser($user);
        }
    }
}
