<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/** Logging in and Lost Password with the username or the e-mail address, and addresses kept unique (needs admin credentials). */
final class EmailLoginTest extends TestCase {
    private function logsIn(string $login, string $password): bool {
        $client = $this->guest();
        $client->get('/?action=login');
        return $client->post('/?action=login', ['login' => $login, 'password' => $password, 'submit' => '1'])->status === 302;
    }

    public function testTheAddressLogsInInAnyCase(): void {
        $login = 'chyrptest'.bin2hex(random_bytes(4));
        $password = bin2hex(random_bytes(8));
        $this->createUser($login, 'Friend', true, $password);

        $this->assertTrue($this->logsIn($login, $password), "The username didn't log in.");
        $this->assertTrue($this->logsIn(strtoupper("$login@example.test"), $password), "The e-mail address didn't log in.");
        $this->assertFalse($this->logsIn("$login@example.test", 'wrong'), 'A wrong password logged in with the e-mail address.');
    }

    public function testAUsernameWithAnAtSignStillLogsIn(): void {
        $token = bin2hex(random_bytes(4));
        $owner = "chyrptest$token";
        $owner_password = bin2hex(random_bytes(8));
        $other = "chyrptest$token@example.test";
        $other_password = bin2hex(random_bytes(8));
        $this->createUser($other, 'Friend', true, $other_password, "chyrptest{$token}x@example.test");
        $this->createUser($owner, 'Friend', true, $owner_password);

        $this->assertTrue($this->logsIn($other, $other_password), "The username with an @ didn't log in.");
        $this->assertTrue($this->logsIn($other, $owner_password), "The e-mail address that is also a username didn't log in.");
    }

    public function testLostPasswordTakesTheAddress(): void {
        $login = 'chyrptest'.bin2hex(random_bytes(4));
        $this->createUser($login, 'Friend', true);

        $guest = $this->guest();
        $guest->get('/?action=lost_password');
        $body = $guest->post('/?action=lost_password', ['login' => strtoupper("$login@example.test")])->body;
        $this->assertStringNotContainsString('Invalid user specified.', $body);
        $this->assertTrue(str_contains($body, 'with a link that sends you a new password') or str_contains($body, 'E-Mail could not be sent'),
                          "The lost password page didn't say what happened.");
    }

    public function testATakenAddressIsRefused(): void {
        $login = 'chyrptest'.bin2hex(random_bytes(4));
        $other = 'chyrptest'.bin2hex(random_bytes(4));
        $password = bin2hex(random_bytes(8));
        $this->createUser($login, 'Friend', true);
        $this->createUser($other, 'Friend', true, $password);
        $taken = strtoupper("$login@example.test");
        preg_match('~<option value="(\d+)">Friend</option>~', $this->page($this->admin(), '/admin/?action=new_user')->body, $group);

        $response = $this->admin()->post('/admin/?action=add_user', [
            'hash' => $this->hash(), 'login' => 'chyrptest'.bin2hex(random_bytes(4)), 'password1' => $password, 'password2' => $password,
            'email' => $taken, 'full_name' => '', 'bio' => '', 'website' => '', 'group' => $group[1], 'approved' => 'on',
        ]);
        $this->assertStringContainsString('That e-mail address is already in use.', $response->body, 'Add User took a taken address.');

        $client = $this->login($other, $password);
        $controls = $client->post('/?action=controls', ['email' => $taken, 'full_name' => '', 'bio' => '', 'website' => '',
                                                         'new_password1' => '', 'new_password2' => '']);
        $this->assertStringContainsString('That e-mail address is already in use.', $controls->body, 'Controls took a taken address.');

        $own = $client->post('/?action=controls', ['email' => strtoupper("$other@example.test"), 'full_name' => '', 'bio' => '',
                                                    'website' => '', 'new_password1' => '', 'new_password2' => '']);
        $this->assertSame(302, $own->status, "Controls refused the user's own address.");
    }

    public function testUsersImportedWithATakenAddressAreImportedWithoutIt(): void {
        $owner = 'chyrptest'.bin2hex(random_bytes(4));
        $logins = ['chyrptest'.bin2hex(random_bytes(4)), 'chyrptest'.bin2hex(random_bytes(4))];
        $this->createUser($owner, 'Friend', true);

        $yaml = "---\n";
        foreach ($logins as $login)
            $yaml .= "$login:\n  password: ''\n  email: \"".strtoupper($owner)."@example.test\"\n  full_name: \"\"\n  bio: \"\"\n".
                     "  website: \"\"\n  avatar: \"\"\n  approved: 1\n  joined_at: 2015-03-04 05:06:07\n  group: Friend\n";
        $response = $this->admin()->post('/admin/?action=import_chyrp', [
            'hash' => $this->hash(), 'media_url' => '',
            'users_file' => new \CURLStringFile($yaml, 'users.yaml', 'text/yaml'),
        ]);
        $this->assertSame(302, $response->status, "The users couldn't be imported.");

        foreach ($logins as $login) {
            preg_match('~<tr id="user_(\d+)"[^>]*>\s*<td class="main">\s*<div>\s*'.$login.'\s*</div>\s*</td>\s*<td>(?:<a href="mailto:([^"]*)">)?~',
                       $this->page($this->admin(), '/admin/?action=manage_users&query='.$login)->body, $row);
            $this->assertNotEmpty($row, "The imported user $login isn't in Manage Users.");
            $this->deleteUser((int) $row[1]);
            $this->assertSame('', $row[2] ?? '', "The imported user $login kept the taken address.");
        }
    }

    public function testXmlRpcTakesTheAddress(): void {
        $login = 'chyrptest'.bin2hex(random_bytes(4));
        $password = bin2hex(random_bytes(8));
        $this->createUser($login, 'Admin', true, $password);
        $this->setXmlRpc(true);

        $xml = '<?xml version="1.0"?><methodCall><methodName>blogger.getUserInfo</methodName><params>'.
               '<param><value><string></string></value></param>'.
               '<param><value><string>'.strtoupper("$login@example.test").'</string></value></param>'.
               '<param><value><string>'.$password.'</string></value></param></params></methodCall>';
        $body = $this->guest()->postRaw('/includes/xmlrpc.php', $xml, 'text/xml')->body;
        $this->assertStringNotContainsString('<fault>', $body, 'XML-RPC refused the e-mail address: '.$body);
        $this->assertStringContainsString($login, $body);
    }

    public function testAUsernameThatIsAnotherUsersAddressIsRefused(): void {
        $login = 'chyrptest'.bin2hex(random_bytes(4));
        $password = bin2hex(random_bytes(8));
        $this->createUser($login, 'Friend', true);
        preg_match('~<option value="(\d+)">Friend</option>~', $this->page($this->admin(), '/admin/?action=new_user')->body, $group);

        $response = $this->admin()->post('/admin/?action=add_user', [
            'hash' => $this->hash(), 'login' => strtoupper("$login@example.test"), 'password1' => $password, 'password2' => $password,
            'email' => "other-$login@example.test", 'full_name' => '', 'bio' => '', 'website' => '', 'group' => $group[1], 'approved' => 'on',
        ]);
        $this->assertStringContainsString('That username is already in use.', $response->body, "Add User took another user's address as a username.");
    }
}
