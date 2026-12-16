<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * harmless_html() (includes/helpers/text.php) cleans text from outside the
 * site before it's saved in a post.
 */
final class HarmlessHtmlTest extends UnitTestCase {
    public static function setUpBeforeClass(): void {
        parent::setUpBeforeClass();
        self::load('helpers/text.php');
    }

    public static function texts(): array {
        return [
            'ordinary HTML' => ['<p>Tom &amp; <em>Jerry</em></p>', '<p>Tom &amp; <em>Jerry</em></p>'],
            'a link' => ['<a href="https://example.org/">x</a>', '<a href="https://example.org/">x</a>'],
            'a script' => ['a<script>marker</script>b', 'ab'],
            'a handler' => ['<b onclick="marker">x</b>', '<b>x</b>'],
            'an unknown element' => ['<blink>x</blink>', 'x'],
            'a loose bracket' => ['1 < 2', '1 &lt; 2'],
            'an escaped Read More marker' => ['a &lt;!--more--&gt; b', 'a &lt;&#33;--more--&gt; b'],
            'a Markdown link' => ['[x](y)', '&#91;x](y)'],
            'Markdown attributes' => ['x {.a b=c}', 'x &#123;.a b=c}'],
        ];
    }

    #[DataProvider('texts')]
    public function testOnlyHarmlessHtmlIsKept(string $text, string $clean): void {
        $this->assertSame($clean, harmless_html($text));
    }
}
