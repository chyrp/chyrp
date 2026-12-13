<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;

/** safe_html(): only the attributes markup needs, and only web, mail and relative addresses. */
final class SafeHtmlTest extends UnitTestCase {
    private static function markdown(string $text): string {
        return trim(safe_html(\Michelf\MarkdownExtra::defaultTransform($text)));
    }

    public function testScriptAddressesAreRemoved(): void {
        foreach (['<a href="javascript:alert(1)">x</a>', '<a href="JavaScript:alert(1)">x</a>', "<a href=\"java\nscript:alert(1)\">x</a>",
                  '<a href="&#106;avascript:alert(1)">x</a>', '<a href="javascript&colon;alert(1)">x</a>', '<a href=" javascript:alert(1)">x</a>',
                  '<a href=javascript:alert(1)>x</a>', "<a href='vbscript:x'>x</a>", '<a href="data:text/html,x">x</a>',
                  '<a/href=javascript:alert(1)>x</a>'] as $html)
            $this->assertSame('<a>x</a>', safe_html($html), "$html kept its address.");

        $this->assertSame('<img alt="i" />', safe_html('<img src="javascript:alert(2)" alt="i" />'));
    }

    public function testOnlyAllowedAttributesAreKept(): void {
        $this->assertSame('<p lang="en">p</p>', safe_html('<p style="position:fixed" lang="en" onclick="alert(1)">p</p>'));
        $this->assertSame('<a title="x&gt;">x</a>', safe_html('<a title="x>" href="javascript:1" onmouseover="alert(1)">x</a>'));
        $this->assertSame('<a title=" href=x:y">t</a>', safe_html('<a title=" href=x:y" >t</a>'));
        $this->assertSame('<td colspan="2" align="right">c</td>', safe_html('<td colspan=2 align=right>c</td>'));
    }

    public function testWebAndRelativeAddressesAreKept(): void {
        foreach (['<a href="https://example.test/a?b=c&amp;d=e" title="t">x</a>', '<a href="http://example.test/">x</a>',
                  '<a href="/relative">x</a>', '<a href="#comment_1">x</a>', '<a href="mailto:a@example.test">x</a>',
                  '<a href="foo/bar:baz">x</a>', '<img src="https://example.test/i.png" alt="i" />'] as $html)
            $this->assertSame($html, safe_html($html));
    }

    public function testMarkdownAttributeBlocksCantAddHandlers(): void {
        $this->assertSame('<p><img src="/nope.png" alt="javascript:alert(1)" /></p>',
                          self::markdown('![javascript:alert(1)](/nope.png){onerror=location=alt}'));
        $this->assertSame('<p><img src="/nope.png" alt="x" title="a&gt;b" /></p>',
                          self::markdown('![x](/nope.png "a>b"){onerror=location=alt}'));
        $this->assertSame('<p><a href="http://ok.test/">x</a></p>', self::markdown('[x](http://ok.test/){onfocus=a tabindex=0 autofocus=1}'));
        $this->assertSame('<p><a>click</a></p>', self::markdown('[click](javascript:alert(1))'));
    }

    public function testMarkdownStillWorks(): void {
        $this->assertSame('<p><a href="https://ok.test/a?b=c&amp;d=e" title="T">ok</a></p>',
                          self::markdown('[ok](https://ok.test/a?b=c&d=e "T")'));
        $this->assertStringContainsString('<a href="#fn:1" class="footnote-ref" role="doc-noteref">1</a>', self::markdown("Foot[^1]\n\n[^1]: note"));
    }

    public function testIdsAndClassesAreOnlyKeptForFootnotes(): void {
        $this->assertSame('<p><a href="#c">del</a></p>', self::markdown('[del](#c){.comment_delete_link #comment_delete_123}'));
        $this->assertSame('<li id="fn:1" class="footnote">x</li>', safe_html('<li id="fn:1" class="footnote">x</li>'));
        $this->assertSame('<p><a href="http://o.test/">x</a></p>', self::markdown('[x](http://o.test/){.footnote .comment_delete_link}'));
        $this->assertSame('<a>x</a>', safe_html('<a id="fn x" class="footnote-ref comment_delete_link">x</a>'));
    }

    public function testUnclosedTagsBecomeText(): void {
        $this->assertSame('<p>a</p>&lt;img src=x onerror="alert(1)//', safe_html('<p>a</p><img src=x onerror="alert(1)//'));
        $this->assertSame('a < b and <br />', safe_html('a < b and <br />'));
    }

    public function testTextIsLeftAlone(): void {
        $this->assertSame('<p>Type javascript: here</p>', safe_html('<p>Type javascript: here</p>'));
    }
}
