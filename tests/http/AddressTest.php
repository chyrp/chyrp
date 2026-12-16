<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/** Two dots in an address are ordinary text, unless they're a whole part of its path; that and reserved names are not found. */
final class AddressTest extends TestCase {
    private function assertNotFound(string $address): void {
        $response = $this->page($this->guest(), $address, 404);
        $this->assertStringContainsString('</html>', $response->body, "$address isn't a whole page.");
    }

    public function testSearchingForTwoDots(): void {
        $token = bin2hex(random_bytes(4));
        $title = self::marker('dots');
        $id = $this->createPost($title, "Please wait$token... and a..b");

        try {
            foreach (array("wait$token...", "wait$token%2E%2E%2E") as $query)
                foreach (array("/?action=search&query=$query", "/search/$query/") as $address)
                    $this->assertStringContainsString($title, $this->page($this->guest(), $address)->body, "$address misses the post.");

            $this->assertStringContainsString($title, $this->page($this->admin(), "/admin/?action=manage_posts&query=wait$token...")->body);
        } finally {
            $this->deletePost($id);
        }
    }

    public function testTwoDotsInTheQueryString(): void {
        foreach (array('/?utm=a..b', '/?utm=../..', '/?utm=%2e%2e%2f', '/archive/?x=..', '/?action=search&query=..') as $address)
            $this->assertStringContainsString('</html>', $this->page($this->guest(), $address)->body, "$address isn't a whole page.");
    }

    public function testParentFoldersAreNotFound(): void {
        foreach (array('/archive/../', '/archive/%2e%2e/', '/archive/%2e%2e/x/', '/x%2f%2e%2e%2farchive/', '/%2e%2e%2flayouts%2fdefault/',
                       '/%2e%2e%5clayouts%5cdefault/', '/search/%2e%2e/', '/%252e%252e%252flayouts%252fdefault/') as $address)
            $this->assertNotFound($address);
    }

    public function testFilesOutsideTheThemeAreNotShown(): void {
        foreach (array('../../includes/config.yaml.php', '%2e%2e%2f%2e%2e%2fincludes%2fconfig.yaml.php') as $file) {
            $response = $this->admin()->get("/admin/?action=theme_editor&file=$file");
            $this->assertStringNotContainsString('secure_hashkey', $response->body, "$file is shown.");
        }

        foreach (array('../stardust', '%2e%2e%2fstardust') as $theme) {
            $response = $this->admin()->get("/admin/?action=preview_theme&theme=$theme&hash=".$this->hash());
            $this->assertSame([], $response->phpErrors());
            $this->assertNotSame(302, $response->status, "$theme is used as a theme.");
        }
    }

    public function testReservedNamesAreNotFound(): void {
        foreach (array('display', 'current', 'parse', 'post_from_url', '__construct') as $name)
            foreach (array("/$name/", "/$name", "/$name/feed/", "/$name/?a=1") as $address)
                $this->assertNotFound($address);
    }
}
