<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/** The Likes module's like route answers without a warning when post_id is missing or not text. */
final class LikeRouteTest extends TestCase {
    public function testLikeRouteWithoutAPostIdShowsNoWarning(): void {
        $restore = $this->setModule('likes', true);

        try {
            $answer = $this->guest()->get('/?action=like&post_id=0');
            $this->assertSame([], $answer->phpErrors());

            foreach (['/?action=like', '/?action=like&post_id[]=1'] as $path) {
                $response = $this->guest()->get($path);
                $this->assertSame([], $response->phpErrors(), $path);
                $this->assertSame($answer->status, $response->status, $path);
            }
        } finally {
            $restore();
        }
    }
}
