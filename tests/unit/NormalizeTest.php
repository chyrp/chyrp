<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** normalize() turns any whitespace into single spaces. */
#[RunTestsInSeparateProcesses]
final class NormalizeTest extends UnitTestCase {
    public function testWhitespaceBecomesOneSpace(): void {
        self::load('helpers/text.php');

        foreach (["one\ntwo", "one\r\ntwo", "one\n\ntwo", "one\n\n\n\ntwo", "one\r\n\r\n\r\ntwo", "one \ntwo", "one\n two",
                  "one \n\n two", "one\t \ttwo", "\n one two \r\n"] as $text)
            $this->assertSame('one two', normalize($text), json_encode($text));

        $this->assertSame('', normalize(" \n "));
        $this->assertSame('à la', normalize("à\nla"));
    }
}
