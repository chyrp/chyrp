<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/** Posts and pages never share a slug, written or edited (needs admin credentials). */
final class SlugTest extends TestCase {
    private static function slug(?string $location): string {
        parse_str((string) parse_url((string) $location, PHP_URL_QUERY), $query);
        if (isset($query['url']))
            return $query['url'];

        $path = explode('/', trim((string) parse_url((string) $location, PHP_URL_PATH), '/'));
        return urldecode((string) end($path));
    }

    private function writePost(string $title, string $slug): string {
        $now = date('Y-m-d H:i:s');
        $response = $this->admin()->post('/admin/?action=add_post', [
            'feather' => 'text', 'hash' => $this->hash(), 'title' => $title, 'body' => 'Slug test.', 'status' => 'public',
            'slug' => $slug, 'created_at' => $now, 'original_time' => $now, 'trackbacks' => '',
        ]);
        $this->assertSame(302, $response->status, "Writing \"$title\" didn't redirect.");
        return self::slug($response->header('location'));
    }

    private function writePage(string $title, string $slug): string {
        $response = $this->admin()->post('/admin/?action=add_page', [
            'hash' => $this->hash(), 'title' => $title, 'body' => 'Slug test.', 'parent_id' => '0',
            'public' => 'on', 'show_in_list' => 'on', 'slug' => $slug,
        ]);
        $this->assertSame(302, $response->status, "Writing page \"$title\" didn't redirect.");
        return self::slug($response->header('location'));
    }

    /** @return int[] */
    private function ids(string $type, string $token): array {
        $list = $this->page($this->admin(), "/admin/?action=manage_{$type}s&query=".urlencode($token))->body;
        preg_match_all('~<tr id="'.$type.'_(\d+)"~', $list, $matches);
        return array_map('intval', $matches[1]);
    }

    public function testPostSlugsStayUnique(): void {
        $token = bin2hex(random_bytes(4));
        $title = "Chyrp test slug $token";
        $base = "chyrp-test-slug-$token";
        try {
            $first = $this->writePost($title, '');
            $second = $this->writePost($title, '');
            $third = $this->writePost("$title 2", '');
            $fourth = $this->writePost("$title typed", $second);
            $this->assertSame($base, $first);
            $this->assertCount(4, array_unique([$first, $second, $third, $fourth]), 'Two posts got the same slug.');

            $ids = $this->ids('post', $token);
            $this->assertCount(4, $ids);
            $id = min($ids);
            $now = date('Y-m-d H:i:s');
            $edit = fn(string $slug) => $this->admin()->post('/admin/?action=update_post', [
                'id' => (string) $id, 'hash' => $this->hash(), 'title' => $title, 'body' => 'Edited.', 'status' => 'public',
                'slug' => $slug, 'created_at' => $now, 'original_time' => $now, 'trackbacks' => '',
            ]);

            $this->assertSame(302, $edit($third)->status);
            $edited = (string) $this->page($this->admin(), "/admin/?action=edit_post&id=$id")->inputValue('slug');
            $this->assertNotSame($third, $edited, 'Editing a slug to a taken one kept it.');
            $this->assertStringStartsWith($third.'-', $edited);

            $this->assertSame(302, $edit($edited)->status);
            $this->assertSame($edited, $this->page($this->admin(), "/admin/?action=edit_post&id=$id")->inputValue('slug'),
                              'Saving a post with its own slug changed it.');
        } finally {
            foreach ($this->ids('post', $token) as $id)
                $this->deletePost($id);
        }
    }

    public function testPageSlugsStayUnique(): void {
        $token = bin2hex(random_bytes(4));
        $title = "Chyrp test slug $token";
        try {
            $first = $this->writePage($title, '');
            $second = $this->writePage($title, '');
            $third = $this->writePage("$title 2", $second);
            $this->assertCount(3, array_unique([$first, $second, $third]), 'Two pages got the same slug.');

            $ids = $this->ids('page', $token);
            $this->assertCount(3, $ids);
            $id = max($ids);
            $edit = fn(string $slug) => $this->admin()->post('/admin/?action=update_page', [
                'id' => (string) $id, 'hash' => $this->hash(), 'title' => $title, 'body' => 'Edited.', 'parent_id' => '0',
                'public' => 'on', 'show_in_list' => 'on', 'slug' => $slug,
            ]);

            $this->assertSame(302, $edit($first)->status);
            $edited = (string) $this->page($this->admin(), "/admin/?action=edit_page&id=$id")->inputValue('slug');
            $this->assertNotSame($first, $edited, 'Editing a page slug to a taken one kept it.');

            $this->assertSame(302, $edit($edited)->status);
            $this->assertSame($edited, $this->page($this->admin(), "/admin/?action=edit_page&id=$id")->inputValue('slug'),
                              'Saving a page with its own slug changed it.');
        } finally {
            foreach ($this->ids('page', $token) as $id)
                $this->deletePage($id);
        }
    }

    public function testPagesWhoseTitlesGiveNoSlugCanBeAdded(): void {
        $before = $this->ids('page', '!!!');
        try {
            foreach ([1, 2] as $page)
                $this->writePage('!!!', '');

            $this->assertCount(count($before) + 2, $this->ids('page', '!!!'), 'A second page without a slug could not be added.');
        } finally {
            foreach (array_diff($this->ids('page', '!!!'), $before) as $id)
                $this->deletePage($id);
        }
    }

    public function testASlugWithASlashDoesNotChooseATemplate(): void {
        $template = __DIR__.'/../../themes/stardust/pages/page.twig';
        $token = bin2hex(random_bytes(4));
        $title = "Chyrp test slug $token";
        $this->writePage($title, "../chyrp-test-$token");
        $other = dirname($template, 2)."/chyrp-test-$token.twig";

        try {
            file_put_contents($other, "other template $token");
            rename($template, $template.'.test');
            $response = $this->guest()->get("/?action=page&url=%2e%2e%2fchyrp-test-$token");
            $this->assertStringNotContainsString("other template $token", $response->body);
        } finally {
            rename($template.'.test', $template);
            unlink($other);
            foreach ($this->ids('page', $token) as $id)
                $this->deletePage($id);
        }
    }
}
