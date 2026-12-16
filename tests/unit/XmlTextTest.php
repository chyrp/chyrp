<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * xml_text() (includes/helpers/text.php): text written to an export is valid
 * XML and reads back exactly the same.
 */
final class XmlTextTest extends UnitTestCase {
    public static function setUpBeforeClass(): void {
        parent::setUpBeforeClass();
        self::load('helpers/text.php');
    }

    private static function read(string $text): string {
        $xml = simplexml_load_string("<?xml version=\"1.0\" encoding=\"utf-8\"?><a b=\"$text\">$text</a>");
        self::assertNotFalse($xml);
        return (string) $xml;
    }

    public static function texts(): array {
        return [
            'entities' => ['&amp; &amp;lt; &nbsp; &eacute; &#33; &unknown;'],
            'markup' => ['<p title="a">b</p> <!--more--> ]]> \'c\''],
            'line breaks' => ["one\r\ntwo\nthree\rfour\tfive"],
            'emoji' => ['🎉 é “quoted”'],
            'blank' => [''],
            'zero' => ['0'],
        ];
    }

    #[DataProvider('texts')]
    public function testTextReadsBackTheSame(string $text): void {
        $this->assertSame($text, self::read(xml_text($text)));
    }

    public function testCharactersXmlDoesNotAllowAreReplaced(): void {
        $this->assertSame("a\u{FFFD}b\u{FFFD}c", self::read(xml_text("a\x0Bb\xFFc")));
        $this->assertSame('', xml_text(null));
    }
}
