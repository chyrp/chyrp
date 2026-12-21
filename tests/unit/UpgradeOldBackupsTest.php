<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** upgrade.php tells the owner about table backups that older upgraders left in the site's folder. */
#[RunTestsInSeparateProcesses]
final class UpgradeOldBackupsTest extends UnitTestCase {
    protected function setUp(): void {
        define('MAIN_DIR', sys_get_temp_dir().'/chyrp-old-backups-'.bin2hex(random_bytes(6)));
        mkdir(MAIN_DIR);

        $this->assertSame(1, preg_match('/^    function warn_old_backups\(.+?^    \}$/ms', file_get_contents(self::ROOT.'/upgrade.php'), $function));
        eval($function[0]);
    }

    protected function tearDown(): void {
        exec('rm -rf '.escapeshellarg(MAIN_DIR));
    }

    private static function warnings(): string {
        ob_start();
        \warn_old_backups();
        return ob_get_clean();
    }

    public function testEachLeftoverIsNamed(): void {
        file_put_contents(MAIN_DIR.'/_users.bak.txt', 'array ()');
        file_put_contents(MAIN_DIR.'/_posts.bak.txt', 'array ()');

        $warnings = self::warnings();
        $this->assertStringContainsString('_users.bak.txt, left by an earlier upgrade, can be opened by anyone.', $warnings);
        $this->assertStringContainsString('_posts.bak.txt, left by an earlier upgrade, can be opened by anyone.', $warnings);
        $this->assertStringContainsString('delete it from the server', $warnings);
        $this->assertFileExists(MAIN_DIR.'/_users.bak.txt');
    }

    public function testNothingIsSaidWithoutThem(): void {
        $this->assertSame('', self::warnings());
    }
}
