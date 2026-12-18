<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/** The session cookie is sent without a port or an IP address in its domain. */
final class SessionDomainTest extends TestCase {
    public static function hosts(): array {
        return array('IPv4 with port' => array('127.0.0.1:8080', ''),
                     'IPv6 with port' => array('[::1]:8080', ''),
                     'localhost'      => array('localhost:8080', ''),
                     'host with port' => array('blog.example.test:8080', 'blog.example.test'),
                     'www host'       => array('www.example.test', '.example.test'),
                     'www with port'  => array('www.example.test:8080', '.example.test'),
                     'odd host'       => array('example.test;domain=test', ''));
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('hosts')]
    public function testCookieDomain(string $host, string $domain): void {
        $client = $this->guest();
        $client->sendHeader("Host: $host");
        $response = $client->post('/?action=login', ['login' => getenv('CHYRP_TEST_LOGIN'), 'password' => getenv('CHYRP_TEST_PASSWORD'), 'submit' => '1']);
        $this->assertSame(302, $response->status, 'Logging in failed.');

        $cookies = array_values(array_filter($response->headers('set-cookie'), fn($line) => str_starts_with($line, 'ChyrpSession=')));
        $this->assertCount(1, $cookies, 'The session cookie was not sent.');
        $found = preg_match('/;\s*domain=([^;]*)/i', $cookies[0], $match) ? $match[1] : '';
        $this->assertSame($domain, $found);
    }
}
