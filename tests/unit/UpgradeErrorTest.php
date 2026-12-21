<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** When a task fails, upgrade.php shows the database's message, without the stack trace and the server's paths. */
#[RunTestsInSeparateProcesses]
final class UpgradeErrorTest extends UnitTestCase {
    protected function setUp(): void {
        eval('class SQL { public $error = ""; public static function current() { static $sql; return $sql ??= new self; } }');
        $this->assertSame(1, preg_match('/^    function test\(.+?^    \}$/ms', file_get_contents(self::ROOT.'/upgrade.php'), $function));
        eval($function[0]);
    }

    private static function failed(): \Exception {
        try {
            throw new \Exception("Unknown column 'legacy_flag' in 'INSERT INTO' <b>");
        } catch (\Exception $error) {
            return $error;
        }
    }

    public function testOnlyTheMessageIsShown(): void {
        \SQL::current()->error = self::failed();
        $shown = \test(false, 'Try again.');

        $this->assertStringContainsString("Try again.\nUnknown column 'legacy_flag' in 'INSERT INTO' &lt;b&gt;\n", $shown);
        $this->assertStringNotContainsString('Stack trace', $shown);
        $this->assertStringNotContainsString(__FILE__, $shown);
        $this->assertStringNotContainsString(dirname(__DIR__, 2), $shown);
        $this->assertSame('', \SQL::current()->error);
    }

    public function testATextErrorIsShownAsItIs(): void {
        \SQL::current()->error = 'Connection refused';

        $this->assertStringContainsString("\nConnection refused\n", \test(false));
    }

    public function testNothingIsAddedOnSuccess(): void {
        \SQL::current()->error = self::failed();

        $this->assertSame(' <span class="yay">success!</span>'."\n", \test(true));
    }
}
