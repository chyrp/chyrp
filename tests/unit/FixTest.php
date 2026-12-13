<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;

/** fix() and unfix(): unfix() reverses fix(). */
final class FixTest extends UnitTestCase {
    public function testUnfixReversesFix(): void {
        foreach (['plain', 'Tom & Jerry', '<b>"quoted" and \'single\'</b>', 'ünïcödé — “dashes”', ''] as $string) {
            $this->assertSame($string, unfix(fix($string)), "fix() then unfix() changed \"$string\".");
            $this->assertSame($string, unfix(fix($string, true)), "fix(…, true) then unfix() changed \"$string\".");
        }
    }

    public function testUnfixTakesXmlValues(): void {
        $this->assertSame('Ann & "Bob"', unfix(simplexml_load_string('<name>Ann &amp;amp; &amp;quot;Bob&amp;quot;</name>')));
    }
}
