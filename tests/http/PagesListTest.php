<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/** The theme's page list leaves out private pages for visitors who can't view them (#482). */
final class PagesListTest extends TestCase {
    public function testPrivatePageIsListedOnlyForThoseWhoCanViewIt(): void {
        $public = self::marker('listed-public-page');
        $private = self::marker('listed-private-page');
        $this->createPage($public, 'Anyone can read this.');
        $this->createPage($private, 'Only some groups can read this.', true, false);

        $guest = $this->page($this->guest(), '/')->body;
        $this->assertStringContainsString($public, $guest);
        $this->assertStringNotContainsString($private, $guest, 'A guest sees a private page in the page list.');

        $admin = $this->page($this->admin(), '/')->body;
        $this->assertStringContainsString($public, $admin);
        $this->assertStringContainsString($private, $admin, 'An administrator lost a private page from the page list.');
    }

    public function testNotFoundPagesInTheAdminListOnlyWhatTheVisitorCanSee(): void {
        $public = self::marker('listed-public-page');
        $private = self::marker('listed-private-page');
        $unlisted = self::marker('unlisted-page');
        $this->createPage($public, 'Anyone can read this.');
        $this->createPage($private, 'Only some groups can read this.', true, false);
        $this->createPage($unlisted, 'Left out of the list.', false);

        foreach (array('/admin/?action=display', '/admin/?action=parse', '/admin/index.php/%2e%2e/') as $address) {
            $guest = $this->page($this->guest(), $address, 404)->body;
            $this->assertStringContainsString($public, $guest);
            $this->assertStringNotContainsString($private, $guest, "A guest sees a private page at $address.");
            $this->assertStringNotContainsString($unlisted, $guest, "A guest sees an unlisted page at $address.");
        }

        $manage = $this->page($this->admin(), '/admin/?action=manage_pages')->body;
        foreach (array($public, $private, $unlisted) as $title)
            $this->assertStringContainsString($title, $manage, 'A page is missing from Manage Pages.');
    }
}
