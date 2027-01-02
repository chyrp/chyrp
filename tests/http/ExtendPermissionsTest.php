<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\Client;
use Chyrp\Tests\TestCase;

/** The links in the menu's Extend section go only to pages that the visitor may open (#724; needs admin credentials). */
final class ExtendPermissionsTest extends TestCase {
    private const PAGES = ['modules' => 'toggle_extensions', 'feathers' => 'toggle_extensions',
                           'themes' => 'change_settings', 'theme_editor' => 'change_settings'];

    private function person(string $permission): Client {
        $token = bin2hex(random_bytes(4));
        $password = bin2hex(random_bytes(8));
        $this->createGroup("Chyrp test extend $token", ['view_site', $permission]);
        $this->createUser("chyrp-test-$token", "Chyrp test extend $token", true, $password);
        return $this->login("chyrp-test-$token", $password);
    }

    public function testTheMenuShowsThePagesThatOpen(): void {
        $undo = $this->setModule('theme_editor', true);

        try {
            foreach (['toggle_extensions' => 'Modules', 'change_settings' => 'Themes'] as $permission => $first) {
                $client = $this->person($permission);
                $start = $this->page($client, '/admin/?action=extend')->body;
                $this->assertMatchesRegularExpression("~<title>[^<]*: $first</title>~", $start, $permission);
                $this->assertMatchesRegularExpression('~<li class="extend selected"~', $start, $permission);

                foreach (self::PAGES as $page => $needed) {
                    $allowed = ($needed == $permission);
                    $this->assertSame($allowed, str_contains($start, "action=$page\""), "$permission: the link to $page.");
                    $this->assertSame($allowed ? 200 : 403, $client->get("/admin/?action=$page")->status, "$permission: $page.");
                }
            }
        } finally {
            $undo();
        }
    }
}
