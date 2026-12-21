<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/** Session's cookie is HttpOnly, Secure over HTTPS, and keeps the host's other cookie settings. */
final class SessionCookieTest extends UnitTestCase {
    /**
     * @param array<string, string> $server Values for $_SERVER besides the host.
     * @return array<string, mixed> The cookie parameters after Session's constructor, run in its own PHP process.
     */
    private function cookie(array $server = array(), string ...$ini): array {
        $code = '$_SERVER = array_merge($_SERVER, json_decode('.var_export(json_encode(array('HTTP_HOST' => 'blog.example.test') + $server), true).', true)); '.
                'require "'.addslashes(self::ROOT).'/includes/helpers/http.php"; '.
                'require "'.addslashes(self::ROOT).'/includes/class/Session.php"; '.
                'new Session; echo json_encode(session_get_cookie_params());';
        $command = escapeshellarg(PHP_BINARY).' -d error_reporting="E_ALL&~E_DEPRECATED"';
        foreach ($ini as $setting)
            $command.= ' -d '.escapeshellarg($setting);
        exec($command.' -r '.escapeshellarg($code).' 2>&1', $out, $status);
        $this->assertSame(0, $status, implode("\n", $out));
        return json_decode(implode("\n", $out), true);
    }

    public function testCookieIsHttpOnly(): void {
        $this->assertTrue($this->cookie(array(), 'session.cookie_httponly=0')['httponly']);
    }

    public function testHostSecureAndSameSiteSettingsAreKept(): void {
        $cookie = $this->cookie(array(), 'session.cookie_secure=1', 'session.cookie_samesite=Strict');
        $this->assertTrue($cookie['secure'], 'The Secure flag from php.ini was dropped.');
        $this->assertSame('Strict', $cookie['samesite']);

        $this->assertFalse($this->cookie(array(), 'session.cookie_secure=0')['secure']);
    }

    public function testSameSiteDefaultsToLax(): void {
        $this->assertSame('Lax', $this->cookie(array(), 'session.cookie_samesite=')['samesite']);
    }

    public static function requests(): array {
        return array('HTTPS on'            => array(array('HTTPS' => 'on', 'SERVER_PORT' => '443'), true),
                     'HTTPS on other port' => array(array('HTTPS' => 'on', 'SERVER_PORT' => '8443'), true),
                     'port 443'            => array(array('SERVER_PORT' => '443'), true),
                     'plain HTTP'          => array(array('SERVER_PORT' => '80'), false),
                     'local port'          => array(array('HTTP_HOST' => '127.0.0.1:8080', 'SERVER_PORT' => '8080'), false),
                     'HTTPS off'           => array(array('HTTPS' => 'off', 'SERVER_PORT' => '80'), false),
                     'no port'             => array(array(), false),
                     'forwarded header'    => array(array('HTTP_X_FORWARDED_PROTO' => 'https', 'SERVER_PORT' => '80'), false));
    }

    #[DataProvider('requests')]
    public function testSecureFollowsTheRequest(array $server, bool $secure): void {
        $cookie = $this->cookie($server, 'session.cookie_secure=0', 'session.cookie_samesite=');
        $this->assertSame($secure, $cookie['secure']);
        $this->assertTrue($cookie['httponly']);
        $this->assertSame('Lax', $cookie['samesite']);
    }
}
