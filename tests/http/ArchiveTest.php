<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/** The archive's year and month lists. */
final class ArchiveTest extends TestCase {
    private function postOn(string $title, string $date): int {
        $response = $this->admin()->post('/admin/?action=add_post', [
            'feather' => 'text', 'hash' => $this->hash(), 'title' => $title, 'body' => $title,
            'status' => 'public', 'slug' => '', 'created_at' => $date, 'original_time' => date('Y-m-d H:i:s'), 'trackbacks' => '',
        ]);
        $this->assertSame(302, $response->status, "Creating post \"$title\" didn't redirect.");
        return $this->findId('post', $title);
    }

    public function testMonthsAreListedNewestFirstWithTheirPosts(): void {
        $year = (string) random_int(1971, 1999);
        $april = self::marker('archive April');
        $july = self::marker('archive July');
        $ids = [];
        try {
            $ids[] = $this->postOn($april, "$year-04-10 12:00:00");
            $ids[] = $this->postOn($july, "$year-07-20 12:00:00");

            $body = $this->page($this->guest(), "/?action=archive&year=$year")->body;
            $this->assertStringContainsString("Archive of $year", $body);
            $this->assertMatchesRegularExpression('~>\s*July\s*</a></h2>.*'.self::token($july).'.*>\s*April\s*</a></h2>.*'.
                                                  self::token($april).'~s', $body,
                                                  "The year's archive doesn't list July, then April, each with its post.");

            $body = $this->page($this->guest(), '/?action=archive')->body;
            $this->assertMatchesRegularExpression("~>\\s*July $year\\s*</a></h2>.*>\\s*April $year\\s*</a></h2>~s", $body,
                                                  "The archive doesn't list July $year before April $year.");
        } finally {
            foreach ($ids as $id)
                $this->deletePost($id);
        }
    }
}
