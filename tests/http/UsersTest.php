<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/** Adding users in the admin (needs admin credentials). */
final class UsersTest extends TestCase {
    public function testNewUserGetsTheChosenGroupAndApproval(): void {
        $approved = 'chyrptest'.bin2hex(random_bytes(4));
        $pending = 'chyrptest'.bin2hex(random_bytes(4));
        $approved_id = $this->createUser($approved, 'Friend', approved: true);
        $pending_id = $this->createUser($pending, 'Friend', approved: false);

        foreach ([$approved_id => true, $pending_id => false] as $id => $is_approved) {
            $form = $this->page($this->admin(), "/admin/?action=edit_user&id=$id")->body;
            $this->assertMatchesRegularExpression('~<option value="\d+" selected="selected">Friend</option>~', $form,
                                                  "User $id isn't in the Friend group.");
            $checkbox = preg_match('~<input[^>]*name="approved"[^>]*checked="checked"~', $form);
            $this->assertSame($is_approved ? 1 : 0, $checkbox, "User $id's approved flag is wrong.");
        }

        $this->deleteUser($approved_id);
        $this->deleteUser($pending_id);
    }

    public function testRegisteringWithALongDomainEnding(): void {
        $original = $this->userSettings();
        $this->admin()->post('/admin/?action=user_settings', [
            'hash' => $this->hash(), 'can_register' => 'on',
            'default_group' => $original['default_group'], 'guest_group' => $original['guest_group'],
        ]);

        $id = null;
        try {
            $login = 'chyrptest'.bin2hex(random_bytes(4));
            $password = bin2hex(random_bytes(8));
            $guest = $this->guest();
            $guest->get('/?action=register');
            $guest->post('/?action=register', ['login' => $login, 'email' => "$login@example.photography",
                                               'password1' => $password, 'password2' => $password]);

            preg_match('~<tr id="user_(\d+)"[^>]*>\s*<td class="main">\s*<div>\s*'.preg_quote($login, '~').'\s*</div>\s*</td>~',
                       $this->page($this->admin(), '/admin/?action=manage_users')->body, $m);
            $this->assertNotEmpty($m, "Registering with a .photography address didn't create the user.");
            $id = (int) $m[1];
        } finally {
            if ($id !== null)
                $this->deleteUser($id);
            $this->admin()->post('/admin/?action=user_settings', $original);
        }
    }

    public function testNewUserIsApprovedByDefault(): void {
        $form = $this->page($this->admin(), '/admin/?action=new_user')->body;
        $this->assertMatchesRegularExpression('~<input[^>]*name="approved"[^>]*checked="checked"~', $form,
                                              "New User doesn't tick \"Approved?\" by default.");
    }

    public function testEachLabelPointsToItsOwnField(): void {
        $id = $this->createUser('chyrptest'.bin2hex(random_bytes(4)), 'Friend', approved: true);
        try {
            foreach (array('new_user', "edit_user&id=$id") as $action) {
                $form = $this->page($this->admin(), "/admin/?action=$action")->body;
                foreach (array('login', 'full_name') as $name) {
                    $this->assertSame(1, preg_match_all('~<label for="'.$name.'">~', $form), "$action: $name has no label.");
                    $this->assertSame(1, preg_match_all('~\sid="'.$name.'"~', $form), "$action: the id $name isn't used once.");
                    $this->assertMatchesRegularExpression('~<input[^>]*name="'.$name.'"[^>]*\sid="'.$name.'"~', $form, "$action: the label of $name points elsewhere.");
                }
            }
        } finally {
            $this->deleteUser($id);
        }
    }

    public function testUnapprovedUsersCantLogIn(): void {
        $login = 'chyrptest'.bin2hex(random_bytes(4));
        $password = bin2hex(random_bytes(8));
        $id = $this->createUser($login, 'Friend', false, $password);
        try {
            $client = $this->guest();
            $client->get('/?action=login');
            $response = $client->post('/?action=login', ['login' => $login, 'password' => $password, 'submit' => '1']);
            $this->assertCleanResponse($response);
            $this->assertStringContainsString('active yet', $response->body, "Logging in to an unapproved account didn't say why it failed.");
            $this->assertStringContainsString('You must be logged in', $client->get('/?action=controls')->body,
                                              'An unapproved user was logged in.');
        } finally {
            $this->deleteUser($id);
        }
    }

    public function testConfirmationLinkWorksOnAPrivateSite(): void {
        $original = $this->userSettings();
        $response = $this->admin()->post('/admin/?action=user_settings', [
            'hash' => $this->hash(), 'can_register' => 'on', 'email_activation' => 'on',
            'default_group' => $original['default_group'], 'guest_group' => $original['guest_group'],
        ]);
        $this->assertSame(302, $response->status, "Changing the user settings didn't redirect.");

        $open = $this->changeGuests([], ['view_site']);
        $id = null;
        try {
            $login = 'chyrptest'.bin2hex(random_bytes(4));
            $password = bin2hex(random_bytes(8));
            $guest = $this->guest();
            $this->assertStringContainsString('not allowed to view this site', $guest->get('/')->body, 'Guests can still view the site.');
            $guest->get('/?action=register');
            $guest->post('/?action=register', ['login' => $login, 'email' => "$login@example.test",
                                               'password1' => $password, 'password2' => $password]);

            preg_match('~<tr id="user_(\d+)"[^>]*>\s*<td class="main">\s*<div>\s*'.preg_quote($login, '~').'\s*</div>\s*</td>~',
                       $this->page($this->admin(), '/admin/?action=manage_users')->body, $m);
            $this->assertNotEmpty($m, "Registering $login on a private site didn't create the user.");
            $id = (int) $m[1];

            preg_match('~token: "?([0-9a-f]{40})~', $this->exportedUser($login), $t);
            $this->assertNotEmpty($t, "No token stored for $login.");

            $link = $guest->get("/?action=validate&login=$login&token=$t[1]");
            $this->assertStringNotContainsString('not allowed to view this site', $link->body, 'The confirmation link was refused on a private site.');
            $this->assertSame(302, $link->status);
            $this->assertStringContainsString('action=login', (string) $link->header('location'));
            $this->assertTrue($this->approved($this->exportedUser($login)), "Following the link on a private site didn't activate $login.");

            $this->login($login, $password);
        } finally {
            $open();
            if ($id !== null)
                $this->deleteUser($id);
            $this->admin()->post('/admin/?action=user_settings', $original);
        }
    }

    public function testLoggingInGetsANewSessionId(): void {
        $login = 'chyrptest'.bin2hex(random_bytes(4));
        $password = bin2hex(random_bytes(8));
        $id = $this->createUser($login, 'Friend', true, $password);
        try {
            $planted = bin2hex(random_bytes(16));
            $victim = $this->guest();
            $victim->plantCookie('ChyrpSession', $planted);
            $victim->get('/?action=login');
            $response = $victim->post('/?action=login', ['login' => $login, 'password' => $password, 'submit' => '1']);
            $this->assertSame(302, $response->status, 'Logging in failed.');
            $this->assertMatchesRegularExpression('~^ChyrpSession=([^;]+)~', (string) $response->header('set-cookie'),
                                                  "Logging in didn't give the browser a new session ID.");
            preg_match('~^ChyrpSession=([^;]+)~', $response->header('set-cookie'), $cookie);
            $this->assertNotSame($planted, $cookie[1], 'Logging in kept the planted session ID.');

            $logged_in = $this->guest();
            $logged_in->plantCookie('ChyrpSession', $cookie[1]);
            $this->assertStringNotContainsString('You must be logged in', $logged_in->get('/?action=controls')->body,
                                                 "The new session ID isn't logged in.");

            $attacker = $this->guest();
            $attacker->plantCookie('ChyrpSession', $planted);
            $this->assertStringContainsString('You must be logged in', $attacker->get('/?action=controls')->body,
                                              'The planted session ID was logged in.');
        } finally {
            $this->deleteUser($id);
        }
    }

    public function testUnapprovingAUserEndsTheirSession(): void {
        $token = bin2hex(random_bytes(4));
        $login = "chyrptest$token";
        $password = bin2hex(random_bytes(8));
        $id = $this->createUser($login, 'Friend', true, $password);
        try {
            $client = $this->login($login, $password);
            $this->assertStringNotContainsString('You must be logged in', $client->get('/?action=controls')->body);

            $response = $this->admin()->post('/admin/?action=update_user', [
                'id' => (string) $id, 'hash' => $this->hash(), 'login' => $login, 'email' => "$login@example.test",
                'full_name' => '', 'bio' => '', 'website' => '', 'group' => $this->groupId('Friend'),
            ]);
            $this->assertSame(302, $response->status);
            $this->assertFalse($this->approved($this->exportedUser($login)));

            $this->assertStringContainsString('You must be logged in', $client->get('/?action=controls')->body,
                                              'An unapproved user stayed logged in.');
        } finally {
            $this->deleteUser($id);
        }
    }

    public function testAdministratorsCantDeactivateThemselves(): void {
        $login = (string) getenv('CHYRP_TEST_LOGIN');
        $before = $this->exportedUser($login);
        preg_match('~<tr id="user_(\d+)"[^>]*>\s*<td class="main">\s*<div>\s*'.preg_quote($login, '~').'\s*</div>\s*</td>~',
                   $this->page($this->admin(), '/admin/?action=manage_users')->body, $m);
        $this->assertNotEmpty($m, "The admin isn't in Manage Users.");

        $response = $this->admin()->post('/admin/?action=update_user', [
            'id' => $m[1], 'hash' => $this->hash(), 'login' => $login, 'email' => $this->field($before, 'email'),
            'full_name' => $this->field($before, 'full_name'), 'bio' => $this->field($before, 'bio'),
            'website' => $this->field($before, 'website'), 'group' => $this->groupId($this->field($before, 'group')),
        ]);
        $this->assertSame(302, $response->status);

        $this->assertSame($before, $this->exportedUser($login), 'Unticking Approved on your own account changed it.');
    }

    public function testOnlyAdministratorsCanImportOrExport(): void {
        $token = bin2hex(random_bytes(4));
        $group = $this->createGroup("Chyrp test writers $token", ['view_site', 'add_post', 'edit_own_post']);
        $password = bin2hex(random_bytes(8));
        $user = $this->createUser("chyrp-test-$token", "Chyrp test writers $token", true, $password);
        $writer = $this->login("chyrp-test-$token", $password);

        $export = $writer->post('/admin/?action=export', ['users' => 'on', 'filter_users' => '']);
        $import = $writer->get('/admin/?action=import');

        $this->deleteUser($user);
        $this->deleteGroup($group);
        $this->assertSame(403, $export->status, 'A writer exported the users, with their emails and password hashes.');
        $this->assertSame(403, $import->status, 'A writer could open Import.');
    }

    public function testConfirmationLinkActivatesOnce(): void {
        $settings = $this->page($this->admin(), '/admin/?action=user_settings')->body;
        $original = $this->userSettings();
        $names = [];
        foreach (['default_group', 'guest_group'] as $select) {
            $this->assertMatchesRegularExpression('~<select name="'.$select.'".*?<option value="(\d+)" selected="selected">([^<]+)<~s', $settings);
            preg_match('~<select name="'.$select.'".*?<option value="(\d+)" selected="selected">([^<]+)<~s', $settings, $m);
            $names[$select] = trim($m[2]);
        }

        $response = $this->admin()->post('/admin/?action=user_settings', [
            'hash' => $this->hash(), 'can_register' => 'on', 'email_activation' => 'on',
            'default_group' => $original['default_group'], 'guest_group' => $original['guest_group'],
        ]);
        $this->assertSame(302, $response->status, "Changing the user settings didn't redirect.");

        $exported = function (string $login): string {
            $zip = tempnam(sys_get_temp_dir(), 'chyrp');
            file_put_contents($zip, $this->admin()->post('/admin/?action=export', ['users' => 'on', 'filter_users' => $login])->body);
            $archive = new \ZipArchive();
            $this->assertTrue($archive->open($zip) === true, "The export isn't a zip.");
            $yaml = (string) $archive->getFromName('users.yaml');
            $archive->close();
            unlink($zip);
            $this->assertStringContainsString("$login:", $yaml);
            return $yaml;
        };

        $register = function (string $login): int {
            $password = bin2hex(random_bytes(8));
            $guest = $this->guest();
            $guest->get('/?action=register');
            $guest->post('/?action=register', ['login' => $login, 'email' => md5($login).'@example.test',
                                               'password1' => $password, 'password2' => $password]);

            preg_match('~<tr id="user_(\d+)"[^>]*>\s*<td class="main">\s*<div>\s*'.preg_quote($login, '~').'\s*</div>\s*</td>~',
                       $this->page($this->admin(), '/admin/?action=manage_users')->body, $m);
            $this->assertNotEmpty($m, "Registering $login didn't create the user.");
            return (int) $m[1];
        };

        $ids = [];
        try {
            $login = 'chyrptest+é'.bin2hex(random_bytes(4));
            $ids[] = $id = $register($login);

            $pending = $exported($login);
            $this->assertFalse($this->approved($pending));
            $this->assertStringContainsString('group: '.$names['guest_group'], $pending);
            $this->assertMatchesRegularExpression('~token: "?([0-9a-f]{40})~', $pending, "No token stored for $login.");
            preg_match('~token: "?([0-9a-f]{40})~', $pending, $t);
            $guessable = sha1($login.md5($login).'@example.test');
            $this->assertNotSame($guessable, $t[1]);

            $wrong = $this->guest()->get('/?action=validate&login='.rawurlencode($login)."&token=$guessable");
            $this->assertStringContainsString('Invalid token.', $wrong->body);
            $this->assertSame($pending, $exported($login), "A wrong token changed $login.");

            $first = $this->guest()->get('/?action=validate&login='.rawurlencode($login).'&token='.$t[1]);
            $this->assertSame(302, $first->status);
            $this->assertStringContainsString('action=login', (string) $first->header('location'));

            $active = $exported($login);
            $this->assertTrue($this->approved($active), "Activating didn't approve $login.");
            $this->assertStringContainsString('group: '.$names['default_group'], $active, "Activating didn't move $login to the default group.");
            $this->assertDoesNotMatchRegularExpression('~token: "?[0-9a-f]{40}~', $active, 'The token can be used again.');

            $again = $this->guest();
            $second = $again->get('/?action=validate&login='.rawurlencode($login).'&token='.$t[1]);
            $this->assertSame(302, $second->status);
            $this->assertStringNotContainsString('action=login', (string) $second->header('location'));
            $this->assertStringContainsString('already been activated', $again->get('/')->body);
            $this->assertSame($active, $exported($login), "Following the link again changed $login.");

            $other = 'chyrptest'.bin2hex(random_bytes(4));
            $ids[] = $other_id = $register($other);
            preg_match('~token: "?([0-9a-f]{40})~', $exported($other), $t);
            $this->assertNotEmpty($t, "No token stored for $other.");
            $this->assertSame(302, $this->admin()->post('/admin/?action=update_user', [
                'id' => (string) $other_id, 'hash' => $this->hash(), 'login' => $other, 'email' => md5($other).'@example.test',
                'full_name' => '', 'bio' => '', 'website' => '', 'group' => $original['default_group'], 'approved' => 'on',
            ])->status);
            $this->assertDoesNotMatchRegularExpression('~token: "?[0-9a-f]{40}~', $exported($other),
                                                       "Approving $other in the admin left the confirmation token in place.");
        } finally {
            foreach ($ids as $id)
                $this->deleteUser($id);
            $this->admin()->post('/admin/?action=user_settings', $original);
        }
    }

    public function testApprovingAnUnactivatedAccountPutsItInTheDefaultGroup(): void {
        $settings = $this->userSettings();
        $body = $this->page($this->admin(), '/admin/?action=user_settings')->body;
        $names = [];
        foreach (['default_group', 'guest_group'] as $select) {
            preg_match('~<select name="'.$select.'".*?<option value="\d+" selected="selected">([^<]+)<~s', $body, $m);
            $this->assertNotEmpty($m, "User Settings shows no $select.");
            $names[$select] = trim($m[1]);
        }

        $login = 'chyrptest'.bin2hex(random_bytes(4));
        $id = $this->createUser($login, 'Friend', false);
        $fields = ['id' => (string) $id, 'login' => $login, 'email' => "$login@example.test", 'full_name' => '', 'bio' => '', 'website' => ''];
        try {
            foreach (['form', 'guest group'] as $way) {
                $this->assertSame(302, $this->admin()->post('/admin/?action=update_user',
                                                            $fields + ['hash' => $this->hash(), 'group' => $settings['guest_group']])->status);
                $this->assertSame($names['guest_group'], $this->field($this->exportedUser($login), 'group'), "$login isn't waiting for activation.");

                if ($way === 'form') {
                    preg_match('~<select name="group"[^>]*>(.*?)</select>~s', $this->page($this->admin(), "/admin/?action=edit_user&id=$id")->body, $select);
                    $this->assertNotEmpty($select, 'Edit User has no group list.');
                    preg_match_all('~<option value="(\d+)"( selected="selected")?>~', $select[1], $options, PREG_SET_ORDER);
                    $chosen = array_values(array_filter($options, fn($option) => !empty($option[2])));
                    $this->assertCount(1, $chosen, "Edit User selects no group for $login, so the browser sends the first one.");
                    $group = $chosen[0][1];
                } else {
                    $group = $settings['guest_group'];
                }

                $response = $this->admin()->post('/admin/?action=update_user', $fields + ['hash' => $this->hash(), 'group' => $group, 'approved' => 'on']);
                $this->assertSame(302, $response->status);
                $approved = $this->exportedUser($login);
                $this->assertTrue($this->approved($approved), "Approving $login through the $way didn't approve it.");
                $this->assertSame($names['default_group'], $this->field($approved, 'group'),
                                  "Approving $login through the $way didn't put it in the default group.");
            }
        } finally {
            $this->deleteUser($id);
        }
    }

    public function testUserSettingsSaveTheGravatarSettings(): void {
        $original = $this->userSettings();
        $others = array_diff_key($original, ['enable_gravatar' => true, 'gravatar_default' => true]);
        try {
            $response = $this->admin()->post('/admin/?action=user_settings', $others + ['enable_gravatar' => 'on', 'gravatar_default' => 'identicon']);
            $this->assertSame(302, $response->status, "Changing the user settings didn't redirect.");
            $saved = $this->userSettings();
            $this->assertSame('on', $saved['enable_gravatar'] ?? null, "Turning Gravatar on didn't save.");
            $this->assertSame('identicon', $saved['gravatar_default'] ?? null, "The default Gravatar image didn't save.");

            $this->admin()->post('/admin/?action=user_settings', $others + ['gravatar_default' => 'javascript:alert(1)']);
            $saved = $this->userSettings();
            $this->assertArrayNotHasKey('enable_gravatar', $saved, "Turning Gravatar off didn't save.");
            $this->assertSame('', $saved['gravatar_default'] ?? null, 'An unknown default Gravatar image was saved.');
        } finally {
            $this->admin()->post('/admin/?action=user_settings', $original);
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

    private function exportedUser(string $login): string {
        $zip = tempnam(sys_get_temp_dir(), 'chyrp');
        file_put_contents($zip, $this->admin()->post('/admin/?action=export', ['users' => 'on', 'filter_users' => $login])->body);
        $archive = new \ZipArchive();
        $this->assertTrue($archive->open($zip) === true, "The export isn't a zip.");
        $yaml = (string) $archive->getFromName('users.yaml');
        $archive->close();
        unlink($zip);
        $this->assertStringContainsString("$login:", $yaml);
        return $yaml;
    }

    private function groupId(string $name): string {
        preg_match('~<option value="(\d+)">'.preg_quote($name, '~').'</option>~',
                   $this->page($this->admin(), '/admin/?action=new_user')->body, $m);
        $this->assertNotEmpty($m, "There's no group \"$name\".");
        return $m[1];
    }

    private function field(string $yaml, string $name): string {
        preg_match('~^  '.$name.':[ ]?(.*)$~m', $yaml, $m);
        return trim($m[1] ?? '');
    }

    private function approved(string $yaml): bool {
        $value = $this->field($yaml, 'approved');
        $this->assertContains($value, ['0', '1', 'false', 'true'], "The exported approval isn't a boolean.");
        return in_array($value, ['1', 'true'], true);
    }

    private function fillProfile(string $login, string $password, string $token): void {
        $png = tempnam(sys_get_temp_dir(), 'chyrp');
        file_put_contents($png, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));
        $this->login($login, $password)->post('/?action=controls', [
            'email' => "$login@example.test", 'full_name' => "Test $token", 'bio' => "Bio $token",
            'website' => "https://$token.example.test", 'new_password1' => '', 'new_password2' => '',
            'avatar' => new \CURLFile($png, 'image/png', "chyrp-test-$token.png"),
        ]);
        unlink($png);
        $yaml = $this->exportedUser($login);
        $this->assertSame("Bio $token", $this->field($yaml, 'bio'));
        $this->assertStringStartsWith("chyrp-test-$token", $this->field($yaml, 'avatar'), "Uploading an avatar on the profile page didn't store it.");
    }

    public function testEditUserSavesGroupAndApprovalAndKeepsTheAvatar(): void {
        $token = bin2hex(random_bytes(4));
        $login = "chyrptest$token";
        $password = bin2hex(random_bytes(8));
        $id = $this->createUser($login, 'Friend', true, $password);
        try {
            $this->fillProfile($login, $password, $token);
            $before = $this->exportedUser($login);

            $response = $this->admin()->post('/admin/?action=update_user', [
                'id' => (string) $id, 'hash' => $this->hash(), 'login' => $login, 'email' => "$login@example.test",
                'full_name' => "Test $token", 'bio' => "Bio $token", 'website' => "https://$token.example.test",
                'group' => $this->groupId('Member'),
            ]);
            $this->assertSame(302, $response->status);

            $after = $this->exportedUser($login);
            $this->assertSame('Member', $this->field($after, 'group'), "Edit User didn't change the group.");
            $this->assertFalse($this->approved($after), "Edit User didn't take the approval away.");
            $this->assertSame($this->field($before, 'avatar'), $this->field($after, 'avatar'), 'Edit User changed the avatar.');
        } finally {
            $this->deleteUser($id);
        }
    }

    public function testDeletingAGroupMovesItsUsersAndKeepsTheirProfile(): void {
        $token = bin2hex(random_bytes(4));
        $login = "chyrptest$token";
        $password = bin2hex(random_bytes(8));
        $group = $this->createGroup("Chyrp test move $token", ['view_site']);
        $id = $this->createUser($login, "Chyrp test move $token", true, $password);
        $deleted = false;
        try {
            $this->fillProfile($login, $password, $token);
            $before = $this->exportedUser($login);

            $response = $this->admin()->post('/admin/?action=destroy_group', [
                'id' => (string) $group, 'hash' => $this->hash(), 'destroy' => 'indubitably', 'move_group' => $this->groupId('Member'),
            ]);
            $this->assertSame(302, $response->status);
            $deleted = true;

            $after = $this->exportedUser($login);
            $this->assertSame('Member', $this->field($after, 'group'), "Deleting the group didn't move its user.");
            foreach (['bio', 'website', 'avatar', 'email', 'full_name'] as $name)
                $this->assertSame($this->field($before, $name), $this->field($after, $name), "Deleting the group changed the user's $name.");
        } finally {
            $this->deleteUser($id);
            if (!$deleted)
                $this->deleteGroup($group);
        }
    }

    public function testDeletingAGroupDoesntChangeTheDefaultOrGuestGroup(): void {
        $token = bin2hex(random_bytes(4));
        $login = "chyrptest$token";
        $password = bin2hex(random_bytes(8));
        $deleters = $this->createGroup("Chyrp test deleters $token", ['view_site', 'delete_group']);
        $throwaway = $this->createGroup("Chyrp test throwaway $token", ['view_site']);
        $id = $this->createUser($login, "Chyrp test deleters $token", true, $password);
        $admin = $this->groupId('Admin');
        $before = [$this->setting('default_group'), $this->setting('guest_group')];
        try {
            $deleter = $this->login($login, $password);
            $hash = $this->hash($deleter, "/admin/?action=delete_group&id=$throwaway");
            $this->assertNotSame($this->hash(), $hash, "Another user's session has the admin's security key.");
            $response = $deleter->post('/admin/?action=destroy_group', [
                'id' => (string) $throwaway, 'hash' => $hash, 'destroy' => 'indubitably',
                'move_group' => $admin, 'default_group' => $admin, 'guest_group' => $admin,
            ]);
            $this->assertSame(302, $response->status, 'Deleting an empty group failed.');
            $this->assertSame($before, [$this->setting('default_group'), $this->setting('guest_group')],
                              'Deleting a group changed the default or guest group.');

            $response = $deleter->post('/admin/?action=destroy_group', [
                'id' => (string) $deleters, 'hash' => $hash, 'destroy' => 'indubitably', 'move_group' => $admin,
            ]);
            $this->assertSame(403, $response->status, "Someone without Edit Users moved a group's members.");
            $this->assertSame("Chyrp test deleters $token", $this->field($this->exportedUser($login), 'group'),
                              'Deleting their own group moved the user into another group.');
        } finally {
            $this->deleteUser($id);
            $this->deleteGroup($deleters);
            if ($this->setting('default_group') !== $before[0] or $this->setting('guest_group') !== $before[1])
                $this->fail('The default or guest group changed; reset them under Settings → Users.');
        }
    }

    private function setting(string $name): string {
        $body = $this->page($this->admin(), '/admin/?action=user_settings')->body;
        preg_match('~<select name="'.$name.'"[^>]*>(.*?)</select>~s', $body, $select);
        $this->assertNotEmpty($select, "There's no $name setting.");
        preg_match('~<option value="(\d+)" selected="selected">~', $select[1], $m);
        return $m[1] ?? '';
    }

    public function testSavingTheProfileWithoutANewAvatarKeepsIt(): void {
        $token = bin2hex(random_bytes(4));
        $login = "chyrptest$token";
        $password = bin2hex(random_bytes(8));
        $id = $this->createUser($login, 'Friend', true, $password);
        try {
            $this->fillProfile($login, $password, $token);
            $before = $this->exportedUser($login);

            $response = $this->login($login, $password)->post('/?action=controls', [
                'email' => "$login@example.test", 'full_name' => "Test $token", 'bio' => "New bio $token",
                'website' => "https://$token.example.test", 'new_password1' => '', 'new_password2' => '',
            ]);
            $this->assertSame([], $response->phpErrors(), 'Saving the profile without a new avatar raised PHP errors.');
            $this->assertSame(302, $response->status);

            $after = $this->exportedUser($login);
            $this->assertSame("New bio $token", $this->field($after, 'bio'), "The profile wasn't saved.");
            $this->assertSame($this->field($before, 'avatar'), $this->field($after, 'avatar'), 'Saving the profile without a new avatar changed the avatar.');
        } finally {
            $this->deleteUser($id);
        }
    }

    public function testLostPasswordKeepsThePasswordUntilTheLinkIsFollowed(): void {
        $token = bin2hex(random_bytes(4));
        $login = "chyrptest$token";
        $password = bin2hex(random_bytes(8));
        $id = $this->createUser($login, 'Friend', true, $password);
        try {
            $this->fillProfile($login, $password, $token);
            $before = $this->exportedUser($login);

            $guest = $this->guest();
            $guest->get('/?action=lost_password');
            $response = $guest->post('/?action=lost_password', ['login' => $login]);
            $this->assertSame(200, $response->status);
            $this->assertTrue(str_contains($response->body, 'with a link that sends you a new password') or
                              str_contains($response->body, 'E-Mail could not be sent'),
                              "The lost password page didn't say what happened.");

            $forged = time().'-'.bin2hex(random_bytes(16));
            $response = $this->guest()->get('/?action=reset_password&login='.urlencode($login)."&token=$forged");
            $this->assertStringContainsString('invalid or has expired', $response->body, 'A made-up reset link was accepted.');
            $this->assertSame([], $response->phpErrors());

            $after = $this->exportedUser($login);
            foreach (['bio', 'website', 'avatar', 'email', 'full_name', 'group', 'approved'] as $name)
                $this->assertSame($this->field($before, $name), $this->field($after, $name), "Asking for a new password changed the user's $name.");

            $client = $this->guest();
            $client->get('/?action=login');
            $status = $client->post('/?action=login', ['login' => $login, 'password' => $password, 'submit' => '1'])->status;
            $this->assertSame(302, $status, 'Asking for a new password changed the password before the emailed link was followed.');
        } finally {
            $this->deleteUser($id);
        }
    }

    /** @return string[] The logins of the accounts whose group can edit users, from the groups and users export. */
    private function userManagers(): array {
        $zip = tempnam(sys_get_temp_dir(), 'chyrp');
        file_put_contents($zip, $this->admin()->post('/admin/?action=export', [
            'groups' => 'on', 'filter_groups' => '', 'users' => 'on', 'filter_users' => '',
        ])->body);
        $archive = new \ZipArchive();
        $this->assertTrue($archive->open($zip) === true, "The export isn't a zip.");
        $groups = (string) $archive->getFromName('groups.yaml');
        $users = (string) $archive->getFromName('users.yaml');
        $archive->close();
        unlink($zip);

        $managing = [];
        $group = null;
        foreach (explode("\n", $groups) as $line)
            if (preg_match('~^  ("?)([^\s"-].*?)\1:\s*$~', $line, $m))
                $group = $m[2];
            elseif ($group !== null and preg_match('~^    - "?edit_user"?\s*$~', $line))
                $managing[$group] = true;

        $managers = [];
        $login = null;
        foreach (explode("\n", $users) as $line)
            if (preg_match('~^("?)([^\s"-].*?)\1:\s*$~', $line, $m))
                $login = $m[2];
            elseif ($login !== null and preg_match('~^  group: "?(.+?)"?\s*$~', $line, $m) and isset($managing[$m[1]]))
                $managers[] = $login;

        sort($managers);
        return $managers;
    }

    private function userId(string $login): int {
        preg_match('~<tr id="user_(\d+)"[^>]*>\s*<td class="main">\s*<div>\s*'.preg_quote($login, '~').'\s*</div>\s*</td>~',
                   $this->page($this->admin(), '/admin/?action=manage_users')->body, $m);
        $this->assertNotEmpty($m, "User \"$login\" isn't in Manage Users.");
        return (int) $m[1];
    }

    public function testTheLastAccountThatCanManageUsersCantBeDeleted(): void {
        $login = (string) getenv('CHYRP_TEST_LOGIN');
        $admin = $this->admin();
        if ($this->userManagers() !== [$login])
            $this->markTestSkipped("Needs $login to be the only account that can manage users.");

        $id = $this->userId($login);
        $post = $this->createPost(self::marker('kept post'), 'Kept.');
        $page = $this->createPage(self::marker('kept page'), 'Kept.');
        try {
            $response = $admin->post('/admin/?action=destroy_user', [
                'id' => (string) $id, 'hash' => $this->hash(), 'destroy' => 'indubitably', 'posts' => 'delete', 'pages' => 'delete',
            ]);
            $this->assertSame(302, $response->status);
            $this->assertStringContainsString("You can't delete the last account that can manage users.",
                                              $admin->follow($response)->body);

            $this->assertSame([$login], $this->userManagers(), "$login was deleted.");
            $this->assertSame(302, $this->guest()->get("/?action=id&id=$post")->status, "$login's post was deleted.");
            $this->assertStringContainsString("id=\"page_$page\"", $this->page($admin, '/admin/?action=manage_pages')->body,
                                              "$login's page was deleted.");
        } finally {
            $this->deletePost($post);
            $this->deletePage($page);
        }
    }

    public function testAnAccountCanDeleteItselfWhileAnotherCanManageUsers(): void {
        $group_name = self::marker('user managers');
        $group = $this->createGroup($group_name, ['view_site', 'edit_user', 'delete_user']);
        $login = 'chyrptest'.bin2hex(random_bytes(4));
        $password = bin2hex(random_bytes(8));
        try {
            $id = $this->createUser($login, $group_name, true, $password);

            $client = $this->login($login, $password);
            $response = $client->post('/admin/?action=destroy_user', [
                'id' => (string) $id, 'hash' => $this->hash($client, "/admin/?action=delete_user&id=$id"),
                'destroy' => 'indubitably', 'posts' => 'delete', 'pages' => 'delete',
            ]);
            $this->assertSame(302, $response->status);
            $this->assertStringNotContainsString(">$login</a>", $this->page($this->admin(), '/admin/?action=manage_users')->body,
                                                 "$login couldn't delete their own account.");
        } finally {
            $this->deleteGroup($group);
        }
    }

    private function onlyManager(): string {
        $login = (string) getenv('CHYRP_TEST_LOGIN');
        $this->admin();
        if ($this->userManagers() !== [$login])
            $this->markTestSkipped("Needs $login to be the only account that can manage users.");
        return $login;
    }

    public function testTheLastUserManagerCantLeaveTheManagingGroup(): void {
        $login = $this->onlyManager();
        $before = $this->exportedUser($login);
        $response = $this->admin()->post('/admin/?action=update_user', [
            'id' => (string) $this->userId($login), 'hash' => $this->hash(), 'login' => $login,
            'email' => $this->field($before, 'email'), 'full_name' => $this->field($before, 'full_name'),
            'bio' => $this->field($before, 'bio'), 'website' => $this->field($before, 'website'),
            'group' => $this->groupId('Friend'), 'approved' => 'on',
        ]);
        $this->assertSame(302, $response->status);
        $this->assertStringContainsString("You can't take the last account that can manage users out of a group that can.",
                                          $this->admin()->follow($response)->body);
        $this->assertSame([$login], $this->userManagers(), "$login was moved out of the managing group.");
    }

    public function testTheOnlyManagingGroupKeepsEditUsers(): void {
        $login = $this->onlyManager();
        $group = $this->field($this->exportedUser($login), 'group');
        $response = $this->admin()->post('/admin/?action=update_group', [
            'id' => $this->groupId($group), 'hash' => $this->hash(), 'name' => $group, 'permissions[view_site]' => 'on',
        ]);
        $this->assertSame(302, $response->status);
        $this->assertStringContainsString("You can't take Edit Users away from the only group whose members can manage users.",
                                          $this->admin()->follow($response)->body);
        $this->assertSame([$login], $this->userManagers(), "$group lost Edit Users.");
    }

    public function testTheOnlyManagingGroupCantBeDeleted(): void {
        $login = $this->onlyManager();
        $group = $this->field($this->exportedUser($login), 'group');
        $response = $this->admin()->post('/admin/?action=destroy_group', [
            'id' => $this->groupId($group), 'hash' => $this->hash(), 'destroy' => 'indubitably',
            'move_group' => $this->groupId('Friend'), 'default_group' => $this->groupId('Friend'),
            'guest_group' => $this->groupId('Friend'),
        ]);
        $this->assertSame(302, $response->status);
        $this->assertStringContainsString("You can't delete the only group whose members can manage users.",
                                          $this->admin()->follow($response)->body);
        $this->assertSame([$login], $this->userManagers(), "$group was deleted.");
    }

    public function testOtherManagersCanLoseTheirRights(): void {
        $group_name = self::marker('extra managers');
        $group = $this->createGroup($group_name, ['view_site', 'edit_user']);
        $login = 'chyrptest'.bin2hex(random_bytes(4));
        $id = $this->createUser($login, $group_name, true);
        $moved = 'chyrptest'.bin2hex(random_bytes(4));
        $moved_id = $this->createUser($moved, $group_name, true);
        try {
            $this->assertContains($login, $this->userManagers());

            $response = $this->admin()->post('/admin/?action=update_user', [
                'id' => (string) $moved_id, 'hash' => $this->hash(), 'login' => $moved, 'email' => "$moved@example.test",
                'full_name' => '', 'bio' => '', 'website' => '', 'group' => $this->groupId('Friend'), 'approved' => 'on',
            ]);
            $this->assertSame(302, $response->status);
            $this->assertNotContains($moved, $this->userManagers(), "$moved couldn't be moved out of $group_name.");

            $response = $this->admin()->post('/admin/?action=update_group', [
                'id' => (string) $group, 'hash' => $this->hash(), 'name' => $group_name, 'permissions[view_site]' => 'on',
            ]);
            $this->assertSame(302, $response->status);
            $this->assertNotContains($login, $this->userManagers(), "Edit Users couldn't be taken from $group_name.");

            $response = $this->admin()->post('/admin/?action=destroy_group', [
                'id' => (string) $group, 'hash' => $this->hash(), 'destroy' => 'indubitably',
                'move_group' => $this->groupId('Friend'),
            ]);
            $this->assertSame(302, $response->status);
            $this->assertSame('Friend', $this->field($this->exportedUser($login), 'group'), "$group_name couldn't be deleted.");
        } finally {
            $this->deleteUser($id);
            $this->deleteUser($moved_id);
        }
    }

    public function testGroupsCanHaveNoPermissions(): void {
        $name = self::marker('no permissions');
        $group = $this->createGroup($name, []);
        $response = $this->admin()->post('/admin/?action=update_group', [
            'id' => (string) $group, 'hash' => $this->hash(), 'name' => $name,
        ]);
        $this->assertSame(302, $response->status, "Saving \"$name\" with no permissions didn't redirect.");
        $this->assertDoesNotMatchRegularExpression('~<input[^>]*name="permissions\[[a-z_]+\]"[^>]*checked~',
                                                   $this->page($this->admin(), "/admin/?action=edit_group&id=$group")->body);
        $this->deleteGroup($group);
    }
}
