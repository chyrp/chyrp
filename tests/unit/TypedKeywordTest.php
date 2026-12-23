<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** typed_keyword() keeps a search value that fits the column's PostgreSQL type, and refuses one that doesn't (#778). */
#[RunTestsInSeparateProcesses]
final class TypedKeywordTest extends UnitTestCase {
    public function testValuesThatFitAreKept(): void {
        self::load('helpers/content.php');

        foreach ([['12', 'int4'], ['-0', 'int2'], ['+7', 'int8'], ['32767', 'int2'], ['-2147483647', 'int4'], ['0002147483647', 'int4'],
                  ['9223372036854775807', 'int8'], ['1', 'bool'], ['0', 'bool'],
                  ['abc', 'varchar'], ['-0)OR(1=1)#', 'text'], ['abc', ''], ['', ''], ['', 'varchar']] as [$value, $type])
            $this->assertSame($value, typed_keyword($value, $type), "$value as $type");

        foreach (['true' => '1', 'yes' => '1', 'on' => '1', 'false' => '0', 'no' => '0', 'off' => '0'] as $value => $bool)
            $this->assertSame($bool, typed_keyword($value, 'bool'), "$value as bool");

        $this->assertSame('2020-01-02 03:04:05', typed_keyword('2020-01-02 03:04:05', 'timestamp'));
        $this->assertSame('2020-01-02 00:00:00', typed_keyword('2020-01-02', 'timestamp'));
    }

    public function testValuesThatDontFitAreRefused(): void {
        self::load('helpers/content.php');

        foreach ([['abc', 'int4'], ['1.5', 'int4'], ['1e3', 'int8'], ['-0)OR(1=1)#', 'int2'], ['32768', 'int2'], ['2147483648', 'int4'],
                  ['99999999999', 'int4'], ['9223372036854775808', 'int8'], ['', 'int4'], ['abc', 'bool'], ['2', 'bool'], ['', 'bool'], ["\t", 'bool'],
                  ['abc', 'timestamp'], ['-0)OR(1=1)#', 'date'], ['2026', 'timestamp'], ['', 'timestamp'],
                  ['2026-01-01 +300000 years', 'timestamp'], ['0000-01-01', 'date']] as [$value, $type])
            $this->assertNull(typed_keyword($value, $type), "$value as $type");
    }
}
