<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\Client;
use Chyrp\Tests\TestCase;

/** Settings → Content's Next Page choice, and the page's load_more value that starts loading the next page in place (needs admin credentials). */
final class LoadMoreTest extends TestCase {
    private function settingsForm(Client $admin): array {
        $page = $this->page($admin, '/admin/?action=content_settings');
        $dom = new \DOMDocument();
        @$dom->loadHTML($page->body);
        $form = (new \DOMXPath($dom))->query('//form[@id="content_settings"]')->item(0);
        $this->assertNotNull($form, 'No Content Settings form.');

        $fields = [];
        foreach ($form->getElementsByTagName('input') as $input) {
            $type = $input->getAttribute('type');
            if (in_array($type, ['checkbox', 'radio'], true) and !$input->hasAttribute('checked'))
                continue;
            $fields[$input->getAttribute('name')] = $input->getAttribute('value') ?: (($type === 'checkbox') ? 'on' : '');
        }
        foreach ($form->getElementsByTagName('select') as $select)
            foreach ($select->getElementsByTagName('option') as $option)
                if ($option->hasAttribute('selected') or !isset($fields[$select->getAttribute('name')]))
                    $fields[$select->getAttribute('name')] = $option->getAttribute('value');

        return $fields;
    }

    /** The page's load_more value, from its data block. */
    private function loadMore(string $body): ?string {
        $this->assertSame(1, preg_match('~<script type="application/json" id="chyrp-data">([^<]*)</script>~', $body, $block), 'The page has no data block.');
        $data = json_decode($block[1], true);
        $this->assertArrayHasKey('load_more', $data);
        return $data['load_more'];
    }

    public function testTheScriptHasLoadMore(): void {
        $this->assertStringContainsString('var LoadMore', $this->page($this->guest(), '/includes/javascript.js')->body);
    }

    public function testTheLoadedPagesDataBlockIsNotRun(): void {
        $script = $this->page($this->guest(), '/includes/javascript.js')->body;
        $this->assertSame(1, preg_match('~page\.filter\(["\']script["\']\)\s*\.not\((["\'])(.+?)\1\)\s*\.each\(\s*function\s*\(\)\s*\{\s*\$\.globalEval\(~', $script, $not),
                          'LoadMore no longer picks the scripts it runs with filter("script").not(…).');

        $page = \Dom\HTMLDocument::createFromString($this->page($this->guest(), '/')->body, LIBXML_NOERROR);
        $this->assertNotNull($page->querySelector('script#chyrp-data'), 'The page has no data block.');
        $run = [...$page->querySelectorAll('script:not('.$not[2].')')];
        $this->assertNotEmpty($run);
        $this->assertCount(count($page->querySelectorAll('script')) - 1, $run, 'Only the data block is left out.');
        foreach ($run as $element)
            $this->assertNotSame('chyrp-data', $element->id);
    }

    public function testNextPageChoiceIsSavedAndUsed(): void {
        $admin = $this->admin();
        $fields = $this->settingsForm($admin);
        $this->assertArrayHasKey('load_more', $fields, 'Content Settings has no Next Page choice.');
        $before = $fields['load_more'];
        $id = $this->createPost(self::marker('load more'), 'A post page, which never loads more.');

        try {
            foreach (['click' => 'click', 'scroll' => 'scroll', 'pages' => null, 'sideways' => null] as $choice => $expected) {
                $response = $admin->post('/admin/?action=content_settings', ['load_more' => $choice] + $fields);
                $this->assertSame(302, $response->status, "Saving Next Page as $choice failed.");
                $this->assertSame($expected ?? 'pages', $this->settingsForm($admin)['load_more']);

                $this->assertSame($expected, $this->loadMore($this->page($this->guest(), '/')->body), "The front page with $choice.");
                $this->assertSame($expected, $this->loadMore($this->searchPage($this->guest(), 'post')->body), "A search with $choice.");
                $response = $this->guest()->get("/?action=id&id=$id");
                $this->assertSame(302, $response->status);
                $post = $this->guest()->follow($response);
                $this->assertCleanResponse($post);
                $this->assertNull($this->loadMore($post->body), "A post page loads more posts with $choice.");
            }
        } finally {
            $admin->post('/admin/?action=content_settings', ['load_more' => $before] + $fields);
            $this->deletePost($id);
        }
    }
}
