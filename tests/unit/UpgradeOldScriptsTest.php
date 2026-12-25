<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** upgrade.php deletes the scripts PHP used to write, if they are as Chyrp shipped them (#865). */
#[RunTestsInSeparateProcesses]
final class UpgradeOldScriptsTest extends UnitTestCase {
    private const SHIPPED = "<?php\n    # As shipped.\n";

    protected function setUp(): void {
        require_once __DIR__.'/../src/upgrade_stubs.php';
        self::load('helpers/i18n.php');
        define('MAIN_DIR', sys_get_temp_dir().'/chyrp-scripts-'.bin2hex(random_bytes(6)));
        mkdir(MAIN_DIR.'/modules/test', 0777, true);

        $this->assertSame(1, preg_match('/^    function remove_old_scripts\(.+?^    \}$/ms', file_get_contents(self::ROOT.'/upgrade.php'), $function));
        eval($function[0]);
    }

    protected function tearDown(): void {
        @unlink(MAIN_DIR.'/modules/test/javascript.php');
        @unlink(MAIN_DIR.'/modules/test/theme.js.php');
        rmdir(MAIN_DIR.'/modules/test');
        rmdir(MAIN_DIR.'/modules');
        rmdir(MAIN_DIR);
    }

    private function upgrade(): string {
        ob_start();
        \remove_old_scripts(['modules/test/javascript.php' => [hash('sha256', 'another copy'), hash('sha256', self::SHIPPED)],
                             'modules/test/theme.js.php'   => [hash('sha256', self::SHIPPED)]]);
        return ob_get_clean();
    }

    public function testAShippedCopyIsDeleted(): void {
        file_put_contents(MAIN_DIR.'/modules/test/javascript.php', self::SHIPPED);
        $this->assertSame("Deleting <code>modules/test/javascript.php</code>, which Chyrp no longer uses... done\n", $this->upgrade());
        $this->assertFileDoesNotExist(MAIN_DIR.'/modules/test/javascript.php');
        $this->assertSame('', $this->upgrade());
    }

    public function testAChangedCopyStaysWithANote(): void {
        file_put_contents(MAIN_DIR.'/modules/test/javascript.php', self::SHIPPED.'# Mine.');
        $this->assertStringContainsString('<code>modules/test/javascript.php</code> has been changed, so it stays.', $this->upgrade());
        $this->assertFileExists(MAIN_DIR.'/modules/test/javascript.php');
    }

    public function testAChangedThemeScriptSaysWhereItsChangesGo(): void {
        file_put_contents(MAIN_DIR.'/modules/test/theme.js.php', self::SHIPPED.'# Mine.');
        $this->assertSame('<span class="boo"><code>modules/test/theme.js.php</code> has been changed, so it stays, but its changes no longer run: '.
                          "move them into <code>modules/test/theme.js</code>, then delete it.</span>\n", $this->upgrade());
        $this->assertFileExists(MAIN_DIR.'/modules/test/theme.js.php');
    }

    public function testChyrpNoLongerShipsTheFilesItDeletes(): void {
        $this->assertSame(1, preg_match('/^    function remove_old_scripts\(.+?^    \}$/ms', file_get_contents(self::ROOT.'/upgrade.php'), $function));
        preg_match_all("~'([a-z0-9_/.]+\.php)' => array\(((?:\s*'[0-9a-f]{64}',?)+)\)~", $function[0], $files, PREG_SET_ORDER);
        $this->assertNotEmpty($files);
        foreach ($files as [, $file]) {
            $this->assertFileDoesNotExist(self::ROOT.'/'.$file);
            $this->assertFileExists(self::ROOT.'/'.preg_replace('/(\.js)?\.php$/', '.js', $file), "$file has no static file beside it.");
        }
    }
}
