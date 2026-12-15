<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** How Aggregator fills a post's attributes from a feed's item. */
#[RunTestsInSeparateProcesses]
final class AggregatorFieldsTest extends UnitTestCase {
    protected function setUp(): void {
        require_once __DIR__.'/../src/sitemap_stubs.php';
        self::load('class/Modules.php');
        self::load('../modules/aggregator/aggregator.php');
    }

    private static function parse(mixed $mapping, string $item, bool $basic = true): mixed {
        $aggregator = (new \ReflectionClass('Aggregator'))->newInstanceWithoutConstructor();
        return $aggregator->parse_field($mapping, simplexml_load_string("<item>$item</item>", 'SimpleXMLElement', LIBXML_NOCDATA), $basic);
    }

    public static function mappings(): array {
        $image = '<description><![CDATA[<p>A cat <img src="https://example.org/cat.jpg" /></p>]]></description>';
        return [
            'an element' => ['title', '<title>A &amp;amp; B</title>', 'A & B'],
            'an element in a text' => ['Read: feed[title]!', '<title>News</title>', 'Read: News!'],
            'an attribute' => ['feed[link].attr[href]', '<link href="https://example.org/"/>', 'https://example.org/'],
            'XPath with a condition' => ["feed[link[@rel='file']].attr[href]", '<link href="a"/><link rel="file" href="b"/>', 'b'],
            'two elements' => ['feed[title] by feed[author]', '<title>News</title><author>Ada</author>', 'News by Ada'],
            'a missing element' => ['[feed[nothing]]', '<title>News</title>', '[]'],
            'a module function' => ['call:Aggregator::image_from_content(feed[description])', $image, 'https://example.org/cat.jpg'],
            'a text function' => ['call:strip_tags(feed[description])', $image, 'A cat '],
            'text around a function' => ['<b>call:strip_tags(feed[description])</b>', $image, '<b>A cat </b>'],
            'text over several lines' => ['call:strip_tags(feed[description])', "<description><![CDATA[<p>One\nTwo)</p>]]></description>", "One\nTwo)"],
            'two functions' => ['call:strtoupper(feed[title]) and call:strtolower(feed[title])', '<title>News</title>', 'NEWS and news'],
            'brackets in XPath' => ['call:strtoupper(feed[title/text()])!', '<title>News</title>', 'NEWS!'],
            'a mapping over several lines' => ["call:trim(\n  feed[title]\n)", '<title>News</title>', 'News'],
            'a list' => [['a' => 'feed[title]', 'b' => ['feed[title]']], '<title>News</title>', ['a' => 'News', 'b' => ['News']]],
            'a function in a list' => [['call:strtoupper(feed[title])' => ['call:strtolower(feed[title])']], '<title>News</title>', ['NEWS' => ['news']]],
            'content without an image' => ['call:Aggregator::image_from_content(feed[title])', '<title>News</title>', ''],
            'not text' => [3, '<title>News</title>', 3],
        ];
    }

    #[DataProvider('mappings')]
    public function testMappings(mixed $mapping, string $item, mixed $expected): void {
        $this->assertSame($expected, self::parse($mapping, $item));
    }

    public static function texts(): array {
        return [
            'a call' => ['call:strrev(abc)'],
            'a call to an allowed function' => ['call:strip_tags(abc)'],
            'another element' => ['feed[secret]'],
            'another attribute' => ['feed[secret].attr[name]'],
            'a call for another element' => ['call:strrev(feed[secret])'],
        ];
    }

    #[DataProvider('texts')]
    public function testTheFeedsTextStaysText(string $text): void {
        $item = "<title>$text</title><link href=\"$text\"/><secret name=\"n\">s</secret>";
        $this->assertSame($text, self::parse('title', $item));
        $this->assertSame("From $text.", self::parse('From feed[title].', $item));
        $this->assertSame($text, self::parse('feed[link].attr[href]', $item));
        $this->assertSame([$text => $text], self::parse(['feed[title]' => 'feed[title]'], $item));
        $this->assertSame($text, self::parse('call:strip_tags(feed[title])', $item));
    }

    public function testTheFeedsTextIsOneArgument(): void {
        $this->assertSame('<b>x</b> || <b>', self::parse('call:html_entity_decode(feed[title])', '<title>&lt;b&gt;x&lt;/b&gt; || &lt;b&gt;</title>'));
        $this->assertSame(['x || ' => ['x || ']],
                          self::parse(['call:strip_tags(feed[title])' => ['call:strip_tags(feed[title])']], '<title>&lt;b&gt;x&lt;/b&gt; || &lt;b&gt;</title>'));
        $this->assertSame('x || ', self::parse('call:strip_tags(feed[title])', '<title>&lt;b&gt;x&lt;/b&gt; || &lt;b&gt;</title>'));
    }

    public function testOnlyListedFunctionsAreCalled(): void {
        foreach (['strrev', 'STRREV', '\strrev', 'Aggregator::parse_field', ' strrev'] as $function) {
            $this->assertSame('', self::parse("call:$function(feed[title])", '<title>abc</title>'), $function);
            $this->assertSame(['' => ['']], self::parse(["call:$function(feed[title])" => ["call:$function(feed[title])"]], '<title>abc</title>'), $function);
        }
    }
}
