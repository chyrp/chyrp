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
            'Textile styles' => ['p{color:red}. x', 'p&#123;color:red}. x'],
            'Textile styles with an entity' => ['p{color&#58 red}. x', 'p&#123;color&#58 red}. x'],
            'Markdown attributes' => ['x {.a b=c}', 'x &#123;.a b=c}'],
        ];
    }

    #[DataProvider('texts')]
    public function testOnlyHarmlessHtmlIsKept(string $text, string $clean): void {
        $this->assertSame($clean, harmless_html($text));
    }

    public function testTextileAddsNoStyles(): void {
        require_once self::ROOT.'/includes/lib/packages/autoload.php';
        $textile = new \Netcarver\Textile\Parser();
        foreach (['p{color:red}. x', 'p{color&#58 red}. x', '%{color&#x3a;red}x%', '%{color:red}x%', '*{color:red}x*', '|{color:red}. x|', '!{color:red}/x.png!', "p{color:\nred}. x"] as $text)
            $this->assertStringNotContainsString('style=', $textile->parse(harmless_html($text)), $text);
        $this->assertStringContainsString('style=', $textile->parse('p{color:red}. x'));
    }
}
