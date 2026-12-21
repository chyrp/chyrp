<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

/**
 * Session on a real database: a session ID that looks like a number reads, finds,
 * changes and deletes no stored session. With CHYRP_TEST_ADAPTER, on the CI site's database.
 */
final class SessionStoreTest extends UnitTestCase {
    private const LETTER_FIRST = 'a0000000000000000000000000000000';
    private const DIGITS_FIRST = '2531d97a000000000000000000000000';
    private const DATA = 'user_id|s:1:"1";';

    private static function sql(): \SQL {
        $level = error_reporting(E_ALL & ~E_DEPRECATED);
        self::load('class/Model.php');
        require_once __DIR__.'/../src/attachment_stubs.php';
        self::load('class/SQL.php');
        require_once __DIR__.'/../src/session_stubs.php';
        self::load('class/Session.php');
        error_reporting($level);

        # Use the CI site's adapter when requested, otherwise SQLite in memory.
        if (getenv('CHYRP_TEST_ADAPTER'))
            \Config::current()->sql = [
                'adapter' => getenv('CHYRP_TEST_ADAPTER'), 'database' => getenv('SITE_DATABASE'),
                'host' => getenv('SITE_HOST'), 'username' => getenv('SITE_USERNAME'),
                'password' => getenv('SITE_PASSWORD'), 'prefix' => 'test_',
            ];

        $sql = \SQL::current();
        $sql->connect();
        $sql->query('CREATE TEMPORARY TABLE __sessions (id VARCHAR(40) DEFAULT \'\', data TEXT, user_id INTEGER DEFAULT 0,
                     created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL, PRIMARY KEY (id))');
        foreach ([self::LETTER_FIRST, self::DIGITS_FIRST] as $id)
            $sql->insert('sessions', ['id' => $id, 'data' => self::DATA, 'user_id' => 1, 'created_at' => '2026-12-01 00:00:00']);

        return $sql;
    }

    private static function session(): \Session {
        return (new \ReflectionClass(\Session::class))->newInstanceWithoutConstructor();
    }

    private function assertUntouched(\SQL $sql): void {
        $rows = $sql->select('sessions', 'id, data', null, 'id')->fetchAll();
        $this->assertSame([self::DIGITS_FIRST, self::LETTER_FIRST], array_column($rows, 'id'), 'A stored session was deleted or added to.');
        $this->assertSame([self::DATA, self::DATA], array_column($rows, 'data'), 'A stored session was changed.');
    }

    #[RunInSeparateProcess]
    public function testNumbersFindNoSession(): void {
        $sql = self::sql();
        foreach (['0', '00', '0e0', '-0', '0.0', '2531', '02531', '2531.0', '2.531e3'] as $id) {
            $this->assertSame('', self::session()->read($id), "Session ID \"$id\" read another session.");
            $this->assertFalse(self::session()->validateId($id), "Session ID \"$id\" was accepted.");
            self::session()->write($id, 'user_id|s:1:"2";');
            self::session()->destroy($id);
        }
        $this->assertUntouched($sql);
    }

    #[RunInSeparateProcess]
    public function testStoredSessionsAreStillFound(): void {
        $sql = self::sql();
        foreach ([self::LETTER_FIRST, self::DIGITS_FIRST] as $id) {
            $this->assertSame(self::DATA, self::session()->read($id));
            $this->assertTrue(self::session()->validateId($id));
        }
        $this->assertSame('', self::session()->read('b0000000000000000000000000000000'));
        $this->assertTrue(self::session()->validateId('b0000000000000000000000000000000'), 'A guest\'s well-formed ID was refused.');

        $session = self::session();
        $session->read(self::DIGITS_FIRST);
        $this->assertTrue($session->destroy(self::DIGITS_FIRST));
        $this->assertSame([self::LETTER_FIRST], array_column($sql->select('sessions', 'id')->fetchAll(), 'id'));
    }
}
