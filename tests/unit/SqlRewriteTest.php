<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * SQL::query() rewrites table definitions for each adapter: utf8mb4 on MySQL,
 * PostgreSQL's types. The rewritten SQL runs on an in-memory SQLite database,
 * which accepts PostgreSQL's type names and keeps the statement in
 * sqlite_master. Each test runs in its own process with the Attachments
 * stand-ins (attachment_stubs.php).
 */
#[RunTestsInSeparateProcesses]
#[RequiresPhpExtension('pdo_sqlite')]
final class SqlRewriteTest extends UnitTestCase {
    private const TABLE = 'CREATE TABLE IF NOT EXISTS __things (
                               id INTEGER PRIMARY KEY AUTO_INCREMENT,
                               body LONGTEXT,
                               created_at DATETIME DEFAULT NULL
                           ) DEFAULT CHARSET=utf8';

    protected function setUp(): void {
        $level = error_reporting(E_ALL & ~E_DEPRECATED);
        self::load('class/Model.php');
        require_once __DIR__.'/../src/attachment_stubs.php';
        self::load('class/SQL.php');
        error_reporting($level);

        \SQL::current()->connect();
        \SQL::current()->adapter = 'pgsql';
    }

    private static function rewritten(string $adapter, string $text): string {
        $sql = \SQL::current();
        $sql->adapter = $adapter;
        return $sql->query("SELECT '$text' AS text")->fetchColumn();
    }

    public function testMysqlTablesAreCreatedAsUtf8mb4(): void {
        $this->assertSame(') DEFAULT CHARSET=utf8mb4', self::rewritten('mysql', ') DEFAULT CHARSET=utf8'));
        $this->assertSame(') DEFAULT CHARSET=utf8mb4', self::rewritten('mysql', ') DEFAULT CHARSET=UTF8'));
        $this->assertSame(') DEFAULT CHARSET=utf8mb4', self::rewritten('mysql', ') DEFAULT CHARSET=utf8mb4'));
        $this->assertSame(') DEFAULT CHARSET=utf8mb3', self::rewritten('mysql', ') DEFAULT CHARSET=utf8mb3'));
        $this->assertSame(') DEFAULT CHARSET=utf8mb4 ENGINE=InnoDB', self::rewritten('mysql', ') DEFAULT CHARSET=utf8 ENGINE=InnoDB'));
    }

    public function testOtherAdaptersDropTheCharset(): void {
        foreach (['pgsql', 'sqlite'] as $adapter) {
            $this->assertSame(')', self::rewritten($adapter, ') DEFAULT CHARSET=utf8'), $adapter);
            $this->assertSame(')', self::rewritten($adapter, ') DEFAULT CHARSET=utf8mb4'), $adapter);
            $this->assertSame(')', self::rewritten($adapter, ') DEFAULT CHARSET=utf8mb3'), $adapter);
        }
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
