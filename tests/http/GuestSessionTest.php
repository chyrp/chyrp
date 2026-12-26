<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/** Visitors who aren't logged in don't leave a stored session behind (#236). */
final class GuestSessionTest extends TestCase {
    private function loginAfter(callable $before): string {
        $login = 'chyrptest'.bin2hex(random_bytes(4));
        $password = bin2hex(random_bytes(8));
        $id = $this->createUser($login, 'Friend', true, $password);
        try {
            $client = $this->guest();
            $before($client);
            $client->sendHeader('Referer: '.self::baseUrl().'/?action=login');
            $response = $client->post('/?action=login', ['login' => $login, 'password' => $password, 'submit' => '1']);
            $this->assertSame(302, $response->status, 'Logging in failed.');
            return (string) $response->header('location');
        } finally {
            $this->deleteUser($id);
        }
    }

    public function testVisitingAPageStoresNothingForLaterRequests(): void {
        $location = $this->loginAfter(function ($client) {
            $this->page($client, '/?action=archive');
        });
        $this->assertStringNotContainsString('action=archive', $location,
                                             'A page visit without logging in was stored in a session.');
    }

    public function testLoggingInReturnsToThePageYouCameFrom(): void {
        $location = $this->loginAfter(function ($client) {
            $client->sendHeader('Referer: '.self::baseUrl().'/?action=archive');
            $this->page($client, '/?action=login');
        });
        $this->assertStringContainsString('action=archive', $location, "Logging in didn't return to the page the login link was on.");
    }

    public function testOpeningTheLoginPageFromElsewhereForgetsAnEarlierPage(): void {
        $location = $this->loginAfter(function ($client) {
            $client->sendHeader('Referer: '.self::baseUrl().'/?action=archive');
            $this->page($client, '/?action=login');
            $client->sendHeader('Referer: https://elsewhere.example/');
            $this->page($client, '/?action=login');
        });
        $this->assertStringNotContainsString('action=archive', $location,
                                             'Logging in went back to a page from an earlier visit to the login page.');
    }

    public function testLoggingInFromAnotherSiteReturnsHome(): void {
        $location = $this->loginAfter(function ($client) {
            $client->sendHeader('Referer: https://elsewhere.example/?action=archive');
            $this->page($client, '/?action=login');
        });
        $this->assertStringNotContainsString('elsewhere.example', $location, 'Logging in redirected to another site.');
        $this->assertStringNotContainsString('action=archive', $location);
    }

    public function testSessionCookieIsHttpOnly(): void {
        $cookies = preg_grep('/^ChyrpSession=/', $this->page($this->guest(), '/')->headers('set-cookie'));
        $this->assertCount(1, $cookies, 'No session cookie was set.');
        $cookie = reset($cookies);
        $this->assertMatchesRegularExpression('/;\s*HttpOnly/i', $cookie, 'The session cookie can be read by scripts.');
    }

    public function testCookieNoticeFollowsItsSetting(): void {
        $settings = $this->page($this->admin(), '/admin/?action=general_settings')->body;
        $this->assertSame(1, preg_match('~<input [^>]*name="cookies_notification"([^>]*)>~', $settings, $box));

        $this->assertSame(str_contains($box[1], 'checked'), str_contains($this->page($this->guest(), '/')->body, 'agreeing to our use of cookies'),
                          'The cookie notice and its setting differ.');
    }

    public function testCookieNoticeShowsOnce(): void {
        $client = $this->guest();
        $first = $this->page($client, '/')->body;
        if (!str_contains($first, 'agreeing to our use of cookies'))
            $this->markTestSkipped('The cookie notice is turned off.');

        $this->assertStringNotContainsString('agreeing to our use of cookies', $this->page($client, '/')->body,
                                             'The cookie notice showed again on the next page.');
    }
}
