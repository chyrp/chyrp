<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/** Changing a password ends the account's other sessions (#327). */
final class PasswordChangeTest extends TestCase {
    private function loggedIn(\Chyrp\Tests\Client $client): bool {
        return strpos($client->get('/?action=controls')->body, 'name="new_password1"') !== false;
    }

    public function testNewPasswordEndsOtherSessionsOnly(): void {
        $token = bin2hex(random_bytes(4));
        $login = "chyrptest$token";
        $password = bin2hex(random_bytes(8));
        $id = $this->createUser($login, 'Friend', true, $password);
        try {
            $here = $this->login($login, $password);
            $elsewhere = $this->login($login, $password);
            $fields = ['email' => "$login@example.test", 'full_name' => '', 'bio' => '', 'website' => '',
                       'new_password1' => '', 'new_password2' => ''];

            $this->assertSame(302, $here->post('/?action=controls', $fields)->status);
            $this->assertTrue($this->loggedIn($elsewhere), 'Saving without a new password ended another session.');

            $spare = $this->login($login, $password);
            $changed = bin2hex(random_bytes(8));
            $fields['new_password1'] = $fields['new_password2'] = $changed;
            $this->assertSame(302, $here->post('/?action=controls', $fields)->status);

            $this->assertTrue($this->loggedIn($here), 'Changing the password ended the session that changed it.');
            $this->assertFalse($this->loggedIn($elsewhere), 'Another session stayed logged in after the password changed.');
            $this->assertFalse($this->loggedIn($spare), 'A session not used since it logged in stayed logged in.');
        } finally {
            $this->deleteUser($id);
        }
    }
}
