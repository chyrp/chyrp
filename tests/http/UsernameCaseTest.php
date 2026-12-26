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

    private static function otherCase(string $login): string {
        return strtoupper($login) === $login ? strtolower($login) : strtoupper($login);
    }

    public function testTheAuthorPageFindsAUsernameInAnotherCase(): void {
        $login = 'chyrptest'.bin2hex(random_bytes(4));
        $this->createUser($login, 'Friend', true);

        $this->assertNotSame(302, $this->guest()->get('/?action=author&login='.strtoupper($login))->status,
                             "The author page didn't find a username in another letter case.");
        $this->assertSame(302, $this->guest()->get('/?action=author&login=nobody'.$login)->status,
                          'The author page found an author that does not exist.');
    }

    public function testTheGroupSearchFindsAUsernameInAnotherCase(): void {
        $login = 'chyrptest'.bin2hex(random_bytes(4));
        $this->createUser($login, 'Friend', true);

        $body = $this->page($this->admin(), '/admin/?action=manage_groups&search='.strtoupper($login))->body;
        $this->assertMatchesRegularExpression('~<tr id="group_\d+" class="group[^"]*">\s*<td class="main">Friend</td>~', $body,
                                              "The group search didn't find a username in another letter case.");
    }

    public function testTheAuthorKeywordFindsAUsernameInAnotherCase(): void {
        $title = self::marker('author');
        $token = bin2hex(random_bytes(6));
        $id = $this->createPost($title, "A post to find by its author, $token.");
        try {
            foreach ([self::otherCase((string) getenv('CHYRP_TEST_LOGIN')), 'me'] as $author) {
                $response = $this->searchPage($this->admin(), "$title author:$author");
                $this->assertStringContainsString($token, $response->body, "The search \"author:$author\" missed the post.");
            }
        } finally {
            $this->deletePost($id);
        }
    }

    private function userSettings(): array {
        $body = $this->page($this->admin(), '/admin/?action=user_settings')->body;
        $form = ['hash' => $this->hash()];
        foreach (['can_register', 'email_activation', 'enable_recaptcha', 'enable_gravatar'] as $box)
            if (preg_match('~name="'.$box.'"[^>]*checked~', $body))
                $form[$box] = 'on';
        foreach (['default_group', 'guest_group', 'gravatar_default'] as $name) {
            preg_match('~<select name="'.$name.'"[^>]*>(.*?)</select>~s', $body, $select);
            if (preg_match('~<option value="(\w*)" selected="selected">~', $select[1] ?? '', $m))
                $form[$name] = $m[1];
        }
        return $form;
    }

    public function testRegisteringAUsernameInAnotherCaseIsRefused(): void {
        $login = 'chyrptest'.bin2hex(random_bytes(4));
        $this->createUser($login, 'Friend', true);
        $original = $this->userSettings();
        try {
            $settings = $original;
            unset($settings['email_activation'], $settings['enable_recaptcha']);
            $this->admin()->post('/admin/?action=user_settings', ['can_register' => 'on'] + $settings);

            $guest = $this->guest();
            $guest->get('/?action=register');
            $password = bin2hex(random_bytes(8));
            $body = $guest->post('/?action=register', ['login' => strtoupper($login), 'email' => "other-$login@example.test",
                                                       'password1' => $password, 'password2' => $password])->body;
            $this->assertStringContainsString('That username is already in use.', $body,
                                              'Registration took a username that differs from another only in letter case.');
        } finally {
            $this->admin()->post('/admin/?action=user_settings', $original);
        }
    }

    public function testImportingAUsernameInAnotherCaseKeepsTheExistingUser(): void {
        $login = 'chyrptest'.bin2hex(random_bytes(4));
        $this->createUser($login, 'Friend', true);
        $imported = strtoupper($login);

        $yaml = "---\n$imported:\n  password: ''\n  email: \"other-$login@example.test\"\n  full_name: \"\"\n  bio: \"\"\n".
                "  website: \"\"\n  avatar: \"\"\n  approved: 1\n  joined_at: 2015-03-04 05:06:07\n  group: Friend\n";
        $response = $this->admin()->post('/admin/?action=import_chyrp', [
            'hash' => $this->hash(), 'media_url' => '',
            'users_file' => new \CURLStringFile($yaml, 'users.yaml', 'text/yaml'),
        ]);
        $this->assertSame(302, $response->status, "Importing a username in another letter case didn't finish.");

        preg_match_all('~<tr id="user_(\d+)"~', $this->page($this->admin(), '/admin/?action=manage_users&query='.$login)->body, $rows);
        $this->assertCount(1, $rows[1], 'A username in another letter case was imported next to the existing one.');
    }
}
