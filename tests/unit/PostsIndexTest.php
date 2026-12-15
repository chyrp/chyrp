<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * add_posts_status_index() on an in-memory SQLite database: it adds the
 * index once and reports nothing when it's already there. Each test runs in
 * its own process with the Attachments stand-ins (attachment_stubs.php).
 */
#[RunTestsInSeparateProcesses]
#[RequiresPhpExtension('pdo_sqlite')]
final class PostsIndexTest extends UnitTestCase {
    protected function setUp(): void {
        $level = error_reporting(E_ALL & ~E_DEPRECATED);
        self::load('class/Model.php');
        require_once __DIR__.'/../src/attachment_stubs.php';
        self::load('class/SQL.php');
        self::load('helpers/schema.php');
        error_reporting($level);

        \SQL::current()->connect();
        \SQL::current()->query('CREATE TABLE posts (id INTEGER PRIMARY KEY, status VARCHAR(32), created_at DATETIME)');
    }

    public function testTheIndexIsAddedOnce(): void {
        $this->assertTrue(add_posts_status_index());
        $this->assertNull(add_posts_status_index());
        $this->assertSame(1, (int) \SQL::current()->query("SELECT COUNT(*) FROM sqlite_master
                                                           WHERE type = 'index' AND name = 'posts_status_created_at'")
                                                  ->fetchColumn());
    }
}
