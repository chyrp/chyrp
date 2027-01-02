<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/** The Extend pages and the editor's list of images are sorted by name on every server (#795; needs admin credentials). */
final class ExtendOrderTest extends TestCase {
    private array $undo = [];

    protected function tearDown(): void {
        foreach (array_reverse($this->undo) as $undo)
            $undo();
    }

    private function assertSorted(array $names, string $message): void {
        $sorted = $names;
        natcasesort($sorted);
        $this->assertNotEmpty($names, $message);
        $this->assertSame(array_values($sorted), $names, $message);
    }

    public function testModulesFeathersAndThemesAreSortedByName(): void {
        foreach (['tags', 'test_menu', 'comments'] as $module)
            $this->undo[] = $this->setModule($module, true);

        foreach (['modules' => ['.enable ul.extend > li', '.disable ul.extend > li'], 'feathers' => ['.enable ul.extend > li']] as $action => $lists) {
            $page = \Dom\HTMLDocument::createFromString($this->page($this->admin(), "/admin/?action=$action")->body, LIBXML_NOERROR);
            foreach ($lists as $list) {
                $names = [];
                foreach ($page->querySelectorAll($list) as $item)
                    foreach ($item->childNodes as $node)
                        if ($node instanceof \Dom\Element and $node->localName == 'a' and !$node->hasAttribute('class'))
                            $names[] = $node->textContent;

                $this->assertSorted($names, "$action, $list");
            }
        }

        $page = \Dom\HTMLDocument::createFromString($this->page($this->admin(), '/admin/?action=themes')->body, LIBXML_NOERROR);
        foreach (['change_theme', 'change_admin_theme'] as $action) {
            $names = [];
            foreach ($page->querySelectorAll('.theme > a.link[href*="action='.$action.'&"] > span') as $name)
                $names[] = $name->textContent;
            $this->assertSorted($names, $action);
        }
    }

    public function testUploadedImagesAreSortedByName(): void {
        $token = 'chyrp-test-'.bin2hex(random_bytes(4));
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        foreach (['b', '10', 'C', '2', 'a'] as $name) {
            $this->assertSame(200, $this->admin()->post('/admin/?action=upload_image', ['file' => new \CURLStringFile($png, "$token-$name.png", 'image/png')])->status);
            $this->deleteUploadAfterwards("$token-$name.png");
        }

        $images = json_decode($this->page($this->admin(), '/admin/?action=uploaded_images')->body, true);
        $names = array_map(fn($image) => basename($image['image'], '.png'), $images);
        $names = array_values(array_filter($names, fn($name) => str_starts_with($name, $token)));
        $this->assertSame(["$token-2", "$token-10", "$token-a", "$token-b", "$token-C"], $names);
    }
}
