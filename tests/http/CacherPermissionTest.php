<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/** The Cacher module drops its pages when a group's permissions change. */
final class CacherPermissionTest extends TestCase {
    private bool $enabled_here = false;

    protected function setUp(): void {
        if (str_contains($this->page($this->admin(), '/admin/?action=modules')->body, 'action=disable&amp;module=cacher&amp;'))
            return;

        $this->assertSame(302, $this->admin()->get('/admin/?action=enable&module=cacher&hash='.$this->hash())->status);
        $this->enabled_here = true;
    }

    protected function tearDown(): void {
        if ($this->enabled_here)
            $this->admin()->get('/admin/?action=disable&module=cacher&hash='.$this->hash());
    }

    public function testAPrivatePostIsntServedFromTheCache(): void {
        $slug = 'chyrp-test-'.bin2hex(random_bytes(4));
        $id = $this->createPost(self::marker('cached'), "Text $slug.", 'private', ['slug' => $slug]);
        $restore = $this->changeGuests(['view_private']);
        try {
            $guest = $this->guest();
            for ($visit = 1; $visit <= 3; $visit++)
                $this->page($guest, "/?action=view&url=$slug");
        } finally {
            $restore();
        }

        $page = $guest->get("/?action=view&url=$slug")->body;
        $this->deletePost($id);
        $this->assertStringNotContainsString("Text $slug.", $page, 'Guests got a private post after they lost the permission for it.');
    }
}
