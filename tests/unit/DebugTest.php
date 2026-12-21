<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/** DEBUG is off unless a developer switches it on with CHYRP_DEBUG or defines it before common.php. */
final class DebugTest extends UnitTestCase {
    /** The value of DEBUG once includes/common.php has run, in its own PHP process with the given environment. */
    private function debug(?string $env, string $before = ''): mixed {
        $code = $before.'$_SERVER["SCRIPT_NAME"] = "/index.php"; '.
                'register_shutdown_function(function() { while (ob_get_level()) ob_end_clean(); echo "\nDEBUG=", json_encode(DEBUG); }); '.
                'require "'.addslashes(self::ROOT).'/includes/common.php";';
        $command = ($env === null ? 'env -u CHYRP_DEBUG ' : 'env CHYRP_DEBUG='.escapeshellarg($env).' ').
                   escapeshellarg(PHP_BINARY).' -d error_reporting=0 -r '.escapeshellarg($code).' 2>&1';
        exec($command, $out);
        $line = preg_grep('/^DEBUG=/', $out);
        $this->assertCount(1, $line, implode("\n", $out));
        return json_decode(substr(reset($line), 6));
    }

    public function testOffByDefault(): void {
        $this->assertFalse($this->debug(null));
        $this->assertFalse($this->debug(''));
    }

    public static function values(): array {
        return array('1'     => array('1', true),
                     'true'  => array('true', true),
                     'on'    => array('on', true),
                     '0'     => array('0', false),
                     'false' => array('false', false),
                     'other' => array('yes please', false));
    }

    #[DataProvider('values')]
    public function testEnvironmentVariable(string $env, bool $debug): void {
        $this->assertSame($debug, $this->debug($env));
    }

    public function testConstantDefinedBeforeIsKept(): void {
        $this->assertTrue($this->debug(null, 'define("DEBUG", true); '));
        $this->assertFalse($this->debug('1', 'define("DEBUG", false); '));
    }
}
