<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;

/** safe_links(): only web, mail and relative addresses are left in links and sources. */
final class SafeLinksTest extends UnitTestCase {
    public function testScriptAddressesAreRemoved(): void {
        foreach (['<a href="javascript:alert(1)">x</a>', '<a href="JavaScript:alert(1)">x</a>', "<a href=\"java\nscript:alert(1)\">x</a>",
                  '<a href="&#106;avascript:alert(1)">x</a>', '<a href="javascript&colon;alert(1)">x</a>', '<a href=" javascript:alert(1)">x</a>',
                  '<a href=javascript:alert(1)>x</a>', "<a href='vbscript:x'>x</a>", '<a href="data:text/html,x">x</a>'] as $html)
            $this->assertSame('<a>x</a>', safe_links($html), "$html kept its address.");

        $this->assertSame('<img alt="i" />', safe_links('<img src="javascript:alert(2)" alt="i" />'));
    }

    public function testWebAndRelativeAddressesAreKept(): void {
        foreach (['<a href="https://example.test/a?b=c&amp;d=e" title="t">x</a>', '<a href="http://example.test/">x</a>',
                  '<a href="/relative">x</a>', '<a href="#comment_1">x</a>', '<a href="mailto:a@example.test">x</a>',
                  '<a href="foo/bar:baz">x</a>', '<img src="https://example.test/i.png" alt="i" />'] as $html)
            $this->assertSame($html, safe_links($html));
    }

    public function testTextIsLeftAlone(): void {
        $this->assertSame('<p>Type javascript: here</p>', safe_links('<p>Type javascript: here</p>'));
    }
}
