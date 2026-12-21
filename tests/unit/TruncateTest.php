<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/** truncate() in includes/helpers.php, also the templates' truncate filter. */
final class TruncateTest extends UnitTestCase {
    public static function cases(): array {
        return [
            'short enough' =>      ['Hello world', 20, false, 'Hello world'],
            'breaks at a space' => ['Hello wonderful world', 15, false, 'Hello...'],
            'exact' =>             ['Hello wonderful world', 15, true, 'Hello wonder...'],
            'one long word' =>     ['Supercalifragilistic', 10, false, 'Superca...'],
            'html, short' =>       ['<b>Hi</b> there', 20, false, '<b>Hi</b> there'],
            'html, closes tags' => ['<b>Hello wonderful</b> world', 15, false, '<b>Hello...</b>'],
            'html, long word' =>   ['<em>Supercalifragilistic</em>', 10, false, '<em>Superca...</em>'],
            'no spaces' =>         [str_repeat('漢', 12), 10, false, str_repeat('漢', 7).'...'],
            'no spaces, fits' =>   [str_repeat('漢', 10), 10, false, str_repeat('漢', 10)],
            'accents' =>           ['Përshëndetje botë e bukur', 18, false, 'Përshëndetje...'],
            'four bytes' =>        [str_repeat('😀', 12), 10, true, str_repeat('😀', 7).'...'],
            'html, no spaces' =>   ['<b>'.str_repeat('漢', 12).'</b>', 10, false, '<b>'.str_repeat('漢', 7).'...</b>'],
            'html, fits' =>        ['<b>'.str_repeat('漢', 10).'</b>', 10, false, '<b>'.str_repeat('漢', 10).'</b>'],
            'html, entities' =>    ['<b>漢漢&amp;漢漢&lt;漢漢漢漢漢漢</b>', 10, true, '<b>漢漢&amp;漢漢&lt;漢...</b>'],
        ];
    }

    #[DataProvider('cases')]
    public function testTruncate(string $text, int $length, bool $exact, string $expected): void {
        $html = str_contains($text, '<');
        $this->assertSame($expected, truncate($text, $length, '...', $exact, $html));
    }

    public function testShortenedTextIsAlwaysValid(): void {
        $text = 'a漢é😀&amp;'.str_repeat('漢字é😀b', 10);
        foreach ([$text, "<p><em>$text</em> $text</p>"] as $source)
            for ($length = 4; $length < 60; $length++)
                foreach ([true, false] as $exact) {
                    $short = truncate($source, $length, '...', $exact, $source !== $text);
                    $this->assertTrue(mb_check_encoding($short, 'UTF-8'), "$length: $short");
                    $this->assertNotSame('', fix($short));
                    $this->assertLessThanOrEqual($length, mb_strlen(html_entity_decode(strip_tags($short)), 'UTF-8'));
                }
    }

    public function testOnlyTheStartOfALongTextIsRead(): void {
        $text = str_repeat('<b>x</b>', 400000);
        memory_reset_peak_usage();
        $before = memory_get_usage();
        $this->assertSame(str_repeat('<b>x</b>', 6).'<b>x...</b>', truncate($text, 10, '...', true, true));
        $this->assertLessThan(20000000, memory_get_peak_usage() - $before);
    }
}
