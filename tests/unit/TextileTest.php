<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;

/** The bundled Textile parser keeps long texts. */
final class TextileTest extends UnitTestCase {
    public function testALongParagraphIsKept(): void {
        $html = (new \Netcarver\Textile\Parser())->parse(str_repeat('A *bold* word and a "link":https://example.test, ', 2000).'the end.');

        $this->assertSame(2000, substr_count($html, '<strong>bold</strong>'));
        $this->assertSame(2000, substr_count($html, '<a href="https://example.test">link</a>'));
        $this->assertStringEndsWith('the end.</p>', $html);
    }
}
