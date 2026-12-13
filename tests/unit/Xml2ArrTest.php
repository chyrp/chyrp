<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;

/** xml2arr() turns an imported post's <content> into the post's attributes. */
final class Xml2ArrTest extends UnitTestCase {
    public function testConvertsTextAndNestedElements(): void {
        $xml = simplexml_load_string('<content><title>Hello</title><body>Tom &amp;amp; Jerry</body>'.
                                     '<extra><a>1</a><b>2</b></extra></content>');

        $this->assertSame(['title' => 'Hello', 'body' => 'Tom &amp; Jerry', 'extra' => ['a' => '1', 'b' => '2']], xml2arr($xml));
    }

    public function testEmptyElementIsAnEmptyString(): void {
        $this->assertSame('', xml2arr(simplexml_load_string('<content/>')));
    }
}
