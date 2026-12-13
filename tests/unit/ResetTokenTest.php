<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;

/** User::reset_token_valid(): which lost password links are accepted. */
final class ResetTokenTest extends UnitTestCase
{
    private const NOW = 1800000000;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        $level = error_reporting(E_ALL & ~E_DEPRECATED);
        require_once INCLUDES_DIR."/class/Model.php";
        require_once INCLUDES_DIR."/model/User.php";
        error_reporting($level);
    }

    private static function token(int $issued): string
    {
        return $issued."-".bin2hex(random_bytes(16));
    }

    public function testMatchingTokenFromTheLastDayIsAccepted(): void
    {
        foreach ([self::NOW, self::NOW - 3600, self::NOW - 86400] as $issued) {
            $token = self::token($issued);
            $this->assertTrue(\User::reset_token_valid(\User::reset_token_hash($token), $token, self::NOW), "A token issued at $issued was refused.");
        }
    }

    public function testExpiredOrFutureTokenIsRefused(): void
    {
        foreach ([self::NOW - 86401, self::NOW + 60] as $issued) {
            $token = self::token($issued);
            $this->assertFalse(\User::reset_token_valid(\User::reset_token_hash($token), $token, self::NOW), "A token issued at $issued was accepted.");
        }
    }

    public function testTokenMustMatchTheStoredHash(): void
    {
        $token = self::token(self::NOW);
        $this->assertFalse(\User::reset_token_valid(\User::reset_token_hash(self::token(self::NOW)), $token, self::NOW));
        $this->assertFalse(\User::reset_token_valid($token, $token, self::NOW), "The token itself was accepted as the stored value.");
        $this->assertFalse(\User::reset_token_valid(null, $token, self::NOW));
        $this->assertFalse(\User::reset_token_valid("", "", self::NOW));
    }

    public function testRetimedTokenIsRefused(): void
    {
        $token = self::token(self::NOW - 90000);
        $retimed = self::NOW.substr($token, strpos($token, "-"));
        $this->assertFalse(\User::reset_token_valid(\User::reset_token_hash($token), $retimed, self::NOW));
    }

    public function testRegistrationTokensAreNotResetTokens(): void
    {
        $token = bin2hex(random_bytes(20));
        $this->assertFalse(\User::reset_token_valid($token, $token, self::NOW));
        $this->assertFalse(\User::reset_token_valid(\User::reset_token_hash($token), $token, self::NOW));
        $this->assertFalse(\User::reset_token_valid(sha1($token), $token, self::NOW));
        $token = self::token(self::NOW)."\n";
        $this->assertFalse(\User::reset_token_valid(\User::reset_token_hash($token), $token, self::NOW));
    }

    public function testStoredResetTokensCantPassForConfirmationTokens(): void
    {
        $stored = \User::reset_token_hash(self::token(self::NOW));
        $this->assertSame(40, strlen($stored), "The stored token doesn't fit users.token.");
        $this->assertStringStartsWith("reset-", $stored);
        $this->assertFalse(\User::reset_token_valid(sha1(self::token(self::NOW)), self::token(self::NOW), self::NOW));
    }
}
