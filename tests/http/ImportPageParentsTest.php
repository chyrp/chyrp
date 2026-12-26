<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/** Imported pages keep their parent when their ids change, and only ever point at a page of the same import (#585). */
final class ImportPageParentsTest extends TestCase {
    private const NS = 'http://chyrp.net/export/1.0/';

    public function testChildPagesKeepTheirParentOnTheWayOutAndBack(): void {
        $shared = bin2hex(random_bytes(4));
        $titles = [];
        foreach (['child', 'parent', 'orphan'] as $name)
            $titles[$name] = self::marker("Page parents $shared $name");

        $child = $this->createPage($titles['child'], 'The child, made before its parent.');
        $parent = $this->createPage($titles['parent'], 'The parent.');
        $outside = $this->createPage(self::marker('Page parents outside'), 'A parent that stays out of the file.');
        $orphan = $this->createPage($titles['orphan'], 'A child whose parent stays out of the file.');
        $this->setParent($child, $titles['child'], $parent);
        $this->setParent($orphan, $titles['orphan'], $outside);

        $atom = $this->exportPages($shared);
        $before = self::pages($atom);
        $this->assertSame([$child, $parent, $orphan], array_column($before, 'id'), 'The export has the wrong pages or no ids.');
        $this->assertSame($parent, $before[$titles['child']]['parent_id']);
        $this->assertSame($outside, $before[$titles['orphan']]['parent_id']);

        $this->deletePage($child);
        $this->deletePage($orphan);
        $this->deletePage($parent);

        $this->import($atom);
        $ids = [];
        foreach ($titles as $name => $title)
            $ids[$name] = $this->findId('page', $title);

        try {
            $after = self::pages($this->exportPages($shared));
            $this->assertNotSame($parent, $ids['parent'], 'The imported parent kept its id.');
            $this->assertSame($ids['parent'], $after[$titles['child']]['parent_id'], "The imported child isn't under the imported parent.");
            $this->assertSame(0, $after[$titles['parent']]['parent_id']);
            $this->assertSame(0, $after[$titles['orphan']]['parent_id'], "A page whose parent isn't in the file isn't at the top level.");
        } finally {
            foreach (['child', 'orphan', 'parent'] as $name)
                $this->deletePage($ids[$name]);
            $this->deletePage($outside);
        }
    }

    public function testPagesFromOlderExportsGoToTheTopLevel(): void {
        $shared = bin2hex(random_bytes(4));
        $existing = $this->createPage(self::marker('Page parents existing'), 'A page an old file happens to name.');
        $title = self::marker("Page parents $shared old");

        $this->import(self::feed(self::entry($title, '', (string) $existing)));
        $id = $this->findId('page', $title);

        try {
            $this->assertSame(0, self::pages($this->exportPages($shared))[$title]['parent_id'], "The old file's parent id points at an unrelated page.");
        } finally {
            $this->deletePage($id);
            $this->deletePage($existing);
        }
    }

    public function testParentsThatFormALoopAreBroken(): void {
        $shared = bin2hex(random_bytes(4));
        $titles = [];
        foreach (['first', 'second', 'itself'] as $name)
            $titles[$name] = self::marker("Page parents $shared $name");

        $this->import(self::feed(self::entry($titles['first'], '901', '902').
                                 self::entry($titles['second'], '902', '901').
                                 self::entry($titles['itself'], '903', '903')));
        $ids = [];
        foreach ($titles as $name => $title)
            $ids[$name] = $this->findId('page', $title);

        try {
            $after = self::pages($this->exportPages($shared));
            $this->assertSame(0, $after[$titles['first']]['parent_id']);
            $this->assertSame($ids['first'], $after[$titles['second']]['parent_id']);
            $this->assertSame(0, $after[$titles['itself']]['parent_id']);
        } finally {
            foreach (['second', 'first', 'itself'] as $name)
                $this->deletePage($ids[$name]);
        }
    }

    private function setParent(int $id, string $title, int $parent): void {
        $response = $this->admin()->post('/admin/?action=update_page', [
            'hash' => $this->hash(), 'id' => (string) $id, 'title' => $title, 'body' => 'Moved.',
            'parent_id' => (string) $parent, 'public' => 'on', 'show_in_list' => 'on', 'slug' => '',
        ]);
        $this->assertSame(302, $response->status, "Moving page $id didn't redirect.");
    }

    private function exportPages(string $filter): string {
        $zip = tempnam(sys_get_temp_dir(), 'chyrp');
        file_put_contents($zip, $this->admin()->post('/admin/?action=export', ['hash' => $this->hash(), 'pages' => 'on', 'filter_pages' => $filter])->body);
        $archive = new \ZipArchive();
        $this->assertTrue($archive->open($zip) === true, "The export isn't a zip.");
        $atom = (string) $archive->getFromName('pages.atom');
        $archive->close();
        unlink($zip);
        return $atom;
    }

    /** @return array<string, array{id: int, parent_id: int}> The exported pages by title, in the file's order. */
    private static function pages(string $atom): array {
        $feed = simplexml_load_string($atom);
        self::assertNotFalse($feed, "The export isn't valid XML.");
        $pages = [];
        foreach ($feed->entry as $entry) {
            $attributes = $entry->attributes(self::NS);
            $pages[(string) $entry->title] = ['id' => (int) $attributes->id, 'parent_id' => (int) $attributes->parent_id];
        }
        return $pages;
    }

    private function import(string $atom): void {
        $response = $this->admin()->post('/admin/?action=import_chyrp', [
            'hash' => $this->hash(), 'media_url' => '',
            'pages_file' => new \CURLStringFile($atom, 'pages.atom', 'application/atom+xml'),
        ]);
        $this->assertSame([], $response->phpErrors(), 'PHP errors importing pages.');
        $this->assertSame(302, $response->status, "Importing pages didn't finish: ".substr(strip_tags($response->body), 0, 500));
    }

    private static function feed(string $entries): string {
        return <<<XML
            <?xml version="1.0" encoding="utf-8"?>
            <feed xmlns="http://www.w3.org/2005/Atom" xmlns:chyrp="http://chyrp.net/export/1.0/">
                <title>Chyrp test export</title>
                <generator uri="https://chyrp.net/" version="2.22.0">Chyrp</generator>
            $entries
            </feed>
            XML;
    }

    private static function entry(string $title, string $id, string $parent_id): string {
        $slug = 'chyrp-test-'.self::token($title);
        $own = ($id === '') ? '' : " chyrp:id=\"$id\"";
        return <<<XML
                <entry xml:base="http://example.test/$slug/"$own chyrp:parent_id="$parent_id">
                    <title type="html">$title</title>
                    <updated>2020-01-02T10:00:00+00:00</updated>
                    <published>2020-01-02T10:00:00+00:00</published>
                    <author chyrp:user_id="1"><name>Someone</name><chyrp:login>chyrp-test-nobody</chyrp:login></author>
                    <content type="html">$title</content>
                    <chyrp:public>1</chyrp:public>
                    <chyrp:show_in_list>1</chyrp:show_in_list>
                    <chyrp:list_order>0</chyrp:list_order>
                    <chyrp:clean>$slug</chyrp:clean>
                    <chyrp:url>$slug</chyrp:url>
                </entry>
            XML;
    }
}
