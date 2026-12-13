<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;

/** Session's cookie is HttpOnly and keeps the host's other cookie settings. */
final class SessionCookieTest extends UnitTestCase {
    /** @return array<string, mixed> The cookie parameters after Session's constructor, run in its own PHP process. */
    private function cookie(string ...$ini): array {
        $code = '$_SERVER["HTTP_HOST"] = "blog.example.test"; require "'.addslashes(self::ROOT).'/includes/class/Session.php"; '.
                'new Session; echo json_encode(session_get_cookie_params());';
        $command = escapeshellarg(PHP_BINARY).' -d error_reporting="E_ALL&~E_DEPRECATED"';
        foreach ($ini as $setting)
            $command.= ' -d '.escapeshellarg($setting);
        exec($command.' -r '.escapeshellarg($code).' 2>&1', $out, $status);
        $this->assertSame(0, $status, implode("\n", $out));
        return json_decode(implode("\n", $out), true);
    }

    public function testCookieIsHttpOnly(): void {
        $this->assertTrue($this->cookie('session.cookie_httponly=0')['httponly']);
    }

    public function testHostSecureAndSameSiteSettingsAreKept(): void {
        $cookie = $this->cookie('session.cookie_secure=1', 'session.cookie_samesite=Strict');
        $this->assertTrue($cookie['secure'], 'The Secure flag from php.ini was dropped.');
        $this->assertSame('Strict', $cookie['samesite']);

        $this->assertFalse($this->cookie('session.cookie_secure=0')['secure']);
    }

    public function testSameSiteDefaultsToLax(): void {
        $this->assertSame('Lax', $this->cookie('session.cookie_samesite=')['samesite']);
    }
}
