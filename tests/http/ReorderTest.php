<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/** Reordering feathers and pages needs the permissions for it. */
final class ReorderTest extends TestCase {
    public function testVisitorsCantReorderFeathers(): void {
        preg_match_all('~id="list_feathers\[([^\]]+)\]"~', $this->page($this->admin(), '/admin/?action=write_post')->body, $m);
        $this->assertNotEmpty($m[1], 'Write lists no feathers.');

        $list = [];
        foreach ($m[1] as $index => $feather)
            $list["list[$index]"] = "feathers[$feather]";

        $response = $this->guest()->post('/includes/ajax.php', ['action' => 'reorder_feathers'] + $list);
        $this->assertSame(403, $response->status, 'A visitor could reorder the feathers.');
    }

    public function testVisitorsCantOrganizePages(): void {
        $response = $this->guest()->post('/includes/ajax.php', ['action' => 'organize_pages']);
        $this->assertSame(403, $response->status, 'A visitor could organize the pages.');
    }

    public function testReorderingPagesNeedsEditPage(): void {
        $token = bin2hex(random_bytes(4));
        $group = $this->createGroup("Chyrp test readers $token", ['view_site', 'add_post']);
        $password = bin2hex(random_bytes(8));
        $user = $this->createUser("chyrp-test-$token", "Chyrp test readers $token", true, $password);
        try {
            $response = $this->login("chyrp-test-$token", $password)->post('/admin/?action=reorder_pages', ['hash' => $this->hash()]);
            $this->assertSame(403, $response->status, "Someone who can't edit pages could reorder them.");

            $response = $this->admin()->post('/admin/?action=reorder_pages', []);
            $this->assertSame(403, $response->status, 'Pages could be reordered without the security key.');
        } finally {
            $this->deleteUser($user);
            $this->deleteGroup($group);
        }
    }
}
