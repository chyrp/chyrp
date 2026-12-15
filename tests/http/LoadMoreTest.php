<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\Client;
use Chyrp\Tests\TestCase;

/** Settings → Content's Next Page choice, and the script that loads the next page in place (needs admin credentials). */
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

    private function script(string $action): string {
        return $this->page($this->guest(), "/includes/javascript.php?action=$action")->body;
    }

    public function testNextPageChoiceIsSavedAndUsed(): void {
        $admin = $this->admin();
        $fields = $this->settingsForm($admin);
        $this->assertArrayHasKey('load_more', $fields, 'Content Settings has no Next Page choice.');
        $before = $fields['load_more'];

        try {
            foreach (['click' => 'false', 'scroll' => 'true', 'pages' => null, 'sideways' => null] as $choice => $on_scroll) {
                $response = $admin->post('/admin/?action=content_settings', ['load_more' => $choice] + $fields);
                $this->assertSame(302, $response->status, "Saving Next Page as $choice failed.");
                $this->assertSame(($on_scroll === null) ? 'pages' : $choice, $this->settingsForm($admin)['load_more']);

                $index = $this->script('index');
                if ($on_scroll === null) {
                    $this->assertStringNotContainsString('var LoadMore', $index, "The script loads more posts with $choice.");
                } else {
                    $this->assertStringContainsString('var LoadMore', $index, "The front page doesn't load more posts with $choice.");
                    $this->assertStringContainsString("on_scroll: $on_scroll,", $index);
                    $this->assertStringContainsString('var LoadMore', $this->script('search'));
                    $this->assertStringNotContainsString('var LoadMore', $this->script('view'), 'A post page loads more posts.');
                }
            }
        } finally {
            $admin->post('/admin/?action=content_settings', ['load_more' => $before] + $fields);
        }
    }
}
