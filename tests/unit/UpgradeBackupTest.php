<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * When upgrade.php can't put a table's rows back, it saves them in a PHP file
 * under includes/ that only says "Access denied." when it's opened, and tells
 * the owner where it is.
 */
#[RunTestsInSeparateProcesses]
final class UpgradeBackupTest extends UnitTestCase {
    private const ROWS = [['id' => '1', 'login' => 'admin', 'password' => '2ab96390c7dbe3439de74d0c9b0b1767', 'email' => 'admin@example.test'],
                          ['id' => '2', 'login' => '<?php echo "ran"; ?>', 'password' => "?>\n<?php echo 'ran';", 'email' => '']];

    public static function setUpBeforeClass(): void {}

    protected function setUp(): void {
        define('MAIN_DIR', sys_get_temp_dir().'/chyrp-backup-'.bin2hex(random_bytes(6)));
        define('INCLUDES_DIR', MAIN_DIR.'/includes');
        mkdir(INCLUDES_DIR, 0777, true);
        require_once __DIR__.'/../src/upgrade_stubs.php';
        require_once self::ROOT.'/includes/helpers.php';

        $this->assertSame(1, preg_match('/^    function save_backup\(.+?^    \}$/ms', file_get_contents(self::ROOT.'/upgrade.php'), $function));
        eval($function[0]);
    }

    protected function tearDown(): void {
        exec('rm -rf '.escapeshellarg(MAIN_DIR));
    }

    private function save(): string {
        ob_start();
        $this->assertTrue(\save_backup('users', self::ROWS));
        return ob_get_clean();
    }

    public function testTheRowsAreKeptWhereVisitorsCantReadThem(): void {
        $output = $this->save();

        $files = glob(INCLUDES_DIR.'/backup-users-*.php');
        $this->assertCount(1, $files);
        $this->assertSame([MAIN_DIR.'/includes'], glob(MAIN_DIR.'/*'));
        $this->assertStringContainsString('includes/'.basename($files[0]), $output);
        $this->assertStringContainsString('Delete that file', $output);

        exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg($files[0]), $opened);
        $this->assertSame(['Access denied.'], $opened);

        [, $saved] = explode("__halt_compiler();\n", file_get_contents($files[0]), 2);
        $this->assertSame(self::ROWS, eval("return $saved;"));
    }

    public function testEachBackupHasItsOwnRandomName(): void {
        $this->save();
        $this->save();

        $files = glob(INCLUDES_DIR.'/backup-users-*.php');
        $this->assertCount(2, $files);
        foreach ($files as $file)
            $this->assertMatchesRegularExpression('/^backup-users-[0-9a-z]{16}\.php$/', basename($file));
    }

    public function testTheWebRootIsUsedOnlyIfIncludesIsReadOnly(): void {
        chmod(INCLUDES_DIR, 0555);
        try {
            $output = $this->save();
        } finally {
            chmod(INCLUDES_DIR, 0755);
        }

        $files = glob(MAIN_DIR.'/backup-users-*.php');
        $this->assertCount(1, $files);
        $this->assertStringContainsString(' '.basename($files[0]).',', $output);
        exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg($files[0]), $opened);
        $this->assertSame(['Access denied.'], $opened);
    }

    public function testNoTextFilesInTheWebRoot(): void {
        $this->assertDoesNotMatchRegularExpression('/file_put_contents\([^;]*\.bak\.txt/', file_get_contents(self::ROOT.'/upgrade.php'));
    }
}
