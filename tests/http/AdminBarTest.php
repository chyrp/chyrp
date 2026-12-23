<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\Client;
use Chyrp\Tests\TestCase;

/** Closing the admin bar keeps it closed without JavaScript, in the cookie the script uses (#745; needs admin credentials). */
final class AdminBarTest extends TestCase {
    private function closed(Client $client): bool {
        $body = $this->page($client, '/')->body;
        $this->assertStringContainsString('<nav id="controls"', $body);
        return str_contains($body, '<nav id="controls" style="display: none">');
    }

    public function testClosingWithoutJavaScript(): void {
        $this->admin();
        $client = $this->login(getenv('CHYRP_TEST_LOGIN'), getenv('CHYRP_TEST_PASSWORD'));
        $this->assertFalse($this->closed($client));

        $this->assertSame(302, $client->get('/?action=toggle_admin')->status);
        $this->assertTrue($this->closed($client), "The bar didn't stay closed.");

        $this->assertSame(302, $client->get('/?action=toggle_admin')->status);
        $this->assertFalse($this->closed($client), "The bar didn't open again.");
    }

    public function testTheServerUsesTheCookieOfTheScript(): void {
        $this->admin();
        $client = $this->login(getenv('CHYRP_TEST_LOGIN'), getenv('CHYRP_TEST_PASSWORD'));

        $closing = $client->get('/?action=toggle_admin');
        $this->assertMatchesRegularExpression('/^hide_admin=true;.*path=\/(;|$)/im', implode("\n", $closing->headers('set-cookie')));

        $opening = $client->get('/?action=toggle_admin');
        $this->assertMatchesRegularExpression('/^hide_admin=(deleted)?;.*path=\/(;|$)/im', implode("\n", $opening->headers('set-cookie')));
    }
}
