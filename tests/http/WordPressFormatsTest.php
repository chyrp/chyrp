<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/**
 * The WordPress importer turns link, quote and video posts into Link, Quote
 * and Video posts while those feathers are on, and into Text posts while
 * they're off. An image that the import didn't copy into the uploads stays
 * Text. A module's import_wordpress_post_<format> filter wins over the
 * importer, and import_wordpress_post still runs. The Import page says which
 * formats keep their type (#842).
 */
final class WordPressFormatsTest extends TestCase {
    private const FEATHERS = ['link', 'quote', 'video', 'photo'];

    private function setFeather(string $feather, bool $on): \Closure {
        $enabled = str_contains($this->page($this->admin(), '/admin/?action=feathers')->body, "action=disable&amp;feather=$feather&amp;");
        $set = function (bool $on) use ($feather) {
            $action = $on ? 'enable' : 'disable';
            $this->assertSame(302, $this->admin()->get("/admin/?action=$action&feather=$feather&hash=".$this->hash())->status,
                              "Couldn't $action the $feather feather.");
        };

        if ($enabled === $on)
            return function () {};

        $set($on);
        return fn() => $set($enabled);
    }

    private function withFeathers(bool $on, callable $test): void {
        $restore = array_map(fn($feather) => $this->setFeather($feather, $on), self::FEATHERS);
        try {
            $test();
        } finally {
            array_map(fn($undo) => $undo(), array_reverse($restore));
        }
    }

    private static function item(string $title, string $format, string $body): string {
        return "<item><title>$title</title><content:encoded><![CDATA[$body]]></content:encoded>".
               '<wp:post_date>2019-05-06 07:08:09</wp:post_date><wp:post_name>chyrp-'.bin2hex(random_bytes(6)).'</wp:post_name>'.
               '<wp:status>publish</wp:status><wp:post_type>post</wp:post_type>'.
               "<category domain=\"post_format\" nicename=\"post-format-$format\"><![CDATA[".ucfirst($format).']]></category></item>';
    }

    private function import(string $items): void {
        $response = $this->admin()->post('/admin/?action=import_wordpress', [
            'hash' => $this->hash(), 'media_url' => '',
            'xml_file' => new \CURLStringFile('<?xml version="1.0" encoding="UTF-8" ?><rss version="2.0" '.
                'xmlns:excerpt="http://wordpress.org/export/1.2/excerpt/" xmlns:content="http://purl.org/rss/1.0/modules/content/" '.
                'xmlns:wp="http://wordpress.org/export/1.2/"><channel><title>Test</title><generator>https://wordpress.org/?v=6.7</generator>'.
                "$items</channel></rss>", 'wordpress.xml', 'text/xml'),
        ]);
        $this->assertSame(302, $response->status, "The import didn't finish.");
        $this->assertSame([], $response->phpErrors());
    }

    /** @return int[] The posts that match the search, read from Manage → Posts. */
    private function posts(string $query): array {
        preg_match_all('~<tr id="post_(\d+)"~', $this->page($this->admin(), '/admin/?action=manage_posts&query='.rawurlencode($query))->body, $m);
        return array_map('intval', $m[1]);
    }

    /** The feather of the one post that contains the word. */
    private function feather(string $word): string {
        $found = [];
        foreach (['text', 'link', 'quote', 'video', 'photo'] as $feather)
            if ($this->posts("feather:$feather $word"))
                $found[] = $feather;

        $this->assertCount(1, $found, "Expected one post with \"$word\".");
        return $found[0];
    }

    private function deletePosts(string $token): void {
        foreach ($this->posts($token) as $id)
            $this->deletePost($id);
    }

    /** @return array<string, string> format => the feather its post became */
    private function importEachFormat(): array {
        $token = bin2hex(random_bytes(4));
        try {
            $this->import(self::item("Chyrp link $token-link", 'link', '<a href="https://example.org/'.$token.'">Example</a> Worth reading.').
                          self::item("Chyrp quote $token-quote", 'quote', "<blockquote>Quoted $token-quote</blockquote> Someone").
                          self::item("Chyrp video $token-video", 'video', "https://www.youtube.com/watch?v=aqz-KE-bpKQ Film $token-video").
                          self::item("Chyrp image $token-image", 'image', "<img src=\"https://elsewhere.example/photo.png\" /> Photo $token-image"));

            $feathers = [];
            foreach (['link', 'quote', 'video', 'image'] as $format)
                $feathers[$format] = $this->feather("$token-$format");

            return $feathers;
        } finally {
            $this->deletePosts($token);
        }
    }

    public function testFormatsKeepTheirTypeWhileTheirFeathersAreOn(): void {
        $this->withFeathers(true, function () {
            $this->assertSame(['link' => 'link', 'quote' => 'quote', 'video' => 'video', 'image' => 'text'], $this->importEachFormat());

            $line = trim(self::xpath($this->page($this->admin(), '/admin/?action=import'))
                ->query('//form[@id="import_wordpress_form"]//p[@class="wordpress-formats"]')->item(0)?->textContent ?? '');
            $this->assertSame('Link, Quote, Video, and Photo posts keep their type; other posts become Text posts.', $line);
        });
    }

    public function testFormatsBecomeTextWhileTheirFeathersAreOff(): void {
        $this->withFeathers(false, function () {
            $this->assertSame(['link' => 'text', 'quote' => 'text', 'video' => 'text', 'image' => 'text'], $this->importEachFormat());

            $xpath = self::xpath($this->page($this->admin(), '/admin/?action=import'));
            $form = $xpath->query('//form[@id="import_wordpress_form"]')->item(0);
            $this->assertCount(0, $xpath->query('.//p[@class="wordpress-formats"]', $form));
            $this->assertStringNotContainsString('make sure that the required feathers are enabled', $form->textContent);
        });
    }

    public function testAModuleWinsOverTheImporter(): void {
        $restore = $this->setModule('test_import_export', true);
        $token = bin2hex(random_bytes(4));
        try {
            $this->withFeathers(true, function () use ($token) {
                $this->import(self::item("Chyrp [module] $token", 'quote', "<blockquote>Quoted $token</blockquote>"));

                $this->assertSame('link', $this->feather($token));
                $ids = $this->posts($token);
                $this->assertSame($ids, array_values(array_intersect($ids, $this->posts('source:example.org/module'))), 'The module\'s link is not kept.');
                $this->assertCount(1, $this->posts("pinned:1 $token"), 'import_wordpress_post didn\'t run.');
            });
        } finally {
            $this->deletePosts($token);
            $restore();
        }
    }

    private static function xpath(\Chyrp\Tests\Response $response): \DOMXPath {
        $document = new \DOMDocument();
        @$document->loadHTML('<?xml encoding="utf-8">'.$response->body);
        return new \DOMXPath($document);
    }
}
