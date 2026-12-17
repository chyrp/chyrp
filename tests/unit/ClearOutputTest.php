<?php

namespace Chyrp\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** clear_output() removes what a page wrote before it turned out not to exist, whatever buffers are open (#661). */
final class ClearOutputTest extends TestCase {
    public static function buffers(): array {
        return [[0, 0], [0, 1], [0, 3], [4096, 0], [4096, 2]];
    }

    #[DataProvider('buffers')]
    public function testOnlyTheNewOutputIsLeft(int $output_buffering, int $buffers): void {
        $code = 'define("USE_ZLIB", false); require '.var_export(realpath(__DIR__.'/../../includes/helpers/errors.php'), true).';'.
                str_repeat('ob_start(); echo "half a page";', $buffers).
                'clear_output(); echo "new page ", ob_get_level();';
        exec(escapeshellarg(PHP_BINARY)." -d output_buffering=$output_buffering -r ".escapeshellarg($code), $lines, $status);

        $this->assertSame(0, $status);
        $this->assertSame(['new page 1'], $lines);
    }
}
