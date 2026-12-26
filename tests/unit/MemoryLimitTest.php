<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/** raise_memory_limit() raises a limit that is lower, and never lowers one. Each check runs in a PHP of its own. */
final class MemoryLimitTest extends UnitTestCase {
    public static function limits(): array {
        return [['128M', '128M'], ['-1', '-1'], ['16M', '20M'], ['16777216', '20M'], ['134217728', '134217728'],
                ['20M', '20M'], ['1G', '1G'], ['16384K', '20M']];
    }

    #[DataProvider('limits')]
    public function testTheLimitIsNeverLowered(string $limit, string $expected): void {
        $code = 'require '.var_export(self::ROOT.'/includes/helpers/uploads.php', true).';'
               .'raise_memory_limit("20M"); echo ini_get("memory_limit");';
        $this->assertSame($expected, shell_exec(escapeshellarg(PHP_BINARY).' -d memory_limit='.$limit.' -r '.escapeshellarg($code)));
    }

    public function testImportsAndThumbnailsOnlyRaiseTheLimit(): void {
        foreach (['includes/controller/admin/Import.php' => 4, 'includes/thumb.php' => 1] as $file => $count) {
            $code = file_get_contents(self::ROOT.'/'.$file);
            $this->assertSame($count, substr_count($code, 'raise_memory_limit('), $file);
            $this->assertStringNotContainsString('memory_limit"', $code, $file);
            $this->assertStringNotContainsString("'memory_limit'", $code, $file);
        }
    }
}
