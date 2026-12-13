<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/** truncate() in includes/helpers.php, also the templates' truncate filter. */
final class TruncateTest extends UnitTestCase
{
    public static function cases(): array
    {
        return [
            "short enough" =>      ["Hello world", 20, false, "Hello world"],
            "breaks at a space" => ["Hello wonderful world", 15, false, "Hello..."],
            "exact" =>             ["Hello wonderful world", 15, true, "Hello wonder..."],
            "one long word" =>     ["Supercalifragilistic", 10, false, "Superca..."],
            "html, short" =>       ["<b>Hi</b> there", 20, false, "<b>Hi</b> there"],
            "html, closes tags" => ["<b>Hello wonderful</b> world", 15, false, "<b>Hello...</b>"],
            "html, long word" =>   ["<em>Supercalifragilistic</em>", 10, false, "<em>Superca...</em>"],
        ];
    }

    #[DataProvider("cases")]
    public function testTruncate(string $text, int $length, bool $exact, string $expected): void
    {
        $html = str_contains($text, "<");
        $this->assertSame($expected, truncate($text, $length, "...", $exact, $html));
    }
}
