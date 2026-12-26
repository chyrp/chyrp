<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * SQL::query() rewrites queries for each adapter: quoted table names, utf8mb4
 * on MySQL, PostgreSQL's types. The rewritten SQL runs on an in-memory SQLite database,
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

    private static function named(string $adapter, string $query, ?string $prefix = ''): string {
        $sql = \SQL::current();
        $sql->adapter = $adapter;
        $sql->prefix = $prefix;
        return (new \ReflectionMethod($sql, 'name_tables'))->invoke($sql, $query);
    }

    public function testTableNamesAreQuoted(): void {
        $query = 'SELECT COUNT(__groups.id) FROM __groups, __users WHERE (__users.group_id = __groups.id)';

        $this->assertSame('SELECT COUNT(`groups`.id) FROM `groups`, `users` WHERE (`users`.group_id = `groups`.id)', self::named('mysql', $query));
        foreach (['pgsql', 'sqlite'] as $adapter)
            $this->assertSame('SELECT COUNT("groups".id) FROM "groups", "users" WHERE ("users".group_id = "groups".id)', self::named($adapter, $query));

        $this->assertSame('SELECT id FROM `groups`', self::named('mysql', 'SELECT id FROM __groups', null));
        $this->assertSame('SELECT id FROM `my__groups`', self::named('mysql', 'SELECT id FROM __groups', 'my__'));
        $this->assertSame('SELECT id FROM `blog`.`c_groups`', self::named('mysql', 'SELECT id FROM __groups', 'blog.c_'));
        $this->assertSame('DROP TABLE `c_groups`', self::named('mysql', 'DROP TABLE `__groups`', 'c_'));
    }

    public function testPostgresqlTableNamesKeepTheirStoredCase(): void {
        $this->assertSame('SELECT id FROM "my_groups"', self::named('pgsql', 'SELECT id FROM __groups', 'My_'));
        $this->assertSame('SELECT id FROM `My_groups`', self::named('mysql', 'SELECT id FROM __groups', 'My_'));
    }

    public function testTextGetsThePrefixWithoutQuotes(): void {
        foreach (['mysql', 'pgsql', 'sqlite'] as $adapter)
            $this->assertSame("SELECT 1 WHERE name = 'c_groups' AND note = 'it''s c_groups' AND id = :c_id",
                              self::named($adapter, "SELECT 1 WHERE name = '__groups' AND note = 'it''s __groups' AND id = :__id", 'c_'));

        $this->assertSame("SELECT 'it\\'s c_a' FROM `c_b`", self::named('mysql', "SELECT 'it\\'s __a' FROM __b", 'c_'));
        $this->assertSame("SELECT 'c:\\' FROM \"c_b\"", self::named('sqlite', "SELECT 'c:\\' FROM __b", 'c_'));
    }
}
