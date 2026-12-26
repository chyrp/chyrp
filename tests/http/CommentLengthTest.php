<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/**
 * The length limit of comments: longer ones are refused, on their page and with JavaScript. A longer comment from
 * before the limit, here an imported one, can be managed, moderated, deleted and saved again, but not made longer.
 * The Comments module is enabled for the test if it isn't.
 */
final class CommentLengthTest extends TestCase {
    private const ERROR = 'HEY_JAVASCRIPT_THIS_IS_AN_ERROR_JUST_SO_YOU_KNOW';

    /** @var \Closure[] Functions that change back what the test changed. */
    private array $restore = [];

    private string $token;
    private int $post;

    protected function setUp(): void {
        $this->restore[] = $this->setModule('comments', true);
        $this->restore[] = $this->changeGuests(['add_comment']);

        $title = self::marker('length');
        $this->token = self::token($title);
        $long = $this->long();
        $comment = fn(string $status) => "<chyrp:comment><updated>2020-01-02T03:04:05+00:00</updated><published>2020-01-02T03:04:05+00:00</published>
            <author chyrp:user_id=\"0\"><name>Old $status $this->token</name><email>author@example.test</email>
            <chyrp:login></chyrp:login><chyrp:ip>203.0.113.1</chyrp:ip><chyrp:agent>Agent</chyrp:agent></author>
            <content>$long</content><chyrp:status>$status</chyrp:status></chyrp:comment>";
        $atom = "<?xml version=\"1.0\" encoding=\"utf-8\"?>
            <feed xmlns=\"http://www.w3.org/2005/Atom\" xmlns:chyrp=\"http://chyrp.net/export/1.0/\">
                <title>Chyrp test export</title><generator>Chyrp</generator>
                <entry>
                    <title>$title</title><updated>2020-01-02T03:04:05+00:00</updated><published>2020-01-02T03:04:05+00:00</published>
                    <author><name>admin</name><chyrp:login>admin</chyrp:login></author>
                    <content><title>$title</title><body>A post with comments.</body></content>
                    <chyrp:feather>text</chyrp:feather><chyrp:clean>chyrp-test-$this->token</chyrp:clean><chyrp:url>chyrp-test-$this->token</chyrp:url>
                    <chyrp:pinned>0</chyrp:pinned><chyrp:status>public</chyrp:status>
                    {$comment('denied')}{$comment('spam')}
                </entry>
            </feed>";
        $this->assertSame(302, $this->admin()->post('/admin/?action=import_chyrp', [
            'hash' => $this->hash(), 'media_url' => '',
            'posts_file' => new \CURLStringFile($atom, 'posts.atom', 'application/atom+xml'),
        ])->status);
        $this->post = $this->findId('post', $title);
    }

    protected function tearDown(): void {
        if (isset($this->post))
            $this->deletePost($this->post);
        foreach (array_reverse($this->restore) as $restore)
            $restore();
    }

    /** A text of 70,014 bytes, as saved by an earlier version. */
    private function long(): string {
        return "Long $this->token\n".str_repeat("line\n", 14000);
    }

    /** The ID of the only comment in the list whose text has $query. */
    private function listed(string $query, string $page = 'manage_comments'): ?int {
        $body = $this->page($this->admin(), "/admin/?action=$page&query=".urlencode($query))->body;
        $this->assertLessThan(2, preg_match_all('~name="comment\[(\d+)\]"~', $body, $found));
        return isset($found[1][0]) ? (int) $found[1][0] : null;
    }

    private function add(string $body, array $fields = []): string {
        $response = $this->guest()->post('/?action=add_comment', $fields + [
            'post_id' => (string) $this->post, 'body' => $body, 'author' => 'Chyrp test', 'email' => 'chyrp-test@example.test', 'url' => '',
        ]);
        $this->assertContains($response->status, [200, 302, 400]);
        return ($response->status == 302) ? '' : $response->body;
    }

    /** The text in the comment's form. */
    private function saved(int $comment): string {
        $form = $this->page($this->admin(), "/admin/?action=edit_comment&id=$comment")->body;
        $this->assertSame(1, preg_match('~<textarea[^>]*name="body"[^>]*>\n(.*?)</textarea>~s', $form, $m));
        return str_replace("\r\n", "\n", html_entity_decode($m[1], ENT_QUOTES));
    }

    private function update(int $comment, string $body, array $fields = []): string {
        $response = $this->admin()->post('/admin/?action=update_comment', $fields + [
            'hash' => $this->hash(), 'id' => (string) $comment, 'body' => $body, 'author' => 'Chyrp test',
            'author_email' => 'chyrp-test@example.test', 'author_url' => '', 'status' => 'denied',
        ]);
        $this->assertContains($response->status, [200, 302, 400]);
        return ($response->status == 302) ? '' : $response->body;
    }

    public function testLongerCommentsAreRefused(): void {
        $limit = fn(string $mark, string $unit) => "$mark $this->token".str_repeat($unit, intdiv(65536 - strlen("$mark $this->token"), strlen(str_replace("\r", '', $unit))));

        $refused = $this->add($limit('First', 'a').'a');
        $this->assertStringContainsString("Message can't be longer than 64 KB. This one has 64.1 KB.", $refused);
        $this->assertStringContainsString('class="big back" href="', $refused);
        $this->assertStringContainsString('/includes/error.js"', $refused);
        $this->assertSame("Message can't be longer than 64 KB. This one has 64.1 KB.".self::ERROR, $this->add($limit('First', 'a').'a', ['ajax' => 'true']));
        $this->assertSame("Message can't be longer than 64 KB. This one has 128 KB.".self::ERROR, $this->add(str_repeat('é', 65536), ['ajax' => 'true']));
        $this->assertNull($this->listed("First $this->token"));

        $this->assertSame('', $this->add($limit('Second', 'a')));
        $this->assertNotNull($this->listed("Second $this->token"));
        $this->assertStringStartsWith('{ "comment_id"', $this->add($limit('Third', "\r\n"), ['ajax' => 'true']));
        $this->assertNotNull($this->listed("Third $this->token"));
        $this->assertStringStartsWith('{ "comment_id"', $this->add($limit('Fourth', 'é'), ['ajax' => 'true']));
        $this->assertNotNull($this->listed("Fourth $this->token"));
    }

    public function testTheListsShowTheBeginningAsText(): void {
        $body = "<textarea>Open $this->token ".str_repeat('word ', 300).'</textarea> <script>alert(1)</script>';
        $response = $this->admin()->post('/?action=add_comment', [
            'post_id' => (string) $this->post, 'body' => $body, 'author' => 'Chyrp test', 'email' => 'chyrp-test@example.test', 'url' => '', 'ajax' => 'true',
        ]);
        $this->assertStringStartsWith('{ "comment_id"', $response->body);

        foreach (['manage_comments', 'manage_spam'] as $page) {
            $list = $this->page($this->admin(), "/admin/?action=$page&query=".urlencode("Open $this->token"))->body;
            $this->assertStringContainsString("Open $this->token word", $list);
            preg_match_all('~<tr class="excerpt">.*?</tr>~s', $list, $rows);
            $this->assertNotEmpty($rows[0]);
            $this->assertDoesNotMatchRegularExpression('~<textarea|<script~', implode($rows[0]));
            $this->assertMatchesRegularExpression('~name="comment\[(\d+)\]"~', $list);
            preg_match('~name="comment\[(\d+)\]"~', $list, $comment);
            $this->admin()->post('/admin/?action=bulk_comments', ['hash' => $this->hash(), "comment[$comment[1]]" => 'on', 'spam' => '']);
        }
    }

    public function testTheAuthorsDetailsFitTheirColumns(): void {
        $this->assertStringContainsString("Author can't be longer than 250 characters.", $this->add("Named $this->token", ['author' => str_repeat('n', 251)]));
        $this->assertStringContainsString("Website can't be longer than 128 characters.",
                                          $this->add("Named $this->token", ['url' => 'http://example.test/'.str_repeat('n', 109)]));
        $this->assertStringContainsString("E-Mail address can't be longer than 128 characters.",
                                          $this->add("Named $this->token", ['email' => 'chyrp@'.str_repeat(str_repeat('n', 59).'.', 2).'test']));
        $this->assertNull($this->listed("Named $this->token"));

        $this->assertSame('', $this->add("Named $this->token", ['author' => str_repeat('é', 250), 'url' => 'http://example.test/'.str_repeat('n', 108)]));
        $this->assertNotNull($this->listed("Named $this->token"));
    }

    public function testListsAreRefusedLikeEmptyFields(): void {
        $sent = fn(array $fields) => $this->guest()->postRaw('/?action=add_comment', http_build_query($fields + [
            'post_id' => (string) $this->post, 'body' => "Listed $this->token", 'author' => 'Chyrp test', 'email' => 'chyrp-test@example.test', 'url' => '', 'ajax' => 'true',
        ]), 'application/x-www-form-urlencoded')->body;

        $this->assertSame("Message can't be blank.".self::ERROR, $sent(['body' => ["Listed $this->token"]]));
        $this->assertSame("Author can't be blank.".self::ERROR, $sent(['author' => ['Chyrp test']]));
        $this->assertSame("E-Mail address can't be blank.".self::ERROR, $sent(['email' => ['chyrp-test@example.test']]));
        $this->assertNull($this->listed("Listed $this->token"));
        $this->assertStringStartsWith('{ "comment_id"', $sent(['url' => ['http://example.test/']]));

        $comment = $this->listed("Listed $this->token");
        $response = $this->admin()->postRaw('/admin/?action=update_comment', http_build_query([
            'hash' => $this->hash(), 'id' => (string) $comment, 'body' => ['x'], 'author' => ['x'], 'author_email' => ['x'], 'author_url' => ['x'], 'ajax' => 'true',
        ]), 'application/x-www-form-urlencoded');
        $this->assertStringStartsWith('{ "comment_id"', $response->body);
    }

    public function testAnOrdinaryCommentCantBeMadeTooLong(): void {
        $this->add("Short $this->token");
        $comment = $this->listed("Short $this->token");

        $long = "Short $this->token".str_repeat('a', 65536);
        $this->assertStringContainsString("Message can't be longer than 64 KB. This one has 64.1 KB.", $this->update($comment, $long));
        $this->assertStringEndsWith(self::ERROR, $this->update($comment, $long, ['ajax' => 'true']));
        $this->assertSame("Short $this->token", $this->saved($comment));
        $this->assertSame('', $this->update($comment, substr($long, 0, 65536)));
        $this->assertSame(substr($long, 0, 65536), $this->saved($comment));
    }

    public function testALongerCommentFromBeforeCanBeSavedButNotMadeLonger(): void {
        $comment = $this->listed("Long $this->token");
        $long = $this->long();
        $this->assertSame($long, $this->saved($comment), 'The import changed the text.');

        $browser = str_replace("\n", "\r\n", $long);
        $this->assertStringContainsString("Message can't be longer than 64 KB. This one has 68.4 KB.", $this->update($comment, $browser.'a'));
        $this->assertSame($long, $this->saved($comment));

        $this->assertSame('', $this->update($comment, $browser, ['status' => 'approved']));
        $this->assertSame($long, $this->saved($comment));
        $this->assertStringStartsWith('{ "comment_id"', $this->update($comment, $browser, ['status' => 'approved', 'ajax' => 'true']));

        $this->assertSame('', $this->update($comment, substr($browser, 0, -12)));
        $this->assertSame(substr($long, 0, -10), $this->saved($comment));
        $this->assertStringContainsString("Message can't be longer", $this->update($comment, $browser));
    }

    public function testALongerCommentFromBeforeCanBeModeratedAndDeleted(): void {
        $moderate = fn(int $comment, string $action, string $from = '') =>
            $this->assertSame(302, $this->admin()->post("/admin/?action=bulk_comments$from", ['hash' => $this->hash(), "comment[$comment]" => 'on', $action => ''])->status);
        $shown = fn() => substr_count($this->page($this->guest(), "/?action=view&url=chyrp-test-$this->token")->body, "Long $this->token");

        $waiting = $this->listed("Long $this->token");
        $spam = $this->listed("Long $this->token", 'manage_spam');
        $this->assertNotNull($spam);
        $this->assertSame(0, $shown());

        $moderate($waiting, 'approve');
        $this->assertSame(1, $shown());
        $this->assertSame($this->long(), $this->saved($waiting), 'Approving the comment changed its text.');
        $moderate($waiting, 'deny');
        $this->assertSame(0, $shown());

        $moderate($waiting, 'delete');
        $this->assertNull($this->listed("Long $this->token"));
        $moderate($spam, 'approve', '&from=manage_spam');
        $this->assertSame(1, $shown());
        $this->assertSame(302, $this->admin()->post('/admin/?action=destroy_comment', ['hash' => $this->hash(), 'id' => (string) $spam, 'destroy' => 'indubitably'])->status);
        $this->assertSame(0, $shown());
    }
}
