<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/** The Lost Password e-mails come from the site's address. Reads them from the Test Mail module (tests/modules/test_mail). */
final class LostPasswordEmailTest extends TestCase {
    /** @return array<int, array{to: string, subject: string, message: string, headers: string}> */
    private function sentTo(string $address): array {
        $response = $this->admin()->get('/?action=test_mail');
        $this->assertSame(200, $response->status, "Test Mail doesn't show the e-mails.");
        $sent = json_decode($response->body, true);
        $this->assertIsArray($sent, "Test Mail's list isn't JSON.");
        return array_values(array_filter($sent, fn($mail) => $mail['to'] === $address));
    }

    private function assertFromTheSite(array $mail, string $site): void {
        $headers = preg_split('~\r\n~', $mail['headers']);
        $this->assertContains("From:$site", $headers, "\"{$mail['subject']}\" has no From header with the site's address.");
        $this->assertContains("Reply-To:$site", $headers, "\"{$mail['subject']}\" has no Reply-To header with the site's address.");
    }

    public function testBothEmailsComeFromTheSitesAddress(): void {
        preg_match('~<input[^>]*name="email" value="([^"]+)"~', $this->page($this->admin(), '/admin/?action=general_settings')->body, $m);
        $this->assertNotEmpty($m, 'General Settings shows no e-mail address.');
        $site = html_entity_decode($m[1], ENT_QUOTES);

        $restore = $this->setModule('test_mail', true);
        $login = 'chyrptest'.bin2hex(random_bytes(4));
        $address = "$login@example.test";
        $id = $this->createUser($login, 'Friend', true);
        try {
            $guest = $this->guest();
            $guest->get('/?action=lost_password');
            $response = $guest->post('/?action=lost_password', ['login' => $login]);
            $this->assertStringContainsString('with a link that sends you a new password', $response->body);

            $sent = $this->sentTo($address);
            $this->assertCount(1, $sent, "No e-mail with the link went to $address.");
            $this->assertFromTheSite($sent[0], $site);

            $this->assertSame(1, preg_match('~\?action=reset_password\S+~', $sent[0]['message'], $link), 'The e-mail has no link.');
            $response = $this->guest()->get('/'.$link[0]);
            $this->assertSame(302, $response->status, "The link in the e-mail didn't work.");

            $sent = $this->sentTo($address);
            $this->assertCount(2, $sent, "No e-mail with the new password went to $address.");
            $this->assertFromTheSite($sent[1], $site);

            $this->assertSame(1, preg_match('~:\n\t(\S+)~', $sent[1]['message'], $password), 'The e-mail has no password.');
            $this->login($login, $password[1]);
        } finally {
            $this->deleteUser($id);
            $restore();
        }
    }
}
