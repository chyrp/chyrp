<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/** Parts after a post's address that no route handles aren't found; its page numbers and feed still work (#756). */
final class ExtraAddressPartsTest extends TestCase {
    private function assertNotFound(string $address): void {
        $response = $this->page($this->guest(), $address, 404);
        $this->assertStringContainsString('</html>', $response->body, "$address isn't a whole page.");
    }

    public function testExtraPartsAfterAPost(): void {
        $title = self::marker('extra parts');
        $slug = strtolower(str_replace(' ', '-', $title));
        $text = 'Text '.bin2hex(random_bytes(4));
        $id = $this->createPost($title, $text);
        $post = date('/Y/m/d/').$slug.'/';

        try {
            foreach (array($post, $post.'comments_page/1/', $post.'post_page/1/', $post.'?utm=x') as $address)
                $this->assertStringContainsString($text, $this->page($this->guest(), $address)->body, "$address misses the post.");

            foreach (array($post.'feed/', $post.'feed', $post.'feed/Title/', $post.'comments_page/1/feed/') as $address) {
                $response = $this->page($this->guest(), $address);
                $this->assertStringContainsString('xml', (string) $response->header('content-type'), "$address isn't a feed.");
                $this->assertStringContainsString($text, $response->body, $address);
            }

            foreach (array('anything/', 'anything', 'feed/Title/more/', 'feed/feed/feed/', 'comments_page/1/anything/', 'anything/feed/',
                           'feed/comments_page/1/') as $rest)
                $this->assertNotFound($post.$rest);
        } finally {
            $this->deletePost($id);
        }
    }

    public function testExtraPartsAfterTheFeed(): void {
        $this->assertStringContainsString('xml', (string) $this->page($this->guest(), '/feed/')->header('content-type'));

        foreach (array('/feed/Title/more/', '/feed/feed/feed/', '/feed/anything/else/') as $address)
            $this->assertNotFound($address);
    }
}
