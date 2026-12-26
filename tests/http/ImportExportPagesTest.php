<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\Response;
use Chyrp\Tests\TestCase;

/** The Import and Export pages: one row per source, messages where they belong, and modules' additions in place (#809). */
final class ImportExportPagesTest extends TestCase {
    private static function document(Response $response): \DOMXPath {
        $document = new \DOMDocument();
        @$document->loadHTML('<?xml encoding="utf-8">'.$response->body);
        return new \DOMXPath($document);
    }

    private function assertLabelled(\DOMXPath $xpath, string $page): void {
        $ids = [];
        foreach ($xpath->query('//*[@id]') as $element)
            $ids[] = $element->getAttribute('id');

        $this->assertSame([], array_keys(array_filter(array_count_values($ids), fn($count) => $count > 1)), "$page has ids more than once.");

        foreach ($xpath->query('//div[@id="content"]//input[not(@type="hidden")]') as $input) {
            $id = $input->getAttribute('id');
            $this->assertNotSame('', $id, "$page has a field without an id.");
            $this->assertCount(1, $xpath->query("//label[@for='$id']"), "$page has no label for #$id.");
        }
    }

    public function testImportShowsOneRowPerSource(): void {
        $restore = $this->setModule('test_import_export', true);
        try {
            $response = $this->page($this->admin(), '/admin/?action=import');
            $xpath = self::document($response);

            $rows = [];
            foreach ($xpath->query('//div[@class="io-accordion"]/details[@name="import-source"]') as $row)
                $rows[] = $row->getAttribute('id');

            $this->assertSame(['import-chyrp', 'import-wordpress', 'import-ghost', 'import-tumblr', 'import-textpattern', 'import-movabletype', 'import-more'], $rows);
            $this->assertCount(0, $xpath->query('//details[@open]'), 'A row is open before anything happened.');
            $this->assertSame(1, substr_count($response->body, 'id="test_import_form"'), "import_choose isn't shown once.");
            $this->assertCount(1, $xpath->query('//details[@id="import-more"]//form[@id="test_import_form"]'));
            $this->assertCount(1, $xpath->query('//form[@id="import_wordpress_form"]//p[@id="test_wordpress_note"]'));
            $this->assertLabelled($xpath, 'Import');
        } finally {
            $restore();
        }
    }

    public function testImportMessagesShowInTheirSource(): void {
        $client = $this->admin();
        foreach (['import_chyrp'     => ['import-chyrp', 'Choose at least one file to import.', []],
                  'import_wordpress' => ['import-wordpress', 'Choose a WordPress export file.', []],
                  'import_ghost'     => ['import-ghost', 'Choose a Ghost export file.', []],
                  'import_textpattern' => ['import-textpattern', 'Could not connect to the specified TextPattern database.',
                                           ['host' => 'chyrp-test-unreachable.invalid', 'username' => '', 'password' => '', 'database' => 'none', 'prefix' => '']]] as $action => [$row, $message, $fields]) {
            $response = $client->post("/admin/?action=$action", ['hash' => $this->hash()] + $fields);
            $this->assertSame(302, $response->status, "$action didn't redirect.");
            $this->assertStringContainsString('source=', (string) $response->header('Location'));

            $page = $client->follow($response);
            $xpath = self::document($page);
            $this->assertCount(1, $xpath->query("//details[@id='$row'][@open]//p[contains(@class, 'boo')][contains(., '$message')]"), "$action's message isn't in its open row.");
            $this->assertCount(0, $xpath->query("//div[@id='content']/p[contains(@class, 'message')][contains(., '$message')]"), "$action's message is also at the top.");
            $this->assertSame([], $page->phpErrors());
        }
    }

    public function testExportGroupsItsItemsWithModulesAdditions(): void {
        $restore = $this->setModule('test_import_export', true);
        try {
            $client = $this->admin();
            $xpath = self::document($this->page($client, '/admin/?action=export'));

            $this->assertCount(1, $xpath->query('//form[@id="export_form"]//fieldset[@class="io-list"]//input[@id="test_export"]'));
            $this->assertCount(4, $xpath->query('//form[@id="export_form"]//details[@class="io-only"]//input[starts-with(@name, "filter_")]'));
            $this->assertCount(1, $xpath->query('//form[@id="export_form"]//aside//button[@type="submit"]'));
            $this->assertLabelled($xpath, 'Export');

            $zip = tempnam(sys_get_temp_dir(), 'chyrp');
            file_put_contents($zip, $client->post('/admin/?action=export', ['hash' => $this->hash(), 'groups' => 'on', 'filter_groups' => '', 'test_export' => 'on'])->body);
            $archive = new \ZipArchive();
            $opened = $archive->open($zip);
            $files = [];
            for ($i = 0; $opened === true and $i < $archive->numFiles; $i++)
                $files[] = $archive->getNameIndex($i);
            unlink($zip);

            $this->assertSame(['groups.yaml', 'test.txt'], $files);
        } finally {
            $restore();
        }
    }

    public function testExportWithNothingChosen(): void {
        $client = $this->admin();
        $response = $client->post('/admin/?action=export', ['hash' => $this->hash()]);
        $this->assertSame(302, $response->status);
        $this->assertStringContainsString('Choose at least one thing to export.', $client->follow($response)->body);
    }
}
