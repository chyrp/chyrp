<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/** Search terms of the form name:value filter only on real columns, and no search text becomes SQL. */
final class SearchTest extends TestCase {
    private function search(string $query): string {
        $response = $this->guest()->get('/?action=search&query='.rawurlencode($query));
        $this->assertCleanResponse($response);
        return $response->body;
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
}
