<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;

/** Hashing a password raises nothing, and hashes from earlier versions still verify. */
final class PasswordHashTest extends UnitTestCase {
    public static function setUpBeforeClass(): void {
        parent::setUpBeforeClass();
        self::load('lib/PasswordHash.php');
    }

    /** @return string[] */
    private static function errors(callable $run): array {
        $errors = [];
        set_error_handler(function (int $level, string $text, string $file, int $line) use (&$errors): bool {
            $errors[] = basename($file).':'.$line.' '.$text;
            return true;
        });

        try {
            $run();
        } finally {
            restore_error_handler();
        }

        return $errors;
    }

    public function testHashingRaisesNothing(): void {
        $hasher = new \PasswordHash(8, false);
        $hash = '';

        $this->assertSame([], self::errors(function () use ($hasher, &$hash): void {
            $hash = $hasher->HashPassword('correct horse');
        }));
        $this->assertStringStartsWith('$2a$08$', $hash);
        $this->assertTrue($hasher->CheckPassword('correct horse', $hash));
        $this->assertFalse($hasher->CheckPassword('wrong horse', $hash));
    }

    public function testTheSaltIsUnchanged(): void {
        $hasher = new \PasswordHash(8, false);
        $salt = '';

        $this->assertSame([], self::errors(function () use ($hasher, &$salt): void {
            $salt = $hasher->gensalt_blowfish('0123456789abcdef');
        }));
        $this->assertSame('$2a$08$KBCwKxOzLha2MUDgW0PjXe', $salt);
    }

    public function testEarlierHashesStillVerify(): void {
        $hasher = new \PasswordHash(8, false);
        $hash = '$2a$08$nSL3in8bOrkNfvY4VokRpeclLaEut.hzDtGgPj4M4iwkICif0YvzG';

        $this->assertTrue($hasher->CheckPassword('correct horse', $hash));
        $this->assertFalse($hasher->CheckPassword('wrong horse', $hash));
    }
}
