<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/** Over plain HTTP the session cookie works without Secure, and keeps HttpOnly and SameSite=Lax. */
final class SessionCookieTest extends TestCase {
    private function cookie(string ...$headers): string {
        if (str_starts_with(self::baseUrl(), 'https:'))
            $this->markTestSkipped('The site under test is served over HTTPS.');

        $client = $this->guest();
        foreach ($headers as $header)
            $client->sendHeader($header);

        $response = $client->post('/?action=login', ['login' => getenv('CHYRP_TEST_LOGIN'), 'password' => getenv('CHYRP_TEST_PASSWORD'), 'submit' => '1']);
        $this->assertSame(302, $response->status, 'Logging in failed.');

        $cookies = array_values(array_filter($response->headers('set-cookie'), fn($line) => str_starts_with($line, 'ChyrpSession=')));
        $this->assertCount(1, $cookies, 'The session cookie was not sent.');
        $this->assertSame(200, $client->get('/admin/')->status, 'The session cookie did not keep the login.');
        return $cookies[0];
    }

    public function testCookieOverPlainHttp(): void {
        $this->admin();
        $cookie = $this->cookie();
        $this->assertDoesNotMatchRegularExpression('/;\s*secure\b/i', $cookie);
        $this->assertMatchesRegularExpression('/;\s*httponly\b/i', $cookie);
        $this->assertMatchesRegularExpression('/;\s*samesite=Lax\b/i', $cookie);
    }

    public function testForwardedProtoAloneDoesNotMakeItSecure(): void {
        $this->admin();
        $this->assertDoesNotMatchRegularExpression('/;\s*secure\b/i', $this->cookie('X-Forwarded-Proto: https'));
    }
}
