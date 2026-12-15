<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/** Reordering feathers and pages needs the permissions for it, and the order of pages is saved. */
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

    /** @return array<int, int> Each test page's parent, in the order of the list. */
    private function pages(string $token): array {
        $list = new \DOMDocument();
        @$list->loadHTML('<?xml encoding="utf-8">'.$this->page($this->admin(), '/admin/?action=manage_pages')->body);
        $xpath = new \DOMXPath($list);

        $pages = [];
        foreach ($xpath->query('//ul[@class="sort_pages"]//li[contains(div, "'.$token.'")]') as $item) {
            $parent = $xpath->evaluate('string(ancestor::li[1]/@id)', $item);
            $pages[(int) substr($item->getAttribute('id'), 10)] = (int) substr($parent, 10);
        }

        return $pages;
    }

    public function testDraggedPagesAreSaved(): void {
        $token = bin2hex(random_bytes(4));
        try {
            foreach (['one', 'two', 'three'] as $name)
                $this->assertSame(302, $this->admin()->post('/admin/?action=add_page', [
                    'hash' => $this->hash(), 'title' => "Chyrp test $name $token", 'body' => 'Order test.', 'parent_id' => '0',
                    'public' => 'on', 'show_in_list' => 'on', 'slug' => '',
                ])->status);

            $ids = array_keys($this->pages($token));
            $this->assertCount(3, $ids);
            sort($ids);
            [$one, $two, $three] = $ids;

            foreach ([[$three => 0, $one => $three, $two => 0], [$two => 0, $three => 0, $one => 0]] as $order) {
                $fields = ['action' => 'organize_pages', 'hash' => $this->hash()];
                foreach (array_keys($order) as $index => $id)
                    $fields["page_list[$index]"] = (string) $id;
                foreach ($order as $id => $parent)
                    $fields["parent[$id]"] = (string) $parent;

                $this->assertSame(200, $this->admin()->post('/includes/ajax.php', $fields)->status);
                $this->assertSame($order, $this->pages($token));
            }
        } finally {
            foreach (array_keys($this->pages($token)) as $id)
                $this->deletePage($id);
        }
    }
}
