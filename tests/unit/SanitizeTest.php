<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class SanitizeTest extends UnitTestCase {
    public static function names(): array {
        return [
            'Cyrillic' => ['A', 'д', 49],
            'Japanese' => ['AB', '日', 32],
            'emoji' => ['A', '😀', 24],
        ];
    }

    #[DataProvider('names')]
    public function testLongNamesEndAtACharacterBoundary(string $prefix, string $character, int $count): void {
        $name = $prefix.str_repeat($character, 70);
        $tail = str_repeat($character, $count);

        $this->assertSame($prefix.$tail, sanitize($name, false));
        $this->assertSame(strtolower($prefix).$tail, sanitize($name));
    }

    public function testByteLimitAppliesAfterLowercasing(): void {
        $unicode = function_exists('mb_strtolower');
        $this->assertSame(($unicode ? 'i' : 'İ'), sanitize('İ', true, false, 2));
        $this->assertSame(($unicode ? "i\u{0307}" : 'İ'), sanitize('İ', true, false, 0));
    }

    public function testByteLimitCanKeepOrOmitAWholeCharacter(): void {
        $this->assertSame('', sanitize('😀', false, false, 3));
        $this->assertSame('A😀', sanitize('A😀B', false, false, 5));
    }

    public function testAsciiNamesKeepTheSameOptions(): void {
        $this->assertSame('ab-c', sanitize('  AB CD! ', true, false, 4));
        $this->assertSame('AB-CD', sanitize('  AB CD! ', false, false, 0));
        $this->assertSame('abcd', sanitize('  AB CD! ', true, true));
        $this->assertSame('ab-c', sanitize('  AB CD! ', true, false, -1));
    }
}
