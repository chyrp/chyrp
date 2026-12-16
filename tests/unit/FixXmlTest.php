<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/** fix_xml() (includes/helpers/text.php) turns HTML text into text for XML. */
final class FixXmlTest extends UnitTestCase {
    public static function setUpBeforeClass(): void {
        parent::setUpBeforeClass();
        self::load('helpers/text.php');
    }

    public static function texts(): array {
        return [
            'named entities' => ['caf&eacute;&nbsp;&rarr;', "café\u{A0}→"],
            'XML entities' => ['a &amp; b &lt;c&gt;', 'a &amp; b &lt;c&gt;'],
            'an escaped entity' => ['&amp;nbsp;', '&amp;nbsp;'],
            'quotes' => ['"a" \'b\'', '&quot;a&quot; &#039;b&#039;'],
            'an address' => ['http://example.org/?a=1&b=2&amp;c=3', 'http://example.org/?a=1&amp;b=2&amp;c=3'],
            'nothing' => [null, ''],
        ];
    }

    #[DataProvider('texts')]
    public function testTextIsEncodedOnceWithoutNamedEntities(?string $html, string $xml): void {
        $this->assertSame($xml, fix_xml($html));
    }
}
