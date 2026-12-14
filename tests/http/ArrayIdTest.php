<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/** An ID sent as an array (id[0]=…, id[name]=…) finds nothing and never becomes SQL. */
final class ArrayIdTest extends TestCase {
    private function permalink(string $query): string {
        $response = $this->guest()->get('/?action=id&'.$query);
        $this->assertSame(302, $response->status, "The permalink $query didn't redirect.");
        return (string) $response->header('location');
    }

    public function testArrayIdsFindNoPost(): void {
        $title = self::marker('array id');
        $id = $this->createPost($title, 'A post for the array ID test.');
        try {
            $this->assertStringContainsString('chyrp-test-', $this->permalink("id=$id"), "The post's own permalink didn't find it.");

            foreach (['id[0]='.rawurlencode('1=1'),
                      'id[0]='.rawurlencode("id=$id"),
                      'id['.rawurlencode('1=1 OR id').']=0',
                      'id[id][]='.$id] as $query)
                $this->assertStringNotContainsString('chyrp-test-', $this->permalink($query), "The permalink $query found a post.");
        } finally {
            $this->deletePost($id);
        }
    }

    public function testCommentsOnAnArrayPostIdAreRefused(): void {
        $title = self::marker('array post_id');
        $id = $this->createPost($title, 'A post for the array post_id test.');
        try {
            $response = $this->guest()->post('/?action=add_comment', [
                'post_id[0]' => "id=$id", 'body' => 'Array post_id', 'author' => 'Chyrp test',
                'email' => 'chyrp-test@example.test', 'url' => '',
            ]);
            $this->assertNotSame(302, $response->status, 'A comment was accepted for an array post_id.');
        } finally {
            $this->deletePost($id);
        }
    }
}
