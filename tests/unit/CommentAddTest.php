<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Comment::add() on an in-memory SQLite database: a new comment has no
 * "last updated" date until one is given. Each test runs in its own process
 * with the Attachments stand-ins (attachment_stubs.php).
 */
#[RunTestsInSeparateProcesses]
#[RequiresPhpExtension('pdo_sqlite')]
final class CommentAddTest extends UnitTestCase {
    protected function setUp(): void {
        $level = error_reporting(E_ALL & ~E_DEPRECATED);
        self::load('class/Model.php');
        require_once __DIR__.'/../src/attachment_stubs.php';
        self::load('class/SQL.php');
        require_once self::ROOT.'/modules/comments/comments.php';
        error_reporting($level);

        if (!class_exists(\Post::class))
            class_alias(get_class(new class { public int $id = 1; public bool $no_results = false; }), 'Post');

        \Config::current()->guest_group = 5;
        \SQL::current()->connect();
        \SQL::current()->query('CREATE TABLE permissions (id VARCHAR(100), name VARCHAR(100), group_id INTEGER)');
        \Comments::__install();
    }

    private static function add(?string $updated_at = null): \Comment {
        return \Comment::add('Hello', 'Ann', '', 'ann@example.test', '127.0.0.1', 'agent', 'denied', 1, 0, 0, false,
                             '2026-01-02 03:04:05', $updated_at);
    }

    private static function stored(int $id): mixed {
        return \SQL::current()->select('comments', 'updated_at', ['id' => $id])->fetchColumn();
    }

    public function testNewCommentHasNoUpdatedDate(): void {
        $comment = self::add();
        $this->assertNull(self::stored($comment->id));
        $this->assertEmpty($comment->updated);
    }

    public function testZeroDateIsNotStored(): void {
        $this->assertNull(self::stored(self::add('0000-00-00 00:00:00')->id));
    }

    public function testGivenUpdatedDateIsKept(): void {
        $comment = self::add('2026-02-03 04:05:06');
        $this->assertSame('2026-02-03 04:05:06', self::stored($comment->id));
        $this->assertTrue($comment->updated);
    }

    private static function typed(string $status, ?string $type = null): array {
        $comment = \Comment::add('Hello', 'Ann', '', '', '127.0.0.1', 'agent', $status, 1, 0, 0, false, null, null, $type);

        return array_values(\SQL::current()->select('comments', ['status', 'type'], ['id' => $comment->id])->fetch());
    }

    public function testLongUserAgentIsCutToTheColumnsLength(): void {
        $comment = \Comment::add('Hello', 'Ann', '', '', '127.0.0.1', str_repeat('é', 300), 'approved', 1, 0, 0, false);
        $stored = \SQL::current()->select('comments', 'author_agent', ['id' => $comment->id])->fetchColumn();
        $this->assertSame(str_repeat('é', 255), $stored);
    }

    public function testEveryCommentHasAKnownType(): void {
        $this->assertSame(['approved', 'comment'], self::typed('approved'));
        $this->assertSame(['trackback', 'trackback'], self::typed('trackback'));
        $this->assertSame(['pingback', 'pingback'], self::typed('approved', 'pingback'));
        $this->assertSame(['denied', 'pingback'], self::typed('denied', 'pingback'));
        $this->assertSame(['approved', 'comment'], self::typed('trackback', 'marker'));
        $this->assertSame(['denied', 'comment'], self::typed('denied', 'marker'));
        $this->assertSame(['waiting', 'comment'], self::typed('waiting'));
    }

    public function testOnlyChyrpsStatusesAreKnown(): void {
        foreach (['approved', 'denied', 'spam', 'trackback', 'pingback'] as $status)
            $this->assertSame($status, \Comment::known_status($status));
        foreach (['', 'marker', null, ['approved'], true] as $status)
            $this->assertSame('denied', \Comment::known_status($status));
        $this->assertSame('approved', \Comment::known_status('marker', 'approved'));
    }

    public function testPingsAreHeldUnlessTheOwnerSaysOtherwise(): void {
        $this->assertTrue(\Comment::holds_pings());
        \Config::current()->set('hold_pings', false);
        $this->assertFalse(\Comment::holds_pings());
        unset(\Config::current()->hold_pings);
        $this->assertTrue(\Comment::holds_pings());
    }

    public function testCommentsAreSavedBeforeTheTypeColumnExists(): void {
        \SQL::current()->query('ALTER TABLE comments DROP COLUMN type');

        $this->assertSame('comment', self::add()->type);
        $ping = \Comment::add('Hello', 'Ann', '', '', '127.0.0.1', 'agent', 'pingback', 1, 0, 0, false);
        $this->assertSame(['pingback', 'pingback'], [$ping->status, $ping->type]);
        \Group::$permissions = ['add_comment'];
        $this->assertFalse(\Comment::accepts_pings((object) ['id' => 1, 'no_results' => false]));
    }

    public function testPingsNeedGuestsWhoMayComment(): void {
        $this->assertFalse(\Comment::accepts_pings((object) ['id' => 1, 'no_results' => false]));
        \Group::$permissions = ['add_comment'];
        $this->assertTrue(\Comment::accepts_pings((object) ['id' => 1, 'no_results' => false]));
        $this->assertFalse(\Comment::accepts_pings((object) ['id' => 1, 'no_results' => false, 'comment_status' => 'closed']));
    }
}
