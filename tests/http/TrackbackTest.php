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

    /** Saves the Comments settings as their form has them, with other values for $fields (null leaves a field out). */
    private function saveSettings(array $fields): void {
        $form = $this->page($this->admin(), '/admin/?action=comment_settings');
        preg_match('~<option value="(\w+)" selected~', $form->body, $status);
        $settings = ['hash' => $this->hash(), 'default_comment_status' => $status[1] ?? 'denied', 'hold_pings' => $this->holdsPings() ? '1' : '0'];
        foreach (['allowed_comment_html', 'comments_per_page', 'auto_reload_comments', 'akismet_api_key'] as $name)
            $settings[$name] = html_entity_decode((string) $form->inputValue($name), ENT_QUOTES);
        foreach (['enable_reload_comments', 'allow_nested_comments'] as $name)
            if (preg_match('~name="'.$name.'" checked~', $form->body))
                $settings[$name] = 'on';

        $settings = array_filter(array_merge($settings, $fields), fn($value) => $value !== null);
        $this->assertSame(302, $this->admin()->post('/admin/?action=comment_settings', $settings)->status, "The settings couldn't be saved.");
    }

    private function holdsPings(): bool {
        return (bool) preg_match('~id="hold_pings" checked~', $this->page($this->admin(), '/admin/?action=comment_settings')->body);
    }

    /** Runs $test on a post guests may comment on, with the setting on or off. */
    private function withPings(bool $held, callable $test): void {
        $before = $this->holdsPings();
        $title = self::marker('trackback');
        $token = self::token($title);
        $id = $this->createPost($title, "Body $token", 'public', ['option[comment_status]' => 'open']);
        $restore = $this->changeGuests(['add_comment']);
        try {
            $this->saveSettings(['hold_pings' => $held ? '1' : '0']);
            $test($id, $token);
        } finally {
            $this->saveSettings(['hold_pings' => $before ? '1' : '0']);
            $restore();
            $this->deletePost($id);
        }
    }

    /** @return array<string, string> */
    private static function fields(string $token): array {
        return ['url' => "http://blog-$token.example.test/entry/", 'title' => "Entry $token", 'excerpt' => "Excerpt $token", 'blog_name' => "Blog $token"];
    }

    /** The status and type of the only comment with the token. */
    private function state(string $token): array {
        $comments = $this->exportedComments($token);
        $this->assertCount(1, $comments);

        return [(string) $comments[0]->status, (string) $comments[0]->type];
    }

    private function seenByGuests(int $id, string $token): bool {
        $guest = new Client(self::baseUrl());
        $post = $guest->follow($guest->get("/?action=id&id=$id"));
        $this->assertCleanResponse($post);

        return str_contains($post->body, "Excerpt $token");
    }

    public function testTrackbackIsSavedOnceAsATrackback(): void {
        $this->withPings(false, function(int $id, string $token): void {
            $sender = $this->guest();
            $sender->sendHeader("Referer: http://blog-$token.example.test/");

            $this->assertTrackbackResponse($this->sendTrackback($sender, $id, self::fields($token)), '0');

            $comments = $this->exportedComments($token);
            $this->assertCount(1, $comments, "The trackback wasn't saved once.");
            $author = $comments[0]->children('http://www.w3.org/2005/Atom')->author;
            $this->assertSame(['trackback', 'trackback'], $this->state($token));
            $this->assertSame("Blog $token", (string) $author->name);
            $this->assertSame("http://blog-$token.example.test/entry/", (string) $author->uri);
            $this->assertSame('', (string) $author->email);

            $guest = $this->guest();
            $post = $guest->follow($guest->get("/?action=id&id=$id"));
            $this->assertCleanResponse($post);
            $this->assertStringContainsString("Excerpt $token", $post->body, "The trackback isn't on the post.");
            $this->assertMatchesRegularExpression("~<a [^>]*href=\"http://blog-$token\\.example\\.test/entry/\"[^>]*>Blog $token</a>~", $post->body,
                                                  "The trackback isn't credited to the blog that sent it.");

            $again = $this->sendTrackback($sender, $id, self::fields($token));
            $this->assertTrackbackResponse($again, '1');
            $this->assertStringContainsString('<message>A ping from that URL is already registered.</message>', $again->body);
            $this->assertCount(1, $this->exportedComments($token), 'The repeated trackback was saved.');
        });
    }

    public function testLongNamesAreShortenedAndLongAddressesRefused(): void {
        $this->withPings(true, function(int $id, string $token): void {
            $long = ['blog_name' => "Blog $token ".str_repeat('name ', 1000), 'title' => str_repeat('title ', 1000)];
            $this->assertTrackbackResponse($this->sendTrackback($this->guest(), $id, $long + self::fields($token)), '0');
            $comments = $this->exportedComments($token);
            $this->assertCount(1, $comments);
            $atom = $comments[0]->children('http://www.w3.org/2005/Atom');
            $this->assertStringStartsWith("Blog $token name", (string) $atom->author->name);
            $this->assertLessThanOrEqual(250, strlen((string) $atom->author->name));
            $this->assertLessThan(1000, strlen((string) $atom->content));

            $address = ['url' => 'http://blog.example.test/'.str_repeat('u', 104)];
            $response = $this->sendTrackback($this->guest(), $id, $address + self::fields($token));
            $this->assertTrackbackResponse($response, '1');
            $this->assertStringContainsString("<message>Website can't be longer than 128 characters.</message>", $response->body);
            $this->assertCount(1, $this->exportedComments($token));

            $listed = ['url' => "http://other-$token.example.test/", 'blog_name' => ['Blog'], 'title' => ['Title'], 'excerpt' => ["Excerpt $token"]];
            $this->assertTrackbackResponse($this->sendTrackback($this->guest(), $id, $listed), '0');
            $this->assertCount(2, $this->exportedComments($token));
        });
    }

    public function testAHeldTrackbackIsModeratedLikeAComment(): void {
        $this->withPings(true, function(int $id, string $token): void {
            $this->assertTrackbackResponse($this->sendTrackback(new Client(self::baseUrl()), $id, self::fields($token)), '0');
            $this->assertSame(['denied', 'trackback'], $this->state($token));
            $this->assertFalse($this->seenByGuests($id, $token), 'A held trackback is on the post.');

            $list = fn(string $page) => $this->page($this->admin(), "/admin/?action=$page&query=".urlencode("Excerpt $token"))->body;
            $this->assertMatchesRegularExpression("~<td>Blog $token <span class=\"sub\">\\(Trackback\\)</span></td>~", $list('manage_comments'));
            $this->assertSame(1, preg_match('~name="comment\[(\d+)\]"~', $list('manage_comments'), $comment), "The held trackback isn't in Manage Comments.");

            $moderate = function(string $action) use ($comment, $token): array {
                $response = $this->admin()->post('/admin/?action=bulk_comments', ['hash' => $this->hash(), "comment[$comment[1]]" => 'on', $action => '']);
                $this->assertSame(302, $response->status);
                return $this->state($token);
            };
            $save = function(?string $status) use ($comment, $token): array {
                $form = $this->page($this->admin(), "/admin/?action=edit_comment&id=$comment[1]");
                $this->assertStringContainsString('(Trackback)', $form->body);
                $this->assertSame(1, preg_match('~<option value="(\w+)" selected~', $form->body, $selected), 'The form shows no status.');
                $this->assertSame(302, $this->admin()->post('/admin/?action=update_comment', [
                    'hash' => $this->hash(), 'id' => $comment[1], 'body' => "Excerpt $token", 'author' => "Blog $token", 'author_email' => '',
                    'author_url' => "http://blog-$token.example.test/entry/", 'status' => $status ?? $selected[1],
                ])->status);
                return $this->state($token);
            };

            $this->assertSame(['denied', 'trackback'], $save(null), 'Saving the form unchanged.');
            $this->assertSame(['trackback', 'trackback'], $moderate('approve'));
            $this->assertTrue($this->seenByGuests($id, $token), "An approved trackback isn't on the post.");
            $this->assertSame(['trackback', 'trackback'], $save(null), 'Saving the form unchanged.');
            $this->assertSame(['denied', 'trackback'], $moderate('deny'));
            $this->assertFalse($this->seenByGuests($id, $token), 'A denied trackback is on the post.');
            $this->assertSame(['trackback', 'trackback'], $save('approved'));
            $this->assertSame(['trackback', 'trackback'], $save('chyrp-test'), 'An unknown status.');
            $this->assertSame(['spam', 'trackback'], $moderate('spam'));
            $this->assertMatchesRegularExpression("~<td>Blog $token <span class=\"sub\">\\(Trackback\\)</span></td>~", $list('manage_spam'));
            $this->assertSame(['trackback', 'trackback'], $moderate('approve'));
        });
    }

    public function testSavingOtherSettingsKeepsTheChoice(): void {
        foreach ([true, false] as $held)
            $this->withPings($held, function() use ($held): void {
                $this->saveSettings(['hold_pings' => null]);
                $this->assertSame($held, $this->holdsPings());
            });
    }

    public function testTrackbacksNeedGuestsWhoMayComment(): void {
        foreach ([true, false] as $held)
            $this->withPings($held, function(int $id, string $token): void {
                $restore = $this->changeGuests([], ['add_comment']);
                try {
                    foreach ([new Client(self::baseUrl()), $this->admin()] as $sender) {
                        $response = $this->sendTrackback($sender, $id, self::fields($token));
                        $this->assertTrackbackResponse($response, '1');
                        $this->assertStringContainsString('<message>You cannot comment on this post.</message>', $response->body);
                    }
                    $this->assertCount(0, $this->exportedComments($token));
                } finally {
                    $restore();
                }
            });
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

    /** @param array<string, string|string[]> $fields Sent form-encoded, as trackback senders do. */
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

    public function testAClosedSiteDoesntShowAddresses(): void {
        $slug = 'chyrp-test-'.bin2hex(random_bytes(4));
        $id = $this->createPost(self::marker('closed'), 'Text.', 'public', ['slug' => $slug]);
        $address = fn() => implode("\n", array_map('json_encode', (array) $this->guest()->get("/includes/trackback.php?id=$id")));
        $this->assertStringContainsString($slug, $address());

        $open = $this->changeGuests([], ['view_site']);
        try {
            $this->assertStringNotContainsString($slug, $address());
        } finally {
            $open();
            $this->deletePost($id);
        }
    }
}
