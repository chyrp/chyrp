<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\Client;
use Chyrp\Tests\TestCase;

/**
 * A session cookie only ever stands for the session stored under exactly that ID: one that
 * reads as a number on MySQL and MariaDB opens, logs out and changes no one else's session.
 * An ID of another form than PHP's is replaced with a new one; a guest keeps the cookie they have.
 */
final class SessionIdTest extends TestCase {
    /** @var array<string, Client> Logged-in administrator sessions, by session ID. */
    private array $sessions = [];

    protected function setUp(): void {
        $login = getenv('CHYRP_TEST_LOGIN');
        $password = getenv('CHYRP_TEST_PASSWORD');
        if (!$login or $password === false)
            $this->markTestSkipped('Set CHYRP_TEST_LOGIN and CHYRP_TEST_PASSWORD to run admin tests.');

        # Log in until there is a session whose ID starts with a letter and one that starts with a digit.
        for ($try = 0; $try < 30 and count(array_unique(array_map(fn($id) => ctype_digit($id[0]), array_keys($this->sessions)))) < 2; $try++) {
            $client = $this->guest();
            $client->get('/?action=login');
            $response = $client->post('/?action=login', ['login' => $login, 'password' => $password, 'submit' => '1']);
            $this->assertSame(302, $response->status, 'Logging in failed.');
            $id = self::cookie($response);
            $this->assertNotNull($id, 'Logging in set no session cookie.');
            $this->sessions[$id] = $client;
        }
    }

    protected function tearDown(): void {
        foreach ($this->sessions as $client)
            $client->get('/?action=logout');
    }

    private static function cookie(\Chyrp\Tests\Response $response): ?string {
        foreach ($response->headers('set-cookie') as $line)
            if (preg_match('/^ChyrpSession=([^;]*)/', $line, $match) and $match[1] !== 'deleted')
                $id = $match[1];

        return $id ?? null;
    }

    /** Cookie values that MySQL and MariaDB read as the same number as the session ID $id. */
    private static function numbers(string $id): array {
        preg_match('/^[0-9]*(?:e[0-9]+)?/', $id, $match);
        if ($match[0] === '')
            return ['0', '00', '0e0', '-0', '0.0'];

        $numbers = [$match[0], '0'.$match[0]];
        if (!str_contains($match[0], 'e'))
            $numbers[] = $match[0].'.0';

        return $numbers;
    }

    private function stranger(string $cookie): Client {
        $client = $this->guest();
        $client->plantCookie('ChyrpSession', $cookie);
        return $client;
    }

    private function assertStillLoggedIn(): void {
        foreach ($this->sessions as $id => $client)
            $this->assertSame(200, $client->get('/admin/?action=write_post')->status, "The administrator's session $id no longer works.");
    }

    public function testANumberOpensNoOneElsesSession(): void {
        $this->assertStillLoggedIn();
        foreach (array_keys($this->sessions) as $id)
            foreach (self::numbers($id) as $number)
                $this->assertSame(403, $this->stranger($number)->get('/admin/?action=write_post')->status,
                                  "Session cookie \"$number\" opened the administrator's session $id.");
    }

    public function testANumberLogsNoOneOut(): void {
        foreach (array_keys($this->sessions) as $id)
            foreach (self::numbers($id) as $number)
                $this->stranger($number)->get('/?action=logout');

        $this->assertStillLoggedIn();
    }

    public function testANumberChangesNoOneElsesSession(): void {
        foreach (array_keys($this->sessions) as $id)
            foreach (self::numbers($id) as $number) {
                $stranger = $this->stranger($number);
                $stranger->sendHeader('Referer: '.self::baseUrl().'/?action=archive');
                $stranger->get('/?action=login');
            }

        $this->assertStillLoggedIn();
    }

    public function testAMalformedIdIsReplaced(): void {
        foreach (['0', '00', '2531', 'abcdef', str_repeat('1', 32)] as $malformed) {
            $stranger = $this->stranger($malformed);
            $stranger->sendHeader('Referer: '.self::baseUrl().'/?action=archive');
            $response = $stranger->get('/?action=login');
            $this->assertSame(200, $response->status);
            $this->assertSame([], $response->phpErrors());
            $new = self::cookie($response);
            $this->assertNotNull($new, "Session ID \"$malformed\" was kept.");
            $this->assertNotSame($malformed, $new);
            $this->assertMatchesRegularExpression('/^[0-9a-f]{32}$/D', $new);
        }
    }

    public function testAGuestKeepsTheirCookie(): void {
        $guest = $this->guest();
        $this->assertNotNull(self::cookie($this->page($guest, '/')), 'A new guest got no session cookie.');
        $this->assertNull(self::cookie($this->page($guest, '/')), 'A guest got a new session cookie on the next page.');

        $guest->sendHeader('Referer: '.self::baseUrl().'/?action=archive');
        $this->page($guest, '/?action=login');
        $this->assertNull(self::cookie($this->page($guest, '/?action=login')), 'A guest with session data got a new session cookie.');

        $planted = $this->stranger(bin2hex(random_bytes(16)));
        $this->assertNull(self::cookie($this->page($planted, '/')), 'A well-formed cookie without a stored session was replaced.');
    }
}
