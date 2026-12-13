<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/** A user's stored password hash doesn't work as their password; the password does, for bcrypt and old MD5 hashes. */
final class StoredHashLoginTest extends TestCase {
    /** Imports a user with the given stored password hash and returns their ID. */
    private function importUser(string $login, string $stored): int {
        $yaml = "---\n$login:\n  password: '$stored'\n  email: $login@example.test\n  full_name: Test $login\n  bio: \"\"\n  website: \"\"\n".
                "  avatar: \"\"\n  approved: 1\n  joined_at: 2015-03-04 05:06:07\n  group: Friend\n";

        $response = $this->admin()->post('/admin/?action=import_chyrp', [
            'hash' => $this->hash(), 'media_url' => '',
            'users_file' => new \CURLStringFile($yaml, 'users.yaml', 'text/yaml'),
        ]);
        $this->assertSame(302, $response->status, "The user couldn't be imported.");

        preg_match('~<tr id="user_(\d+)"[^>]*>(?:(?!</tr>).)*\('.$login.'\)~s',
                   $this->page($this->admin(), '/admin/?action=manage_users&query='.$login)->body, $row);
        $this->assertNotEmpty($row, "The imported user isn't in Manage Users.");
        return (int) $row[1];
    }

    private function logsIn(string $login, string $password): bool {
        $client = $this->guest();
        $client->get('/?action=login');
        return $client->post('/?action=login', ['login' => $login, 'password' => $password, 'submit' => '1'])->status === 302;
    }

    public function testTheStoredHashIsNotThePassword(): void {
        foreach (['bcrypt' => fn($password) => password_hash($password, PASSWORD_BCRYPT), 'md5' => 'md5'] as $kind => $hash) {
            $login = "chyrptest$kind".bin2hex(random_bytes(4));
            $password = bin2hex(random_bytes(8));
            $stored = $hash($password);
            $id = $this->importUser($login, $stored);
            try {
                $this->assertFalse($this->logsIn($login, $stored), "The stored $kind hash worked as the password.");
                $this->assertFalse($this->logsIn($login, strtoupper($stored)), "The upper-cased $kind hash worked as the password.");
                $this->assertTrue($this->logsIn($login, $password), "The password didn't work with a stored $kind hash.");
            } finally {
                $this->deleteUser($id);
            }
        }
    }
}
