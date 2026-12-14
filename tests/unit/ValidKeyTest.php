<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;

/** valid_key(): whether request data carries the visitor's security key. */
#[\PHPUnit\Framework\Attributes\IgnoreDeprecations]
final class ValidKeyTest extends UnitTestCase {
    private const KEY = '0e12345678901234567890123456789012345678';

    public static function setUpBeforeClass(): void {
        parent::setUpBeforeClass();
        require_once __DIR__.'/../src/read_more_stubs.php';
    }

    protected function setUp(): void {
        \Config::current()->secure_hashkey = self::KEY;
    }

    protected function tearDown(): void {
        unset(\Config::current()->secure_hashkey);
    }

    public function testTheKeyIsAccepted(): void {
        $this->assertTrue(valid_key(array('hash' => self::KEY, 'other' => 'x')));
    }

    public function testAnythingElseIsRefused(): void {
        $this->assertFalse(valid_key(array()));
        $this->assertFalse(valid_key(array('other' => self::KEY)));
        $this->assertFalse(valid_key(array('hash' => '')));
        $this->assertFalse(valid_key(array('hash' => null)));
        $this->assertFalse(valid_key(array('hash' => substr(self::KEY, 0, -1))));
        $this->assertFalse(valid_key(array('hash' => strtoupper(self::KEY))));
        $this->assertFalse(valid_key(array('hash' => array(self::KEY))));
        $this->assertFalse(valid_key(array('hash' => 0)));
    }

    public function testKeysThatLookLikeNumbersAreComparedAsText(): void {
        $this->assertFalse(valid_key(array('hash' => '0')));
        $this->assertFalse(valid_key(array('hash' => '0e99999999999999999999999999999999999999')));
    }
}
