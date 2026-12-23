<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\Client;
use Chyrp\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Comments that Markdown can't mark up are shown as plain text, and can be read, managed and deleted.
 * The Comments and Markdown modules are enabled for the test if they aren't.
 */
final class CommentMarkupTest extends TestCase {
    /** @var \Closure[] Functions that change back what the test changed. */
    private array $restore = [];

    private string $token;
    private int $post;
    private string $path;
    private Client $commenter;

    protected function setUp(): void {
        foreach (['comments', 'markdown'] as $module)
            $this->restore[] = $this->setModule($module, true);
        $this->restore[] = $this->changeGuests(['add_comment'], ['code_in_comments']);

        $this->token = bin2hex(random_bytes(4));
        $this->post = $this->createPost(self::marker("markup $this->token"), 'A post with comments.', 'public', ['option[comment_status]' => 'open']);
        $this->path = $this->guest()->get('/?action=id&id='.$this->post)->header('location');
        $this->commenter = $this->guest();
    }

    protected function tearDown(): void {
        if (isset($this->post))
            $this->deletePost($this->post);
        foreach (array_reverse($this->restore) as $restore)
            $restore();
    }

    private function comment(string $body): int {
        $response = $this->commenter->post('/?action=add_comment', [
            'post_id' => (string) $this->post, 'body' => $body, 'author' => "Author $this->token",
            'email' => 'chyrp-test@example.test', 'url' => '', 'ajax' => 'true',
        ]);
        $this->assertSame(1, preg_match('~^{ "comment_id": "(\d+)"~', $response->body, $m), 'The commenter got: '.substr($response->body, 0, 200));
        return (int) $m[1];
    }

    private function approve(int $comment): void {
        $this->assertSame(302, $this->admin()->post('/admin/?action=bulk_comments', ['hash' => $this->hash(), "comment[$comment]" => 'on', 'approve' => ''])->status);
    }

    private function update(int $comment, string $body): void {
        $this->assertSame(302, $this->admin()->post('/admin/?action=update_comment', [
            'hash' => $this->hash(), 'id' => (string) $comment, 'body' => $body, 'author' => "Author $this->token",
            'author_email' => 'chyrp-test@example.test', 'author_url' => '', 'status' => 'approved',
        ])->status);
    }

    /** What the post's page shows as the comment's text. */
    private function shown(int $comment, ?Client $client = null): string {
        $page = $this->page($client ?? $this->guest(), $this->path)->body;
        $this->assertSame(1, preg_match('~<li id="comment_'.$comment.'".*?<blockquote>(.*?)</blockquote>\s*<cite>~s', $page, $m), 'The page doesn\'t show the comment.');
        return trim($m[1]);
    }

    /** A quote in a quote, 3,000 times, which Markdown has no memory for. */
    private function nested(): string {
        return str_repeat('> ', 3000)."Nested $this->token";
    }

    public function testAWaitingCommentCanBeManaged(): void {
        $comment = $this->comment($this->nested());

        $this->assertStringContainsString("id=\"comment_$comment\"", $this->page($this->admin(), '/admin/?action=manage_comments')->body);
        $this->assertStringContainsString("Author $this->token", $this->page($this->admin(), "/admin/?action=delete_comment&id=$comment")->body);

        $response = $this->admin()->post('/admin/?action=destroy_comment', ['hash' => $this->hash(), 'id' => (string) $comment, 'destroy' => 'indubitably']);
        $this->assertSame(302, $response->status);
        $this->assertStringNotContainsString("id=\"comment_$comment\"", $this->page($this->admin(), '/admin/?action=manage_comments')->body);
    }

    public function testTheCommenterSeesTheirCommentAtOnce(): void {
        $response = $this->commenter->post('/?action=add_comment', [
            'post_id' => (string) $this->post, 'body' => $this->nested(), 'author' => "Author $this->token",
            'email' => 'chyrp-test@example.test', 'url' => '',
        ]);
        $this->assertSame(302, $response->status);

        $page = $this->page($this->commenter, $this->path)->body;
        $this->assertStringContainsString("Nested $this->token</p>", $page);
        $this->assertStringContainsString('Comment added.', $page);
    }

    public function testAnApprovedCommentIsShownAsPlainText(): void {
        $other = $this->comment("Another *comment* $this->token");
        $comment = $this->comment($this->nested());
        $this->approve($other);
        $this->approve($comment);

        for ($visit = 1; $visit <= 2; $visit++) {
            $this->assertSame('<p>'.str_repeat('&gt; ', 3000)."Nested $this->token</p>", $this->shown($comment));
            $this->assertSame("<p>Another <em>comment</em> $this->token</p>", $this->shown($other));
        }

        $feed = $this->page($this->guest(), $this->path.(str_contains($this->path, '?') ? '&' : '?').'feed')->body;
        $this->assertStringContainsString("Nested $this->token", $feed);
        $this->assertNotFalse(simplexml_load_string($feed));

        $this->update($comment, "Now a *short* one $this->token");
        $this->assertSame("<p>Now a <em>short</em> one $this->token</p>", $this->shown($comment));

        $this->assertSame(200, $this->admin()->post('/includes/ajax.php', ['action' => 'delete_comment', 'id' => (string) $comment, 'hash' => $this->hash()])->status);
        $this->assertStringNotContainsString("id=\"comment_$comment\"", $this->page($this->guest(), $this->path)->body);
    }

    public function testEveryVisitorGetsTheResultOfTheFirstTry(): void {
        $comment = $this->comment($this->nested());
        $this->approve($comment);
        $this->guest()->get($this->path);

        $token = bin2hex(random_bytes(4));
        $group = $this->createGroup("Chyrp test readers $token", ['view_site']);
        $password = bin2hex(random_bytes(8));
        $user = $this->createUser("chyrp-test-$token", "Chyrp test readers $token", true, $password);
        try {
            $readers = ['an administrator' => $this->login(getenv('CHYRP_TEST_LOGIN'), getenv('CHYRP_TEST_PASSWORD')),
                        'a member' => $this->login("chyrp-test-$token", $password)];
            foreach ($readers as $reader => $client)
                $this->assertStringEndsWith("Nested $this->token</p>", $this->shown($comment, $client), "The page of $reader.");
        } finally {
            $this->deleteUser($user);
            $this->deleteGroup($group);
        }
    }

    public function testAnotherSessionStoresNoNewResults(): void {
        $site = dirname(__DIR__, 2);
        if (!file_exists("$site/includes/config.yaml.php"))
            $this->markTestSkipped('This test needs a site that runs from this folder.');

        $comment = $this->comment("Stored *once* $this->token");
        $this->approve($comment);
        $files = fn() => glob("$site/includes/caches/markup_*");

        $this->assertSame("<p>Stored <em>once</em> $this->token</p>", $this->shown($comment, $this->admin()));
        $before = $files();
        foreach ([$this->login(getenv('CHYRP_TEST_LOGIN'), getenv('CHYRP_TEST_PASSWORD')), $this->guest()] as $client)
            $this->assertSame("<p>Stored <em>once</em> $this->token</p>", $this->shown($comment, $client));
        $this->assertSame([], array_diff($files(), $before));
    }

    public function testOrdinaryCommentsAreMarkedUpAsBefore(): void {
        $comment = $this->comment("**Bold** and <em>HTML</em> $this->token<script>alert(1)</script>\n\n> quoted\n\n- [one](https://example.test/)\n- [two](javascript:alert)\n\n`a < b`");
        $this->approve($comment);

        for ($visit = 1; $visit <= 2; $visit++)
            $this->assertSame("<p><strong>Bold</strong> and <em>HTML</em> {$this->token}&lt;script&gt;alert(1)&lt;/script&gt;</p>\n\n".
                              "<blockquote>\n  <p>quoted</p>\n</blockquote>\n\n<ul>\n<li><a href=\"https://example.test/\">one</a></li>\n<li><a>two</a></li>\n</ul>\n\n".
                              '<p><code>a &lt; b</code></p>', $this->shown($comment), "Visit $visit.");
    }

    public function testTheWritersRightsDecideAboutTheHtml(): void {
        $comment = $this->comment("<span>One</span> *two* $this->token");
        $nested = $this->comment($this->nested().'<span>');
        $this->approve($comment);
        $this->approve($nested);
        $this->guest()->get($this->path);

        foreach ([false, true, false] as $html) {
            $restore = $html ? $this->changeGuests(['code_in_comments']) : null;
            $this->guest()->get($this->path);
            $this->assertSame(($html ? '<span>One</span>' : 'One')." <em>two</em> $this->token", strip_tags($this->shown($comment), '<span><em>'));
            $this->assertStringEndsWith("Nested $this->token".($html ? '&lt;span&gt;' : '').'</p>', $this->shown($nested));
            if ($restore)
                $restore();
        }
    }

    /** @return array<string, array{string, string}> The markup module to turn on, and a comment for it. */
    public static function htmlComments(): array {
        return [
            'Markdown' => ['markdown', '<sup>Kept</sup> [link](javascript:go()) <img src=x onerror="go()"'],
            'no markup' => ['', '<sup>Kept</sup> <img src=x onerror="go()"'],
            'Textile' => ['textilize', '<sup>Kept</sup> ==<script== *1* /;go()// ==</script== *ok*'],
            'Textile with an image' => ['textilize', '<sup>Kept</sup> ==<script== !https://example.test/x.js! ==</script== *b*'],
        ];
    }

    #[DataProvider('htmlComments')]
    public function testHtmlInCommentsCarriesNoScript(string $markup, string $body): void {
        $this->restore[] = $this->changeGuests(['code_in_comments']);
        $this->restore[] = $this->setModule('markdown', $markup === 'markdown');
        $this->restore[] = $this->setModule('textilize', $markup === 'textilize');

        $comment = $this->comment("$body $this->token");
        $this->approve($comment);
        $shown = $this->shown($comment);
        $this->assertStringContainsString('<sup>Kept</sup>', $shown);
        $this->assertDoesNotMatchRegularExpression('~<[a-z][^<]*\son\w+\s*=~i', $shown);
        $this->assertDoesNotMatchRegularExpression('~<[a-z][^<]*javascript:~i', $shown);
        $this->assertDoesNotMatchRegularExpression('~<(script|style|iframe|base)\b~i', $shown);
    }
}
