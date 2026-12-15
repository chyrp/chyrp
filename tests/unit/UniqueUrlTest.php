<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * unused_url(), shared_urls() and add_url_index() on an in-memory SQLite
 * database. Each test runs in its own process, with UPGRADING on (so that a
 * failed index is reported, not shown as an error) and the Attachments
 * stand-ins (attachment_stubs.php).
 */
#[RunTestsInSeparateProcesses]
#[RequiresPhpExtension('pdo_sqlite')]
final class UniqueUrlTest extends UnitTestCase {
    protected function setUp(): void {
        define('UPGRADING', true);
        $level = error_reporting(E_ALL & ~E_DEPRECATED);
        self::load('class/Model.php');
        require_once __DIR__.'/../src/attachment_stubs.php';
        self::load('class/SQL.php');
        self::load('helpers/schema.php');
        error_reporting($level);

        \SQL::current()->connect();
        \SQL::current()->query('CREATE TABLE posts (id INTEGER PRIMARY KEY, clean VARCHAR(128) DEFAULT \'\', url VARCHAR(128) DEFAULT \'\')');
    }

    private static function post(string $url): int {
        \SQL::current()->insert('posts', ['clean' => $url, 'url' => $url]);
        return (int) \SQL::current()->latest('posts');
    }

    public function testAFreeUrlIsKept(): void {
        self::post('bar');
        $this->assertSame('foo', unused_url('posts', 'foo'));
        $this->assertSame('', unused_url('posts', ''));
    }

    public function testATakenUrlGetsTheFirstFreeNumber(): void {
        self::post('foo');
        self::post('foo-2');
        self::post('foo-4');
        $this->assertSame('foo-3', unused_url('posts', 'foo'));
        $this->assertSame('foo-2-2', unused_url('posts', 'foo-2'));
    }

    public function testTheRowBeingEditedIsLeftOut(): void {
        $id = self::post('foo');
        $this->assertSame('foo', unused_url('posts', 'foo', $id));
        $this->assertSame('foo-2', unused_url('posts', 'foo', $id + 1));
    }

    public function testSharedUrlsAreFoundWithTheirRows(): void {
        $first = self::post('foo');
        self::post('bar');
        $second = self::post('foo');

        $this->assertSame(['foo' => [$first, $second]], array_map(fn($ids) => array_map('intval', $ids), shared_urls('posts')));
        $this->assertFalse(add_url_index('posts'));

        \SQL::current()->update('posts', ['id' => $second], ['url' => 'foo-2']);
        $this->assertSame([], shared_urls('posts'));
        $this->assertTrue(add_url_index('posts'));
        $this->assertNull(add_url_index('posts'));
    }
}
