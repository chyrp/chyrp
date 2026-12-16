<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** upgrade.php changes the theme from Firecrest, which Chyrp no longer has, to Stardust (#653). */
#[RunTestsInSeparateProcesses]
final class UpgradeThemeTest extends UnitTestCase {
    protected function setUp(): void {
        require_once __DIR__.'/../src/upgrade_stubs.php';
        self::load('helpers/i18n.php');
        define('THEMES_DIR', sys_get_temp_dir().'/chyrp-themes-'.bin2hex(random_bytes(6)));
        mkdir(THEMES_DIR.'/firecrest', 0777, true);

        $this->assertSame(1, preg_match('/^    function theme_firecrest_to_stardust\(\) \{.+?^    \}$/ms', file_get_contents(self::ROOT.'/upgrade.php'), $function));
        eval($function[0]);
    }

    protected function tearDown(): void {
        @unlink(THEMES_DIR.'/firecrest/info.yaml');
        rmdir(THEMES_DIR.'/firecrest');
        rmdir(THEMES_DIR);
    }

    private function upgrade(string $theme): array {
        \Config::current()->theme = $theme;
        ob_start();
        \theme_firecrest_to_stardust();
        return [ob_get_clean(), \Config::get('theme')];
    }

    public function testFirecrestIsReplacedOnce(): void {
        $this->assertSame(["Changing the theme from Firecrest to Stardust... done\n", 'stardust'], $this->upgrade('firecrest'));
        $this->assertSame(['', 'stardust'], $this->upgrade('stardust'));
    }

    public function testFirecrestStaysIfItIsThere(): void {
        touch(THEMES_DIR.'/firecrest/info.yaml');
        $this->assertSame(['', 'firecrest'], $this->upgrade('firecrest'));
    }

    public function testOtherThemesStay(): void {
        $this->assertSame(['', 'mine'], $this->upgrade('mine'));
    }
}
