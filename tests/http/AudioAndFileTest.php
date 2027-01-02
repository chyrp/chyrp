<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/** The Audio and File feathers: addresses from titles and the labels under More Options (#754; needs admin credentials). */
final class AudioAndFileTest extends TestCase {
    /** @var string[] The feathers this test turned on. */
    private array $enabled_here = [];

    protected function setUp(): void {
        $list = $this->page($this->admin(), '/admin/?action=feathers')->body;
        foreach (['audio', 'file'] as $feather)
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

    public static function feathers(): array {
        return ['audio' => ['audio', 'audio', 'mp3', 'description'], 'file' => ['file', 'filename', 'txt', 'caption']];
    }

    /** Adds a post, finds it by the token in its text, and returns its ID and address. */
    private function add(string $feather, string $field, string $extension, string $text, string $title, string $slug = ''): array {
        $token = bin2hex(random_bytes(4));
        $response = $this->admin()->post('/admin/?action=add_post', [
            'feather' => $feather, 'hash' => $this->hash(), 'title' => $title, $text => "Text $token", 'status' => 'public',
            $field => new \CURLStringFile('test', "chyrp-test-$token.$extension"), 'slug' => $slug, 'trackbacks' => '',
        ]);
        $this->assertSame(302, $response->status, "The $feather post wasn't saved.");
        preg_match('~<tr id="post_(\d+)"~', $this->page($this->admin(), "/admin/?action=manage_posts&query=$token")->body, $row);
        $this->assertNotEmpty($row, "The $feather post isn't in Manage.");
        return [(int) $row[1], (string) $response->header('location')];
    }

    #[DataProvider('feathers')]
    public function testANewPostsAddressComesFromItsTitle(string $feather, string $field, string $extension, string $text): void {
        $token = bin2hex(random_bytes(4));
        $ids = [];
        try {
            [$ids[], $address] = $this->add($feather, $field, $extension, $text, "The Harbour Bell $token");
            $this->assertStringContainsString("the-harbour-bell-$token", $address);

            [$ids[], $address] = $this->add($feather, $field, $extension, $text, "The Harbour Bell $token", "typed-$token");
            $this->assertStringContainsString("typed-$token", $address);

            [$ids[], $address] = $this->add($feather, $field, $extension, $text, '');
            $this->assertStringContainsString("$feather.$ids[2]", $address);
        } finally {
            array_map($this->deletePost(...), $ids);
        }
    }

    #[DataProvider('feathers')]
    public function testEveryLabelUnderMoreOptionsHasItsField(string $feather, string $field, string $extension, string $text): void {
        [$id] = $this->add($feather, $field, $extension, $text, 'Labels');
        try {
            $forms = [
                'write' => $this->page($this->admin(), "/admin/?action=write_post&feather=$feather"),
                'edit'  => $this->page($this->admin(), "/admin/?action=edit_post&id=$id"),
                'theme' => $this->admin()->post('/includes/ajax.php', ['action' => 'edit_post', 'id' => (string) $id]),
            ];
            foreach ($forms as $form => $response) {
                $this->assertCleanResponse($response);
                $document = new \DOMDocument();
                @$document->loadHTML('<?xml encoding="utf-8">'.$response->body);
                $xpath = new \DOMXPath($document);
                $labels = $xpath->query('//*[starts-with(@id, "more_options")]//label');
                $this->assertGreaterThan(3, $labels->length);
                foreach ($labels as $label)
                    $this->assertSame(1, $xpath->query('//*[@id="'.$label->getAttribute('for').'"]')->length,
                                      'The label "'.trim($label->textContent)."\" in the $form form has no field.");
            }
        } finally {
            $this->deletePost($id);
        }
    }
}
