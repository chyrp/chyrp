<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\Client;
use Chyrp\Tests\TestCase;

/** User Controls keeps a profile field the theme's form doesn't send (#480). */
final class UserControlsTest extends TestCase {
    public function testFieldsTheFormLeavesOutAreKept(): void {
        $token = bin2hex(random_bytes(4));
        $login = "chyrptest$token";
        $password = bin2hex(random_bytes(8));
        $id = $this->createUser($login, 'Friend', true, $password);
        try {
            $user = $this->login($login, $password);
            $fields = ['email' => "$login@example.test", 'new_password1' => '', 'new_password2' => ''];
            $profile = ['full_name' => "Name $token", 'bio' => "Bio $token", 'website' => "https://$token.example.test"];
            $this->assertSame(302, $user->post('/?action=controls', $fields + $profile)->status);

            $response = $user->post('/?action=controls', $fields);
            $this->assertSame(302, $response->status);
            $this->assertStringNotContainsString('Undefined array key', $response->body);

            $edit = $this->page($this->admin(), "/admin/?action=edit_user&id=$id")->body;
            foreach ($profile as $name => $value)
                $this->assertStringContainsString($value, $edit, "Saving without $name lost the stored $name.");

            $this->assertSame(302, $user->post('/?action=controls', $fields + ['full_name' => '', 'bio' => '', 'website' => ''])->status);
            $edit = $this->page($this->admin(), "/admin/?action=edit_user&id=$id")->body;
            foreach ($profile as $name => $value)
                $this->assertStringNotContainsString($value, $edit, "Saving an empty $name didn't clear it.");
        } finally {
            $this->deleteUser($id);
        }
    }

    /** An uploaded avatar stays until it's replaced or removed (#481). */
    public function testAvatarCanBeRemoved(): void {
        $token = bin2hex(random_bytes(4));
        $login = "chyrptest$token";
        $password = bin2hex(random_bytes(8));
        $id = $this->createUser($login, 'Friend', true, $password);
        $image = tempnam(sys_get_temp_dir(), 'avatar');
        file_put_contents($image, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8DwHwAFBQIAX8jx0gAAAABJRU5ErkJggg=='));
        try {
            $user = $this->login($login, $password);
            $fields = ['email' => "$login@example.test", 'new_password1' => '', 'new_password2' => ''];
            $avatar = fn () => new \CURLFile($image, 'image/png', "avatar-$token.png");
            $uploaded = fn () => strpos($this->page($user, '/?action=controls')->body, "avatar-$token") !== false;

            $this->assertSame(302, $user->post('/?action=controls', $fields + ['avatar' => $avatar()])->status);
            $this->assertTrue($uploaded(), "The uploaded avatar isn't shown.");

            $this->assertSame(302, $user->post('/?action=controls', $fields)->status);
            $this->assertTrue($uploaded(), 'Saving without a file removed the avatar.');

            $this->assertSame(302, $user->post('/?action=controls', $fields + ['remove_avatar' => 'on'])->status);
            $this->assertFalse($uploaded(), 'Remove this avatar kept the avatar.');

            $this->assertSame(302, $user->post('/?action=controls', $fields + ['remove_avatar' => 'on', 'avatar' => $avatar()])->status);
            $this->assertTrue($uploaded(), 'A new avatar sent with Remove this avatar was dropped.');
        } finally {
            unlink($image);
            $this->deleteUser($id);
        }
    }

    private function image(): string {
        return base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8DwHwAFBQIAX8jx0gAAAABJRU5ErkJggg==');
    }

    private function saveProfile(Client $user, string $login, array $fields = []): void {
        $this->assertSame(302, $user->post('/?action=controls', $fields + [
            'email' => "$login@example.test", 'new_password1' => '', 'new_password2' => '',
        ])->status);
    }

    private function importUser(string $login, string $avatar): int {
        $yaml = "---\n$login:\n  password: x\n  email: $login@example.test\n  full_name: Imported\n  bio: \"\"\n  website: \"\"\n".
                "  avatar: $avatar\n  approved: 1\n  joined_at: 2015-03-04 05:06:07\n  group: Friend\n";
        $this->admin()->post('/admin/?action=import_chyrp', [
            'hash' => $this->hash(), 'media_url' => '', 'users_file' => new \CURLStringFile($yaml, 'users.yaml', 'text/yaml'),
        ]);
        preg_match('~<tr id="user_(\d+)"[^>]*>(?:(?!</tr>).)*\('.$login.'\)~s',
                   $this->page($this->admin(), '/admin/?action=manage_users&query='.$login)->body, $row);
        $this->assertNotEmpty($row, "The imported user isn't in Manage Users.");
        return (int) $row[1];
    }

    public function testAvatarFilesAreDeletedWithTheAvatar(): void {
        $token = bin2hex(random_bytes(4));
        $login = "chyrptest$token";
        $password = bin2hex(random_bytes(8));
        $id = $this->createUser($login, 'Friend', true, $password);
        $deleted = false;
        try {
            $user = $this->login($login, $password);
            $upload = fn () => ['avatar' => new \CURLStringFile($this->image(), "avatar-$token.png", 'image/png')];

            $this->saveProfile($user, $login, $upload());
            $this->saveProfile($user, $login);
            $this->page($this->guest(), "/uploads/avatar-$token.png");

            $this->saveProfile($user, $login, $upload());
            $this->page($this->guest(), "/uploads/avatar-$token.png", 404);
            $this->page($this->guest(), "/uploads/avatar-$token-2.png");

            $this->saveProfile($user, $login, ['remove_avatar' => 'on']);
            $this->page($this->guest(), "/uploads/avatar-$token-2.png", 404);

            $this->saveProfile($user, $login, $upload());
            $this->page($this->guest(), "/uploads/avatar-$token.png");
            $this->deleteUser($id);
            $deleted = true;
            $this->page($this->guest(), "/uploads/avatar-$token.png", 404);
        } finally {
            if (!$deleted)
                $this->deleteUser($id);
        }
    }

    public function testAvatarFilesInUseAreKept(): void {
        $token = bin2hex(random_bytes(4));
        $login = "chyrptest$token";
        $password = bin2hex(random_bytes(8));
        $file = "/uploads/avatar-$token.png";
        $id = $this->createUser($login, 'Friend', true, $password);
        $post = $page = null;
        $others = [];
        try {
            $user = $this->login($login, $password);
            $this->saveProfile($user, $login, ['avatar' => new \CURLStringFile($this->image(), "avatar-$token.png", 'image/png')]);

            $this->deleteUser($this->importUser("{$login}a", "avatar-$token.png"));
            $this->page($this->guest(), $file);

            $this->deleteUser($this->importUser("{$login}b", "../uploads/avatar-$token.png"));
            $this->page($this->guest(), $file);

            $others = [$this->importUser("{$login}c", "avatar-$token.png"), $this->importUser("{$login}d", "avatar-$token.png")];
            $post = $this->createPost(self::marker('avatar in a post'), "![]($file)");
            $this->saveProfile($user, $login, ['remove_avatar' => 'on']);
            $this->deleteUser(array_pop($others));
            $this->page($this->guest(), $file);

            $page = $this->createPage(self::marker('avatar in a page'), "![]($file)");
            $this->deletePost($post);
            $post = null;
            $this->deleteUser(array_pop($others));
            $this->page($this->guest(), $file);

            $this->deletePage($page);
            $page = null;
            $this->deleteUser($this->importUser("{$login}e", "avatar-$token.png"));
            $this->page($this->guest(), $file, 404);
        } finally {
            if ($post)
                $this->deletePost($post);
            if ($page)
                $this->deletePage($page);
            array_map($this->deleteUser(...), $others);
            $this->deleteUser($id);
        }
    }
}
