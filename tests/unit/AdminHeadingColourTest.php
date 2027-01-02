<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;

/** The admin's page headings are readable in light mode: at least 4.5:1, as WCAG AA asks of text (#813). */
final class AdminHeadingColourTest extends UnitTestCase {
    private static function luminance(string $colour): float {
        $channels = array_map(fn($part) => hexdec(strlen($part) == 1 ? $part.$part : $part) / 255, str_split($colour, intdiv(strlen($colour), 3)));
        [$red, $green, $blue] = array_map(fn($value) => $value <= .04045 ? $value / 12.92 : (($value + .055) / 1.055) ** 2.4, $channels);
        return .2126 * $red + .7152 * $green + .0722 * $blue;
    }

    public function testTheHeadingStandsOutFromThePage(): void {
        $style = file_get_contents(self::ROOT.'/admin/themes/default/style.css');
        $this->assertStringContainsString('#content h1 { margin-bottom: 1.75rem; font-size: 2rem; color: var(--chyrp-title); }', $style);

        $light = strstr($style, '@media (prefers-color-scheme: dark)', true);
        foreach (['title', 'card', 'page'] as $name) {
            $this->assertSame(1, preg_match("~--chyrp-$name: #([0-9a-f]{3,6});~", $light, $colour), $name);
            $luminance[$name] = self::luminance($colour[1]);
        }

        foreach (['card', 'page'] as $name)
            $this->assertGreaterThanOrEqual(4.5, ($luminance[$name] + .05) / ($luminance['title'] + .05), "On the $name.");
    }
}
