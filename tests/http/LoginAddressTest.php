<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/** Logging in uses an address that works on a server without URL rewriting, with clean URLs on and off (#728). */
final class LoginAddressTest extends TestCase {
    private const ROUTES = '/admin/?action=route_settings';

    public static function urlModes(): array {
        return ['query URLs' => [false], 'clean URLs' => [true]];
    }

    #[DataProvider('urlModes')]
    public function testLoggingInNeedsNoRewriting(bool $clean): void {
        $form = $this->page($this->admin(), self::ROUTES);
        $before = (bool) preg_match('~<input[^>]* name="clean_urls"[^>]* checked~', $form->body);
        $fields = ['post_url' => $form->inputValue('post_url'), 'hash' => $this->hash()];
        $set = fn(bool $on) => $this->assertSame(302, $this->admin()->post(self::ROUTES, $fields + ($on ? ['clean_urls' => 'on'] : []))->status);
        $set($clean);

        try {
            $restore = $this->changeGuests([], ['view_site']);
            try {
                $guest = $this->guest();
                $refused = $guest->get('/admin/');
            } finally {
                $restore();
            }
            $login = self::baseUrl().'/?action=login';
            $this->assertStringContainsString('<a href="'.$login.'" class="big login">', $refused->body);

            $archive = self::baseUrl().($clean ? '/archive/' : '/?action=archive');
            foreach ([[self::baseUrl().'/admin/?action=manage_posts', true], [$archive, true], [$login, false], [self::baseUrl().'/login/', false],
                      ['https://other.example.test/', false]] as [$referer, $returns]) {
                $guest = $this->guest();
                $guest->sendHeader("Referer: $referer");
                $this->assertStringContainsString('<form action="'.$login.'" method="post">', $this->page($guest, $login)->body);

                $guest->sendHeader("Referer: $login");
                $wrong = $guest->post($login, ['login' => getenv('CHYRP_TEST_LOGIN'), 'password' => 'wrong']);
                $this->assertCleanResponse($wrong);
                $this->assertStringContainsString('<form action="'.$login.'" method="post">', $wrong->body);

                $response = $guest->post($login, ['login' => getenv('CHYRP_TEST_LOGIN'), 'password' => getenv('CHYRP_TEST_PASSWORD')]);
                $this->assertSame(302, $response->status);
                $this->assertSame($returns ? $referer : self::baseUrl().'/', $response->header('location'), "After coming from $referer.");
            }

            $this->assertStringContainsString('<form action="'.$login.'" method="post">', $this->page($this->guest(), '/login/')->body);
        } finally {
            $set($before);
        }
    }
}
