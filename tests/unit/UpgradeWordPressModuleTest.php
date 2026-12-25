<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * upgrade.php disables the Wordpress Post Types Importer module, whose work
 * the WordPress importer does now, and deletes its folder. Other modules
 * stay as they were (#842).
 */
#[RunTestsInSeparateProcesses]
final class UpgradeWordPressModuleTest extends UnitTestCase {
    public static function setUpBeforeClass(): void {}

    protected function setUp(): void {
        define('MAIN_DIR', sys_get_temp_dir().'/chyrp-wpmodule-'.bin2hex(random_bytes(6)));
        define('INCLUDES_DIR', MAIN_DIR.'/includes');
        mkdir(MAIN_DIR.'/modules/wordpresstypeimport', 0777, true);
        file_put_contents(MAIN_DIR.'/modules/wordpresstypeimport/wordpresstypeimport.php', '<?php');
        require_once __DIR__.'/../src/upgrade_stubs.php';
        require_once self::ROOT.'/includes/helpers.php';

        $this->assertSame(1, preg_match('/^    function remove_wordpresstypeimport\(\) \{.+?^    \}$/ms', file_get_contents(self::ROOT.'/upgrade.php'), $function));
        eval($function[0]);
    }

    protected function tearDown(): void {
        exec('rm -rf '.escapeshellarg(MAIN_DIR));
    }

    private function upgrade(array $modules): string {
        \Config::current()->enabled_modules = $modules;
        ob_start();
        \remove_wordpresstypeimport();
        return ob_get_clean();
    }

    public function testAnEnabledModuleIsDisabledAndDeleted(): void {
        $output = $this->upgrade(['comments', 'wordpresstypeimport', 'tags']);

        $this->assertSame(['comments', 'tags'], \Config::get('enabled_modules'));
        $this->assertDirectoryDoesNotExist(MAIN_DIR.'/modules/wordpresstypeimport');
        $this->assertSame("Disabling the Wordpress Post Types Importer module... done\n".
                          "Deleting the <code>modules/wordpresstypeimport</code> folder... done\n", $output);
        $this->assertStringNotContainsString('failed', $output);
    }

    public function testADisabledModuleIsOnlyDeleted(): void {
        $output = $this->upgrade(['comments']);

        $this->assertSame(['comments'], \Config::get('enabled_modules'));
        $this->assertDirectoryDoesNotExist(MAIN_DIR.'/modules/wordpresstypeimport');
        $this->assertSame("Deleting the <code>modules/wordpresstypeimport</code> folder... done\n", $output);
    }

    public function testASiteWithoutTheModuleHearsNothing(): void {
        exec('rm -rf '.escapeshellarg(MAIN_DIR.'/modules/wordpresstypeimport'));

        $this->assertSame('', $this->upgrade(['comments', 'tags']));
        $this->assertSame(['comments', 'tags'], \Config::get('enabled_modules'));
        $this->assertSame('', $this->upgrade([]), 'Running the upgrader again changes nothing.');
    }
}
