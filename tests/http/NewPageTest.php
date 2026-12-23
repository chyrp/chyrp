<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/** A page written without touching "Allow everyone to view?" is public, and editing shows the page's own value (#738). */
final class NewPageTest extends TestCase {
    /** @return array<string, string> The fields the form at the address sends, as a browser would. */
    private function fields(string $path): array {
        $form = \Dom\HTMLDocument::createFromString($this->page($this->admin(), $path)->body, LIBXML_NOERROR)
                    ->querySelector('input[name="public"]')->closest('form');
        $fields = [];
        foreach ($form->querySelectorAll('input[name]:not([type="checkbox"]):not([type="submit"]), textarea[name]') as $field)
            $fields[$field->getAttribute('name')] = $field->getAttribute('value') ?? $field->textContent;
        foreach ($form->querySelectorAll('input[type="checkbox"][checked]') as $field)
            $fields[$field->getAttribute('name')] = $field->getAttribute('value') ?? 'on';
        foreach ($form->querySelectorAll('select[name]') as $select)
            $fields[$select->getAttribute('name')] = ($select->querySelector('option[selected]') ?? $select->querySelector('option'))->getAttribute('value');
        return $fields;
    }

    public function testNewPageIsPublic(): void {
        $title = self::marker('new page');
        $slug = 'chyrp-test-'.self::token($title);
        $fields = ['hash' => $this->hash(), 'title' => $title, 'body' => 'Open to all.', 'slug' => $slug] + $this->fields('/admin/?action=write_page');
        $this->assertSame(302, $this->admin()->post('/admin/?action=add_page', $fields)->status);
        $id = $this->findId('page', $title);
        try {
            $this->assertStringContainsString('Open to all.', $this->page($this->guest(), "/?action=page&url=$slug")->body);
        } finally {
            $this->deletePage($id);
        }
    }

    public function testEditingShowsThePagesOwnValue(): void {
        $private = $this->createPage(self::marker('private page'), 'Closed.', true, false);
        $public = $this->createPage(self::marker('public page'), 'Open.');
        $this->assertArrayNotHasKey('public', $this->fields("/admin/?action=edit_page&id=$private"));
        $this->assertArrayHasKey('public', $this->fields("/admin/?action=edit_page&id=$public"));
    }
}
