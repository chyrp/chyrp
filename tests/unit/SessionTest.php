<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;

/**
 * Session::write(): empty sessions are fine to write, and an emptied one doesn't keep its old data.
 * IDs of another form than PHP's never reach the database.
 */
final class SessionTest extends UnitTestCase {
    private const ID = '9f3c2a1be4d5067f8a9b0c1d2e3f4a5b';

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
        $this->assertSame($expected, $session->read(self::ID));
    }

    private function session(string|false $stored): \Session {
        \SQL::$stored = $stored;
        \SQL::$calls = array();
        $session = (new \ReflectionClass(\Session::class))->newInstanceWithoutConstructor();
        $session->read(self::ID);
        return $session;
    }

    private function calls(string $kind): array {
        return array_values(array_filter(\SQL::$calls, fn($call) => $call[0] === $kind));
    }

    public function testEmptySessionWithNothingStoredIsWrittenWithoutTouchingTheDatabase(): void {
        $session = $this->session(false);
        $this->assertTrue($session->write(self::ID, ''));
        $this->assertSame(array(array('select', array('id' => self::ID))), \SQL::$calls);
    }

    public function testEmptiedSessionDeletesItsRow(): void {
        $session = $this->session('user_id|i:1;');
        $this->assertTrue($session->write(self::ID, ''));
        $this->assertSame(array(array('delete', self::ID)), $this->calls('delete'));

        \SQL::$stored = false;
        $this->assertTrue($session->write(self::ID, 'user_id|i:1;'));
        $this->assertSame(array(array('insert', self::ID)), $this->calls('insert'), "Writing the old data back after emptying the session didn't store it.");
    }

    public function testSessionWithDataIsStored(): void {
        $session = $this->session(false);
        $this->assertTrue($session->write(self::ID, 'user_id|i:1;'));
        $this->assertSame(array(array('insert', self::ID)), $this->calls('insert'));

        $session = $this->session('user_id|i:1;');
        $this->assertTrue($session->write(self::ID, 'user_id|i:2;'));
        $this->assertSame(array(array('update', self::ID)), $this->calls('update'));
        $this->assertSame(array(), $this->calls('delete'));
    }

    public static function otherIds(): array {
        return array('zero'           => array('0'),
                     'zeros'          => array('00'),
                     'zero exponent'  => array('0e0'),
                     'negative zero'  => array('-0'),
                     'leading digits' => array('2531'),
                     'decimal'        => array('2531.0'),
                     'long number'    => array(str_repeat('1', 32)),
                     'exponent'       => array('1'.str_repeat('0', 20).'e5'),
                     'too short'      => array('abcdef0123456789abcde'),
                     'too long'       => array(str_repeat('a', 41)),
                     'quote'          => array("9f3c2a1be4d5067f8a9b0c1d2e3f4a5'"),
                     'space'          => array('9f3c2a1be4d5067f8a9b0c1d2e3f4a5 '),
                     'line break'     => array("9f3c2a1be4d5067f8a9b0c1d2e3f4a5b\n"),
                     'empty'          => array(''));
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('otherIds')]
    public function testOtherIdsNeverReachTheDatabase(string $id): void {
        \SQL::$stored = 'user_id|s:1:"1";';
        \SQL::$calls = array();
        $session = (new \ReflectionClass(\Session::class))->newInstanceWithoutConstructor();

        $this->assertFalse(\Session::valid_id($id));
        $this->assertSame('', $session->read($id));
        $this->assertFalse($session->validateId($id));
        $this->assertFalse($session->write($id, 'user_id|s:1:"2";'));
        $this->assertFalse($session->write($id, ''));
        $this->assertFalse($session->destroy($id));
        $this->assertSame(array(), \SQL::$calls);
    }

    public static function phpIds(): array {
        return array('hex'         => array(self::ID),
                     'PHP, 5 bits' => array('0v1u2t3s4r5q6p7o8n9m0l1k2j'),
                     'PHP, 6 bits' => array('Zx-9,aB3cD4eF5gH6iJ7kL8'),
                     'sha1 length' => array(str_repeat('a1', 20)));
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('phpIds')]
    public function testIdsPhpMakesAreLookedUp(string $id): void {
        \SQL::$stored = 'user_id|s:1:"1";';
        \SQL::$calls = array();
        $session = (new \ReflectionClass(\Session::class))->newInstanceWithoutConstructor();

        $this->assertTrue(\Session::valid_id($id));
        $this->assertSame('user_id|s:1:"1";', $session->read($id));
        $this->assertTrue($session->validateId($id));
        $this->assertSame(array(array('select', array('id' => $id))), \SQL::$calls);
    }

    public function testNewIdsHaveTheRightForm(): void {
        $session = (new \ReflectionClass(\Session::class))->newInstanceWithoutConstructor();
        for ($i = 0; $i < 50; $i++)
            $this->assertMatchesRegularExpression('/^[0-9a-f]{32}$/D', $session->create_sid());
    }
}
