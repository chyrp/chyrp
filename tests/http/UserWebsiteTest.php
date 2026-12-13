<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/** A user's website is kept only as an http or https address, and admin pages escape it. */
final class UserWebsiteTest extends TestCase {
    public function testUserControlsKeepOnlyWebAddresses(): void {
        $token = bin2hex(random_bytes(4));
        $login = "chyrptest$token";
        $password = bin2hex(random_bytes(8));
        $id = $this->createUser($login, 'Friend', true, $password);
        try {
            $user = $this->login($login, $password);
            $fields = ['email' => "$login@example.test", 'full_name' => '', 'bio' => '', 'new_password1' => '', 'new_password2' => ''];

            foreach (['javascript:alert(1)', 'http://example.test/" onmouseover="alert(1)" x="'] as $website) {
                $this->assertSame(302, $user->post('/?action=controls', $fields + ['website' => $website])->status);
                foreach (["/admin/?action=delete_user&id=$id", '/admin/?action=manage_users&query='.$login] as $page) {
                    $body = $this->page($this->admin(), $page)->body;
                    $this->assertStringNotContainsString('javascript:alert', $body, "$page shows a javascript: website.");
                    $this->assertStringNotContainsString('" onmouseover', $body, "$page shows a website that adds attributes.");
                }
            }

            $this->assertSame(302, $user->post('/?action=controls', $fields + ['website' => "$login.example.test"])->status);
            $this->assertStringContainsString("href=\"http://$login.example.test\"", $this->page($this->admin(), "/admin/?action=delete_user&id=$id")->body,
                                              "A website without a scheme didn't get http://.");
        } finally {
            $this->deleteUser($id);
        }
    }
}
