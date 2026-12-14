<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/** POSTs from other sites are refused; POSTs from this site still work. */
final class CrossSiteTest extends TestCase {
    public function testUserControlsRefuseAnotherSite(): void {
        $token = bin2hex(random_bytes(4));
        $login = "chyrptest$token";
        $password = bin2hex(random_bytes(8));
        $id = $this->createUser($login, 'Friend', true, $password);
        try {
            $client = $this->login($login, $password);
            $fields = ['email' => "$login@example.test", 'full_name' => '', 'bio' => '', 'website' => '',
                       'new_password1' => 'changed-by-another-site', 'new_password2' => 'changed-by-another-site'];

            $client->sendHeader('Origin: https://evil.example');
            $this->assertSame(403, $client->post('/?action=controls', $fields)->status, 'A POST from another site was accepted.');

            $other = $this->guest();
            $other->get('/?action=login');
            $this->assertNotSame(302, $other->post('/?action=login', ['login' => $login, 'password' => 'changed-by-another-site', 'submit' => '1'])->status,
                                 'The password was changed from another site.');

            $client->sendHeader('Origin: '.self::baseUrl());
            $this->assertSame(302, $client->post('/?action=controls', $fields)->status, 'A POST from this site was refused.');
        } finally {
            $this->deleteUser($id);
        }
    }

    public function testAjaxAndLoginRefuseAnotherSite(): void {
        $client = $this->guest();
        $client->sendHeader('Origin: https://evil.example');
        $this->assertSame(403, $client->post('/includes/ajax.php', ['action' => 'delete_post', 'id' => '1'])->status);

        $client->sendHeader('Origin: null');
        $this->assertSame(403, $client->post('/?action=login', ['login' => 'x', 'password' => 'y', 'submit' => '1'])->status);
    }

    public function testAdminLinksNeedTheSecurityKey(): void {
        foreach (['/admin/?action=change_theme&theme=stardust', '/admin/?action=change_admin_theme&theme=default',
                  '/admin/?action=enable&feather=text', '/admin/?action=disable&feather=text',
                  '/admin/?action=change_theme&theme=stardust&hash=wrong'] as $path)
            $this->assertSame(403, $this->admin()->get($path)->status, "$path worked without the security key.");
    }

    public function testAdminLinksWorkWithTheSecurityKey(): void {
        $admin = $this->admin();
        $themes = $admin->get('/admin/?action=themes')->body;
        $this->assertSame(1, preg_match('/class="theme current[^"]*"[^>]*>\s*<a href="[^"]*action=change_theme&amp;theme=([a-z0-9_-]+)&amp;/', $themes, $current),
                          'The Themes page marks no theme as the current one.');
        $this->assertSame(1, preg_match('/action=change_theme&amp;theme=([a-z0-9_-]+)&amp;hash=([0-9a-f]+)/', $themes, $link),
                          'The Themes page has no link with the security key.');
        [, $theme, $hash] = $link;

        try {
            $this->assertSame(302, $admin->get("/admin/?action=change_theme&theme=$theme&hash=$hash")->status, 'A link with the security key was refused.');
            foreach (['%2e%2e', 'no-such-theme', 'x/../'.$theme] as $name)
                $this->assertNotSame(302, $admin->get("/admin/?action=change_theme&theme=$name&hash=$hash")->status, "Switched to the theme $name.");
        } finally {
            $this->assertSame(302, $admin->get("/admin/?action=change_theme&theme=$current[1]&hash=$hash")->status,
                              "Couldn't switch back to the theme $current[1].");
        }

        $this->assertMatchesRegularExpression('/class="theme current[^"]*"[^>]*>\s*<a href="[^"]*action=change_theme&amp;theme='.$current[1].'&amp;/',
                                              $admin->get('/admin/?action=themes')->body, "The site isn't back on the theme $current[1].");
    }

    public function testSecurityKeysBelongToTheSession(): void {
        $guest = $this->guest();
        $this->assertSame(302, $guest->post('/?action=login', ['login' => getenv('CHYRP_TEST_LOGIN'), 'password' => getenv('CHYRP_TEST_PASSWORD'), 'submit' => '1'])->status,
                          'Logging in a second time failed.');
        $other = $this->hash($guest);
        $this->assertNotSame($this->hash(), $other, 'Two sessions got the same security key.');

        preg_match('/action=change_theme&amp;theme=([a-z0-9_-]+)&amp;hash=/', $this->admin()->get('/admin/?action=themes')->body, $link);
        $this->assertSame(403, $this->admin()->get("/admin/?action=change_theme&theme={$link[1]}&hash=$other")->status,
                          "Another session's security key was accepted.");
    }
}
