<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/** Usernames in any letter case, on every database (needs admin credentials). */
final class UsernameCaseTest extends TestCase {
    public function testAUsernameInAnotherCaseIsRefusedAndLogsIn(): void {
        $login = 'chyrptest'.bin2hex(random_bytes(4));
        $password = bin2hex(random_bytes(8));
        $id = $this->createUser($login, 'Friend', true, $password);
        preg_match('~<option value="(\d+)">Friend</option>~', $this->page($this->admin(), '/admin/?action=new_user')->body, $group);

        $response = $this->admin()->post('/admin/?action=add_user', [
            'hash' => $this->hash(), 'login' => strtoupper($login), 'password1' => $password, 'password2' => $password,
            'email' => "other-$login@example.test", 'full_name' => '', 'bio' => '', 'website' => '', 'group' => $group[1],
            'approved' => 'on',
        ]);
        $this->assertStringContainsString('That username is already in use.', $response->body,
                                          'Add User took a username that differs from another only in letter case.');

        $client = $this->guest();
        $client->get('/?action=login');
        $status = $client->post('/?action=login', ['login' => strtoupper($login), 'password' => $password, 'submit' => '1'])->status;
        $this->assertSame(302, $status, "The username in another letter case didn't log in.");

        $edit = $this->admin()->post('/admin/?action=update_user', [
            'hash' => $this->hash(), 'id' => (string) $id, 'login' => ucfirst($login), 'email' => "$login@example.test",
            'full_name' => '', 'bio' => '', 'website' => '', 'group' => $group[1], 'approved' => 'on',
            'new_password1' => '', 'new_password2' => '',
        ]);
        $this->assertSame(302, $edit->status);
        $this->assertStringNotContainsString('already in use', (string) $edit->header('location'));
        $this->assertSame(ucfirst($login), $this->page($this->admin(), "/admin/?action=edit_user&id=$id")->inputValue('login'),
                          "A user couldn't save their own username in another letter case.");
    }
}
