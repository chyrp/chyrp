<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\Client;
use Chyrp\Tests\Response;
use Chyrp\Tests\TestCase;

/**
 * Receiving trackbacks from another site. The Comments module is enabled for
 * each test and disabled again afterwards if it wasn't enabled before; its
 * table stays.
 */
final class TrackbackTest extends TestCase {
    private bool $enabled_here = false;

    protected function setUp(): void {
        $modules = $this->page($this->admin(), '/admin/?action=modules')->body;
        if (str_contains($modules, 'action=disable&amp;module=comments&amp;'))
            return;

        $response = $this->admin()->get('/admin/?action=enable&module=comments&hash='.$this->hash());
        $this->assertSame(302, $response->status, "The Comments module couldn't be enabled.");
        $this->enabled_here = true;
    }

    protected function tearDown(): void {
        if ($this->enabled_here)
            $this->assertSame(302, $this->admin()->get('/admin/?action=disable&module=comments&hash='.$this->hash())->status,
                              "The Comments module couldn't be disabled again.");
    }

    public function testTrackbackIsSavedOnceAsATrackback(): void {
        $title = self::marker('trackback');
        $token = self::token($title);
        $id = $this->createPost($title, "Body $token");
        try {
            $sender = $this->guest();
            $sender->sendHeader("Referer: http://blog-$token.example.test/");
            $fields = ['url' => "http://blog-$token.example.test/entry/", 'title' => "Entry $token",
                       'excerpt' => "Excerpt $token", 'blog_name' => "Blog $token"];

            $this->assertTrackbackResponse($this->sendTrackback($sender, $id, $fields), '0');

            $comments = $this->exportedComments($token);
            $this->assertCount(1, $comments, "The trackback wasn't saved once.");
            $author = $comments[0]->children('http://www.w3.org/2005/Atom')->author;
            $this->assertSame('trackback', (string) $comments[0]->status);
            $this->assertSame("Blog $token", (string) $author->name);
            $this->assertSame("http://blog-$token.example.test/entry/", (string) $author->uri);
            $this->assertSame('', (string) $author->email);

            $guest = $this->guest();
            $post = $guest->follow($guest->get("/?action=id&id=$id"));
            $this->assertCleanResponse($post);
            $this->assertStringContainsString("Excerpt $token", $post->body, "The trackback isn't on the post.");
            $this->assertMatchesRegularExpression("~<a [^>]*href=\"http://blog-$token\\.example\\.test/entry/\"[^>]*>Blog $token</a>~", $post->body,
                                                  "The trackback isn't credited to the blog that sent it.");

            $again = $this->sendTrackback($sender, $id, $fields);
            $this->assertTrackbackResponse($again, '1');
            $this->assertStringContainsString('<message>A ping from that URL is already registered.</message>', $again->body);
            $this->assertCount(1, $this->exportedComments($token), 'The repeated trackback was saved.');
        } finally {
            $this->deletePost($id);
        }
    }

    public function testTrackbackToADraftIsRefused(): void {
        $title = self::marker('trackback draft');
        $token = self::token($title);
        $id = $this->createPost($title, "Body $token", 'draft');
        try {
            $response = $this->sendTrackback($this->guest(), $id, ['url' => "http://blog-$token.example.test/", 'title' => "Entry $token",
                                                                    'excerpt' => "Excerpt $token", 'blog_name' => "Blog $token"]);
            $this->assertTrackbackResponse($response, '1');
            $this->assertCount(0, $this->exportedComments($token), 'A trackback to a draft was saved.');
        } finally {
            $this->deletePost($id);
        }
    }

    public function testTrackbackToAPostWithClosedCommentsIsRefused(): void {
        $title = self::marker('trackback closed');
        $token = self::token($title);
        $id = $this->createPost($title, "Body $token", 'public', ['option[comment_status]' => 'closed']);
        try {
            $response = $this->sendTrackback($this->guest(), $id, ['url' => "http://blog-$token.example.test/", 'title' => "Entry $token",
                                                                    'excerpt' => "Excerpt $token", 'blog_name' => "Blog $token"]);
            $this->assertTrackbackResponse($response, '1');
            $this->assertStringContainsString('<message>You cannot comment on this post.</message>', $response->body);
            $this->assertCount(0, $this->exportedComments($token), 'A trackback to a post with closed comments was saved.');
        } finally {
            $this->deletePost($id);
        }
    }

    /** @param array<string, string> $fields Sent form-encoded, as trackback senders do. */
    private function sendTrackback(Client $sender, int $id, array $fields): Response {
        return $sender->postRaw("/includes/trackback.php?id=$id", http_build_query($fields), 'application/x-www-form-urlencoded');
    }

    private function assertTrackbackResponse(Response $response, string $error): void {
        $this->assertCleanResponse($response);
        $this->assertStringStartsWith('text/xml', (string) $response->header('content-type'));
        $xml = @simplexml_load_string($response->body);
        $this->assertNotFalse($xml, 'Not a trackback response: '.substr(strip_tags($response->body), 0, 300));
        $this->assertSame($error, (string) $xml->error);
    }

    /** @return \SimpleXMLElement[] The comments of the one post whose title has $token, from the admin's export. */
    private function exportedComments(string $token): array {
        $zip = tempnam(sys_get_temp_dir(), 'chyrp');
        file_put_contents($zip, $this->admin()->post('/admin/?action=export', ['posts' => 'on', 'filter_posts' => $token])->body);
        $archive = new \ZipArchive();
        $this->assertTrue($archive->open($zip) === true, "The export isn't a zip.");
        $atom = (string) $archive->getFromName('posts.atom');
        $archive->close();
        unlink($zip);

        $feed = simplexml_load_string($atom);
        $this->assertNotFalse($feed, "The exported posts aren't XML.");
        $this->assertCount(1, $feed->entry, "The export doesn't have just the post with $token.");
        return iterator_to_array($feed->entry[0]->children('chyrp', true)->comment, false);
    }
}
