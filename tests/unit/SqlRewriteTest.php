<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * SQL::query() rewrites MySQL table definitions for PostgreSQL. The rewritten
 * SQL runs on an in-memory SQLite database, which accepts PostgreSQL's type
 * names and keeps the statement in sqlite_master. Each test runs in its own
 * process with the Attachments stand-ins (attachment_stubs.php).
 */
#[RunTestsInSeparateProcesses]
#[RequiresPhpExtension('pdo_sqlite')]
final class SqlRewriteTest extends UnitTestCase {
    private const TABLE = "CREATE TABLE IF NOT EXISTS __things (
                               id INTEGER PRIMARY KEY AUTO_INCREMENT,
                               body LONGTEXT,
                               created_at DATETIME DEFAULT NULL
                           ) DEFAULT CHARSET=utf8";

    protected function setUp(): void {
        $level = error_reporting(E_ALL & ~E_DEPRECATED);
        self::load('class/Model.php');
        require_once __DIR__.'/../src/attachment_stubs.php';
        self::load('class/SQL.php');
        error_reporting($level);

        \SQL::current()->connect();
        \SQL::current()->adapter = 'pgsql';
    }

    public function testPostgresqlTablesCanBeCreatedTwice(): void {
        $sql = \SQL::current();
        $sql->query(self::TABLE);
        $sql->query(self::TABLE);

        $created = $sql->query("SELECT sql FROM sqlite_master WHERE name = 'things'")->fetchColumn();
        $this->assertStringContainsString('id SERIAL PRIMARY KEY,', $created);
        $this->assertStringContainsString('body TEXT,', $created);
        $this->assertStringContainsString('created_at TIMESTAMP DEFAULT NULL', $created);
        $this->assertStringNotContainsString('CHARSET', $created);
    }
}
