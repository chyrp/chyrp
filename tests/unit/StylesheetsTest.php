<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** Theme::stylesheets(): the modules' stylesheets come first, then the theme's own. */
#[RunTestsInSeparateProcesses]
final class StylesheetsTest extends UnitTestCase {
    private string $dir;

    protected function setUp(): void {
        require_once __DIR__.'/../src/sitemap_stubs.php';
        $level = error_reporting(E_ALL & ~E_DEPRECATED);
        self::load('class/Theme.php');
        error_reporting($level);

        $this->dir = sys_get_temp_dir().'/chyrp-test-'.bin2hex(random_bytes(4));
        mkdir($this->dir);
        define('MAIN_DIR', $this->dir);
        define('THEME_DIR', $this->dir);
        define('THEME_URL', 'https://blog.example.test/themes/test');
        \Config::current()->chyrp_url = 'https://blog.example.test';
    }

    protected function tearDown(): void {
        if (file_exists($this->dir.'/style.css'))
            unlink($this->dir.'/style.css');
        rmdir($this->dir);
    }

    /** @return string[] */
    private function addresses(array $modules): array {
        \Trigger::current()->filters['stylesheets'] = fn($list) => $modules;
        $theme = (new \ReflectionClass(\Theme::class))->newInstanceWithoutConstructor();
        preg_match_all('~<link [^>]*href="([^"]*)"~', $theme->stylesheets(), $matches);
        return $matches[1];
    }

    public function testAStyleCssKeepsTheModulesStylesheets(): void {
        touch($this->dir.'/style.css');
        $style = 'https://blog.example.test/themes/test/style.css';
        $this->assertSame(['a.css', 'b.css', $style], $this->addresses(['a.css', 'b.css']));
        $this->assertSame([$style], $this->addresses([]));
    }

    public function testWithoutAStyleCss(): void {
        $this->assertSame(['a.css'], $this->addresses(['a.css']));
        $this->assertSame([], $this->addresses([]));
    }
}
