<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/**
 * Quotes and angle brackets in a post's values stay text in forms and links.
 * The File, Link and Photo feathers are enabled for the test if they aren't.
 */
final class FieldValuesTest extends TestCase {
    private const VALUE = 'https://example.org/a"b\'c<d>/?e=1&f=2';

    /** @var string[] The feathers this test turned on. */
    private array $enabled_here = [];

    protected function setUp(): void {
        $list = $this->page($this->admin(), '/admin/?action=feathers')->body;
        foreach (['file', 'link', 'photo'] as $feather)
            if (!str_contains($list, "action=disable&amp;feather=$feather&amp;")) {
                $this->toggle('enable', $feather);
                $this->enabled_here[] = $feather;
            }
    }

    protected function tearDown(): void {
        foreach ($this->enabled_here as $feather)
            $this->toggle('disable', $feather);
    }

    private function toggle(string $action, string $feather): void {
        $response = $this->admin()->get("/admin/?action=$action&feather=$feather&hash=".$this->hash());
        $this->assertSame(302, $response->status, "Couldn't $action $feather.");
    }

    private function add(string $feather, string $title, array $fields): int {
        $now = date('Y-m-d H:i:s');
        $response = $this->admin()->post('/admin/?action=add_post', $fields + [
            'feather' => $feather, 'hash' => $this->hash(), 'title' => $title, 'caption' => '', 'status' => 'public',
            'slug' => '', 'created_at' => $now, 'original_time' => $now, 'trackbacks' => '',
        ]);
        $this->assertSame(302, $response->status, "The $feather post wasn't saved.");
        return $this->findId('post', $title);
    }

    private function upload(string $name): \CURLFile {
        $path = tempnam(sys_get_temp_dir(), 'chyrp');
        file_put_contents($path, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));
        register_shutdown_function('unlink', $path);
        return new \CURLFile($path, 'image/png', "$name.png");
    }

    private function query(string $html, string $expression): string {
        $document = new \DOMDocument();
        @$document->loadHTML('<?xml encoding="utf-8">'.$html);
        return (new \DOMXPath($document))->evaluate("string($expression)");
    }

    private function assertFormsKeep(int $id, string $name): void {
        $forms = [
            'admin' => $this->page($this->admin(), "/admin/?action=edit_post&id=$id"),
            'theme' => $this->admin()->post('/includes/ajax.php', ['action' => 'edit_post', 'id' => (string) $id]),
        ];
        foreach ($forms as $form => $response) {
            $this->assertCleanResponse($response);
            $this->assertSame(self::VALUE, $this->query($response->body, "//input[@name=\"$name\"]/@value"), "$name in the $form form.");
        }
    }

    public function testPhotoValues(): void {
        $title = self::marker('photo values');
        $id = $this->add('photo', $title, [
            'photo' => $this->upload('chyrp-test-'.bin2hex(random_bytes(4))),
            'option[alt_text]' => self::VALUE, 'option[source]' => self::VALUE,
        ]);
        try {
            $this->assertFormsKeep($id, 'option[alt_text]');
            $this->assertFormsKeep($id, 'option[source]');

            $post = $this->searchPage($this->guest(), self::token($title))->body;
            $this->assertSame(self::VALUE, $this->query($post, '//a[img[@class="image"]]/@href'));
        } finally {
            $this->deletePost($id);
        }
    }

    public function testFileValues(): void {
        $id = $this->add('file', self::marker('file values'), [
            'filename' => $this->upload('chyrp-test-'.bin2hex(random_bytes(4))), 'option[source]' => self::VALUE,
        ]);
        try {
            $this->assertFormsKeep($id, 'option[source]');
        } finally {
            $this->deletePost($id);
        }
    }

    public function testLinkValues(): void {
        $title = self::marker('link values');
        $id = $this->add('link', $title, ['name' => $title, 'source' => self::VALUE, 'description' => 'A link.']);
        try {
            $this->assertFormsKeep($id, 'source');

            $post = $this->searchPage($this->guest(), self::token($title))->body;
            $this->assertSame(self::VALUE, $this->query($post, '//a[@class="link"]/@href'));
        } finally {
            $this->deletePost($id);
        }
    }
}
