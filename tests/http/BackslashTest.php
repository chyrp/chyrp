<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/** Backslashes sent through forms are kept, can be searched for, and work in passwords. */
final class BackslashTest extends TestCase {
    private function logsIn(string $login, string $password): bool {
        $client = $this->guest();
        $client->get('/?action=login');
        return $client->post('/?action=login', ['login' => $login, 'password' => $password, 'submit' => '1'])->status === 302;
    }

    public function testAPostShowsThemAndIsFoundByThem(): void {
        $title = self::marker('backslash');
        $token = bin2hex(random_bytes(4));
        $id = $this->createPost($title, "Saved in C:\\notes\\$token and \\\\server");
        try {
            foreach ([$token, "notes\\$token", "C:\\notes\\$token", "$token and \\\\server"] as $query) {
                $body = $this->searchPage($this->guest(), $query)->body;
                $this->assertStringContainsString($title, $body, "Searching for $query missed the post.");
                $this->assertStringContainsString("C:\\notes\\$token and \\\\server", $body);
            }

            $this->assertStringNotContainsString($title, $this->searchPage($this->guest(), "notes$token")->body);
        } finally {
            $this->deletePost($id);
        }
    }

    public function testAPasswordWithOneLogsIn(): void {
        $login = 'chyrptest'.bin2hex(random_bytes(4));
        $password = 'a\\b\\\\c'.bin2hex(random_bytes(8)).'\\';
        $this->createUser($login, 'Friend', true, $password);

        $this->assertTrue($this->logsIn($login, $password));
        $this->assertFalse($this->logsIn($login, stripslashes($password)), 'The password was stored without its backslashes.');
    }

    public function testAPasswordStoredWithoutItsBackslashesStillLogsIn(): void {
        $login = 'chyrptest'.bin2hex(random_bytes(4));
        $password = 'a\\b\\\\c'.bin2hex(random_bytes(8));
        $this->createUser($login, 'Friend', true, stripslashes($password));

        $this->assertTrue($this->logsIn($login, $password));
        $this->assertFalse($this->logsIn($login, $password.'\\x'));
    }

    public function testALoginTypedWithOneFindsTheUserStoredWithoutIt(): void {
        $login = 'chyrptest'.bin2hex(random_bytes(4));
        $password = 'a\\b'.bin2hex(random_bytes(8));
        $this->createUser($login, 'Friend', true, stripslashes($password));

        $this->assertTrue($this->logsIn(substr_replace($login, '\\', 5, 0), $password));
        $this->assertFalse($this->logsIn(substr_replace($login, '\\x', 5, 0), $password));
    }

    public function testTheBookmarkletKeepsThem(): void {
        $body = $this->page($this->admin(), '/admin/?action=bookmarklet&title='.rawurlencode('C:\\notes').'&url=&selection='.rawurlencode('\\frac'))->body;
        $this->assertStringContainsString('C:\\notes', $body);
        $this->assertStringContainsString('\\frac', $body);
    }
}
