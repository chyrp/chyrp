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
}
