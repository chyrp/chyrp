<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;

/** Session::write(): empty sessions are fine to write, and an emptied one doesn't keep its old data. */
final class SessionTest extends UnitTestCase {
    public static function setUpBeforeClass(): void {
        parent::setUpBeforeClass();
        require_once __DIR__.'/../src/session_stubs.php';
        require_once INCLUDES_DIR.'/class/Session.php';
    }

    public static function storedRows(): array {
        return array('PDO without a row'    => array(false, ''),
                     'MySQLi without a row' => array(array(), ''),
                     'empty row'            => array('', ''),
                     'stored data'          => array('user_id|i:1;', 'user_id|i:1;'));
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('storedRows')]
    public function testReadReturnsAString(string|array|false $stored, string $expected): void {
        \SQL::$stored = $stored;
        $session = (new \ReflectionClass(\Session::class))->newInstanceWithoutConstructor();
        $this->assertSame($expected, $session->read('abc'));
    }

    private function session(string|false $stored): \Session {
        \SQL::$stored = $stored;
        \SQL::$calls = array();
        $session = (new \ReflectionClass(\Session::class))->newInstanceWithoutConstructor();
        $session->read('abc');
        return $session;
    }

    private function calls(string $kind): array {
        return array_values(array_filter(\SQL::$calls, fn($call) => $call[0] === $kind));
    }

    public function testEmptySessionWithNothingStoredIsWrittenWithoutTouchingTheDatabase(): void {
        $session = $this->session(false);
        $this->assertTrue($session->write('abc', ''));
        $this->assertSame(array(array('select', array('id' => 'abc'))), \SQL::$calls);
    }

    public function testEmptiedSessionDeletesItsRow(): void {
        $session = $this->session('user_id|i:1;');
        $this->assertTrue($session->write('abc', ''));
        $this->assertSame(array(array('delete', 'abc')), $this->calls('delete'));

        \SQL::$stored = false;
        $this->assertTrue($session->write('abc', 'user_id|i:1;'));
        $this->assertSame(array(array('insert', 'abc')), $this->calls('insert'), "Writing the old data back after emptying the session didn't store it.");
    }

    public function testSessionWithDataIsStored(): void {
        $session = $this->session(false);
        $this->assertTrue($session->write('abc', 'user_id|i:1;'));
        $this->assertSame(array(array('insert', 'abc')), $this->calls('insert'));

        $session = $this->session('user_id|i:1;');
        $this->assertTrue($session->write('abc', 'user_id|i:2;'));
        $this->assertSame(array(array('update', 'abc')), $this->calls('update'));
        $this->assertSame(array(), $this->calls('delete'));
    }
}
