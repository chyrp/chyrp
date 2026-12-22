<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/** General Settings saves one of the installed languages, and otherwise keeps the language as it is. */
final class LanguageSettingTest extends TestCase {
    private const SETTINGS = '/admin/?action=general_settings';

    private string $file;

    protected function setUp(): void {
        $this->file = dirname(__DIR__, 2).'/includes/locale/zz_ZZ.mo';
        file_put_contents($this->file, '');
    }

    protected function tearDown(): void {
        unlink($this->file);
    }

    /** The settings as the form would send them. */
    private function fields(): array {
        $form = \Dom\HTMLDocument::createFromString($this->page($this->admin(), self::SETTINGS)->body, LIBXML_NOERROR)
                    ->querySelector('select[name="locale"]')->closest('form');
        $fields = [];
        foreach ($form->querySelectorAll('input[name]:not([type="checkbox"]), textarea[name]') as $field)
            $fields[$field->getAttribute('name')] = $field->getAttribute('value') ?? $field->textContent;
        foreach ($form->querySelectorAll('input[type="checkbox"][checked]') as $field)
            $fields[$field->getAttribute('name')] = $field->getAttribute('value') ?? 'on';
        foreach ($form->querySelectorAll('select') as $select)
            $fields[$select->getAttribute('name')] = ($select->querySelector('option[selected]') ?? $select->querySelector('option'))->getAttribute('value');
        return $fields;
    }

    private function save(array $fields): string {
        $this->assertSame(302, $this->admin()->post(self::SETTINGS, $fields)->status);
        $page = \Dom\HTMLDocument::createFromString($this->page($this->admin(), self::SETTINGS)->body, LIBXML_NOERROR);
        return $page->querySelector('select[name="locale"] option[selected]')?->getAttribute('value') ?? 'none';
    }

    public function testOnlyInstalledLanguagesAreSaved(): void {
        $fields = $this->fields();
        if (!str_contains($this->page($this->admin(), self::SETTINGS)->body, 'value="zz_ZZ"'))
            $this->markTestSkipped('This test needs the site to run from this folder.');

        try {
            $this->assertSame('zz_ZZ', $this->save(['locale' => 'zz_ZZ'] + $fields));
            $this->assertSame('zz_ZZ', $this->save(['locale' => 'yy_YY'] + $fields));
            $this->assertSame('zz_ZZ', $this->save(['locale' => ''] + $fields));
            $this->assertSame('zz_ZZ', $this->save(array_diff_key($fields, ['locale' => true])));
            $this->assertSame('en_US', $this->save(['locale' => 'en_US'] + $fields));
        } finally {
            $this->assertSame($fields['locale'], $this->save($fields));
        }
    }
}
