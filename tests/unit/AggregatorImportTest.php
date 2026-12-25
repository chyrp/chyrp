<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** What Aggregator saves from a feed: harmless HTML only, and nothing from a visitor's form. */
#[RunTestsInSeparateProcesses]
final class AggregatorImportTest extends UnitTestCase {
    protected function setUp(): void {
        require_once __DIR__.'/../src/aggregator_stubs.php';
        self::load('class/Modules.php');
        self::load('lib/YAML.php');
        self::load('../modules/aggregator/aggregator.php');
    }

    private static function import(string $contents, array $data, int $last_updated = 0, string $feather = 'text'): int|false {
        $feed = ['url' => 'https://example.org/feed', 'last_updated' => $last_updated, 'feather' => $feather,
                 'author' => 1, 'status' => 'public', 'data' => $data];
        $aggregator = (new \ReflectionClass('Aggregator'))->newInstanceWithoutConstructor();
        return (new \ReflectionMethod('Aggregator', 'import'))->invoke($aggregator, 'Test', $feed, $contents);
    }

    private static function item(string $title, string $text = '', string $date = '2026-01-02T00:00:00Z'): string {
        return '<item><title>'.htmlspecialchars($title).'</title><description>'.htmlspecialchars($text)."</description><pubDate>$date</pubDate></item>";
    }

    private static function rss(string ...$items): string {
        return '<rss><channel>'.implode('', $items).'</channel></rss>';
    }

    public static function values(): array {
        return [
            'ordinary HTML' => ['<p>A <a href="https://example.org/?a=1&amp;b=2">link</a> &amp; <em>more</em></p>',
                                '<p>A <a href="https://example.org/?a=1&amp;b=2">link</a> & <em>more</em></p>'],
            'a list, a table and an image' => ['<ul><li>x</li></ul><table><tr><td colspan="2">y</td></tr></table><img src="/a.png" alt="z" />',
                                               '<ul><li>x</li></ul><table><tr><td colspan="2">y</td></tr></table><img src="/a.png" alt="z" />'],
            'a script' => ['a<script>marker</script>b', 'ab'],
            'a script without its end' => ['a<script src="x">marker', 'amarker'],
            'an encoded script' => ['a&lt;script&gt;marker&lt;/script&gt;b', 'ab'],
            'an event and a style' => ['<b onclick="marker" style="color: red">x</b>', '<b>x</b>'],
            'a script address' => ['<a href="javascript:marker">x</a>', '<a>x</a>'],
            'a frame and a form' => ['<iframe src="https://example.org/"></iframe><form><input name="x"></form>y', 'y'],
            'quotes' => ['A "B" <a href="/" title="C">D</a> \'E\'', 'A &quot;B&quot; <a href="/" title="C">D</a> \'E\''],
            'a smaller-than sign' => ['1 < 2 and <3', '1 &lt; 2 and &lt;3'],
            'brackets in a title' => ['News [video] {x}', 'News [video] {x}'],
        ];
    }

    #[DataProvider('values')]
    public function testOnlyHarmlessHtmlIsSaved(string $text, string $expected): void {
        self::import(self::rss(self::item($text, $text)), ['title' => 'title', 'body' => 'feed[description]']);
        $values = \Post::$added[0][0];
        $this->assertSame($expected, $values['title']);
        $this->assertSame($expected, $values['body']);
        $this->assertSame([$expected => [$expected, 3]], \Aggregator::clean([html_entity_decode($text) => [html_entity_decode($text), 3]]));
    }

    public static function markup(): array {
        return [
            'a link' => ['[x](javascript:marker)'],
            'a link with spaces' => ["[x] [y]\n\n  [y]: javascript:marker"],
            'a short reference' => ["[x][]\n\n[x]: javascript:marker"],
            'an image' => ['![x](javascript:marker)'],
            'an address in brackets' => ['<javascript:marker>'],
            'attributes' => ['# x {onclick=marker}'],
            'attributes after a class' => ["x {.a onclick=marker}\n=====\n"],
            'a link with attributes' => ['[x](https://example.org/){onclick=marker}'],
            'a code block with attributes' => ["``` {.a onclick=marker}\nx\n```"],
            'a Textile link' => ['"x":javascript:marker'],
            'a Textile image' => ['!x.png!:javascript:marker'],
            'a Textile reference' => ["\"x\":y\n\n[y]javascript:marker"],
            'Textile attributes' => ['p(a#b){onclick:marker}. x'],
            'Textile without markup' => ['notextile. <b onclick="marker">x</b>'],
        ];
    }

    #[DataProvider('markup')]
    public function testMarkupCannotAddScriptsLater(string $text): void {
        $clean = \Aggregator::clean($text);
        $level = error_reporting(E_ALL & ~E_DEPRECATED);
        $markdown = \Michelf\MarkdownExtra::defaultTransform($clean);
        $textile = (new \Netcarver\Textile\Parser())->parse($clean);
        error_reporting($level);

        foreach (['plain' => $clean, 'Markdown' => $markdown, 'Textile' => $textile] as $name => $html) {
            $document = new \DOMDocument();
            @$document->loadHTML('<?xml encoding="utf-8">'.$html);
            foreach ((new \DOMXPath($document))->query('//@*') as $attribute) {
                $this->assertStringStartsNotWith('on', $attribute->nodeName, "$name: $html");
                $this->assertStringNotContainsString('javascript:', $attribute->nodeValue, "$name: $html");
            }
        }
        $this->assertStringNotContainsString('<javascript', $markdown.$textile);
    }

    public function testReadMoreDoesNotSplitAFeedsText(): void {
        self::load('../modules/read_more/read_more.php');
        foreach (['a &lt;!--more--&gt; &lt;b&gt;', 'a <!--more--> b', 'a &lt;!--more(x)--&gt; b', 'a <\!--more--\> b', 'a `<!--more-->` b',
                  'a e51b2b9a58824dd068d8777ec6e97e4d(((more))) b', 'a e51b2b9a58824dd0e51b2b9a58824dd068d8777ec6e97e4d68d8777ec6e97e4d b'] as $text) {
            $clean = \Aggregator::clean($text);
            $level = error_reporting(E_ALL & ~E_DEPRECATED);
            $shown = [$clean, \Michelf\MarkdownExtra::defaultTransform($clean), (new \Netcarver\Textile\Parser())->parse($clean)];
            error_reporting($level);
            foreach ($shown as $html) {
                $this->assertSame($html, \ReadMore::makesafe($html), $text);
                $this->assertStringNotContainsString('e51b2b9a58824dd068d8777ec6e97e4d', $html, $text);
            }
        }
    }

    public static function sources(): array {
        return [
            'a web address' => ['https://example.org/?a=1&b=2', 'https://example.org/?a=1&b=2'],
            'without a scheme' => ['example.org/a', 'http://example.org/a'],
            'a script' => ['javascript:marker', ''],
            'a script with a tab' => ["java\tscript:marker", ''],
            'an encoded script' => ['javascript&#58;marker', ''],
            'a script with an incomplete entity' => ['javascript&#58marker;', 'http://javascript&#58marker;'],
            'text' => ['Ada Lovelace', ''],
        ];
    }

    #[DataProvider('sources')]
    public function testSourcesAreWebAddresses(string $text, string $expected): void {
        self::import(self::rss(self::item($text)), ['source' => 'title', 'title' => 'title'], 0, 'link');
        $this->assertSame($expected, \Post::$added[0][0]['source']);
    }

    public function testAQuotesSourceIsText(): void {
        self::import(self::rss(self::item('Ada Lovelace')), ['source' => 'title'], 0, 'quote');
        $this->assertSame('Ada Lovelace', \Post::$added[0][0]['source']);
    }

    public function testQuotesCannotEndAnAttribute(): void {
        self::import(self::rss(self::item('https://example.org/" title="marker')), ['title' => 'title', 'source' => 'feed[title]'], 0, 'quote');
        foreach (['title', 'source'] as $attr) {
            $document = new \DOMDocument();
            $document->loadHTML('<a href="'.\Post::$added[0][0][$attr].'">x</a>');
            $this->assertSame(1, $document->getElementsByTagName('a')->item(0)->attributes->length);
        }
    }

    public function testEntitiesStayOutOfTheSlug(): void {
        self::import(self::rss(self::item('News [video] (HD) & more')), ['title' => 'title']);
        $this->assertSame('news-video-hd-more', \Post::$added[0][1]);
    }

    public function testNewItemsAreAddedInOrder(): void {
        $feed = self::rss(self::item('Newest', '', '2026-01-04T00:00:00Z'), self::item('Old', '', '2026-01-01T00:00:00Z'),
                          self::item('Between', '', '2026-01-03T00:00:00Z'), self::item('Late', '', '2026-01-02T12:00:00Z'));
        $this->assertSame(strtotime('2026-01-04T00:00:00Z'), self::import($feed, ['title' => 'title'], strtotime('2026-01-02T00:00:00Z')));
        $this->assertSame(['Late', 'Between', 'Newest'], array_column(array_column(\Post::$added, 0), 'title'));
    }

    public function testAtomAndRdfFeedsAreRead(): void {
        $this->assertNotFalse(self::import('<feed xmlns="http://www.w3.org/2005/Atom"><entry><title>Atom</title><updated>2026-01-02T00:00:00Z</updated></entry></feed>', ['title' => 'title']));
        $this->assertNotFalse(self::import('<rdf>'.self::item('RDF').'</rdf>', ['title' => 'title']));
        $this->assertSame(['Atom', 'RDF'], array_column(array_column(\Post::$added, 0), 'title'));
    }

    public function testAFeedThatCannotBeReadIsMarked(): void {
        $this->assertFalse(self::import('not a feed', ['title' => 'title']));
        $this->assertFalse(self::import('', ['title' => 'title']));

        $config = $this->aggregate();
        $this->main();
        $this->assertTrue($config->aggregates['Test']['failed']);
        $this->assertSame([], \Post::$added);
    }

    public function testAVisitorsFormDoesNotStartAggregation(): void {
        $config = $this->aggregate();
        $_POST = ['option' => ['marker' => 'x'], 'trackbacks' => 'https://example.org/', 'tags' => 'marker'];
        $this->main();
        $this->assertSame(0, $config->last_aggregation);

        $_POST = [];
        $this->main();
        $this->assertGreaterThan(0, $config->last_aggregation);
    }

    public function testAnEmptyIntervalUpdatesOnEveryVisit(): void {
        $config = $this->aggregate();
        $config->aggregate_every = '';
        $this->main();
        $this->assertGreaterThan(0, $config->last_aggregation);
    }

    private function aggregate(): \Config {
        $config = \Config::current();
        $config->disable_aggregation = false;
        $config->last_aggregation = 0;
        $config->aggregate_every = 30;
        $config->aggregates = ['Test' => ['url' => 'http://127.0.0.1:9/feed', 'last_updated' => 0, 'feather' => 'text',
                                          'author' => 1, 'status' => 'public', 'data' => ['title' => 'title']]];
        return $config;
    }

    private function main(): void {
        (new \ReflectionClass('Aggregator'))->newInstanceWithoutConstructor()->main_index(null);
    }
}
