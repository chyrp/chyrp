<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** asset_url() adds the modification time to the addresses of this site's own files, and only to them. */
#[RunTestsInSeparateProcesses]
final class AssetUrlTest extends UnitTestCase {
    private const FILES = ['themes/test/stylesheets/screen.css', 'themes/test/js/theme.js', 'themes/test/a b.css', 'modules/likes/style.css',
                           'modules/likes/javascript.php', 'includes/lib/jquery.js', 'includes/lib/gz.php', 'includes/config.yaml',
                           'includes/javascript.js'];
    private string $dir;

    protected function setUp(): void {
        require_once __DIR__.'/../src/sitemap_stubs.php';
        $this->dir = sys_get_temp_dir().'/chyrp-test-'.bin2hex(random_bytes(4));
        define('MAIN_DIR', $this->dir.'/blog');
        foreach ([...array_map(fn ($file) => "blog/$file", self::FILES), 'outside.css'] as $index => $file) {
            @mkdir(dirname("$this->dir/$file"), recursive: true);
            touch("$this->dir/$file", 1700000000 + $index);
        }
    }

    protected function tearDown(): void {
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->dir, \FilesystemIterator::SKIP_DOTS),
                                                \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($files as $file)
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        rmdir($this->dir);
    }

    public static function addresses(): array {
        return [
            'theme' => ['/themes/test/stylesheets/screen.css', '?v=1700000000'],
            'encoded name' => ['/themes/test/a%20b.css', '?v=1700000002'],
            'module' => ['/modules/likes/style.css', '?v=1700000003'],
            'module with a query' => ['/modules/likes/style.css?a=1&amp;b=2', '&amp;v=1700000003'],
            'PHP script' => ['/modules/likes/javascript.php', '?v=1700000004'],
            'core script' => ['/includes/javascript.js', '?v=1700000008'],
            'library' => ['/includes/lib/gz.php?file=jquery.js', '&amp;v=1700000005'],
            'theme script' => ['/includes/lib/gz.php?file=/themes/test/js/theme.js', '&amp;v=1700000001'],
            'own version' => ['/modules/likes/style.css?v=3', ''],
            'missing' => ['/modules/likes/missing.css', ''],
            'missing library' => ['/includes/lib/gz.php?file=missing.js', ''],
            'folder' => ['/modules/likes/', ''],
            'other type' => ['/includes/config.yaml', ''],
            'above the site' => ['/../outside.css', ''],
            'above the site, encoded' => ['/themes/%2e%2e/%2E%2E/outside.css', ''],
            'above the site, through gz.php' => ['/includes/lib/gz.php?file=/../outside.css', ''],
            'list of files' => ['/includes/lib/gz.php?file[]=jquery.js', '&amp;v=1700000006'],
            'null byte' => ['/modules/likes/style.css%00.css', ''],
            'fragment' => ['/modules/likes/style.css#a', ''],
        ];
    }

    #[DataProvider('addresses')]
    public function testFilesOfThisSite(string $path, string $added): void {
        foreach (['https://example.test', 'https://example.test/blog', 'https://example.test/blog/'] as $site) {
            \Config::current()->chyrp_url = $site;
            $url = rtrim($site, '/').$path;
            $this->assertSame($url.$added, asset_url($url));
        }
    }

    public function testOtherAddressesStayAsTheyAre(): void {
        \Config::current()->chyrp_url = 'https://example.test/blog';
        foreach (['https://cdn.example.org/modules/likes/style.css', 'https://example.test/modules/likes/style.css',
                  'https://example.test/blog2/modules/likes/style.css', '//example.test/blog/modules/likes/style.css',
                  '/modules/likes/style.css', 'modules/likes/style.css', ''] as $url)
            $this->assertSame($url, asset_url($url));
    }
}
