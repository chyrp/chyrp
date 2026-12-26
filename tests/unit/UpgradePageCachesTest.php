<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** upgrade.php removes the pages Cacher kept, which may link scripts that are gone (#865). */
#[RunTestsInSeparateProcesses]
final class UpgradePageCachesTest extends UnitTestCase {
    private string $caches;

    protected function setUp(): void {
        require_once __DIR__.'/../src/upgrade_stubs.php';
        self::load('helpers/i18n.php');
        $this->caches = sys_get_temp_dir().'/chyrp-caches-'.bin2hex(random_bytes(6));
        mkdir($this->caches.'/guest', 0777, true);
        mkdir($this->caches.'/admin');

        $this->assertSame(1, preg_match('/^    function clear_page_caches\(.+?^    \}$/ms', file_get_contents(self::ROOT.'/upgrade.php'), $function));
        eval($function[0]);
    }

    protected function tearDown(): void {
        foreach (array_merge(glob($this->caches.'/*/*'), glob($this->caches.'/*')) as $path)
            is_dir($path) ? rmdir($path) : unlink($path);

        rmdir($this->caches);
    }

    private function upgrade(bool $memcached = false): string {
        ob_start();
        \clear_page_caches($this->caches, $memcached);
        return ob_get_clean();
    }

    public function testKeptPagesAreRemovedAndNothingElse(): void {
        file_put_contents($this->caches.'/guest/'.md5('/').'.html', '<script src="javascript.php"></script>');
        file_put_contents($this->caches.'/admin/'.md5('/blog/').'.html', 'Kept for a user.');
        file_put_contents($this->caches.'/page.cache', 'A compiled template.');
        file_put_contents($this->caches.'/markup_comment', 'Marked up once.');

        $this->assertSame("Clearing the page cache... done\n", $this->upgrade());
        $this->assertSame([], glob($this->caches.'/*/*.html'));
        $this->assertFileExists($this->caches.'/page.cache');
        $this->assertFileExists($this->caches.'/markup_comment');
        $this->assertSame('', $this->upgrade());
    }

    public function testMemcachedPagesAreLeftToClearCache(): void {
        $this->assertSame('<span class="boo">Cacher keeps its pages in Memcached: clear them with Clear Cache on its settings page.</span>'."\n", $this->upgrade(true));
    }

    public function testMemcachedIsReadFromTheSettings(): void {
        \Config::current()->enabled_modules = ['cacher'];
        \Config::current()->cache_memcached_hosts = ['', ' ', ['127.0.0.1'], null];
        ob_start();
        \clear_page_caches($this->caches);
        $this->assertSame('', ob_get_clean());

        \Config::current()->cache_memcached_hosts = ['127.0.0.1:11211'];
        ob_start();
        \clear_page_caches($this->caches);
        $this->assertStringContainsString('Memcached', ob_get_clean());
    }
}
