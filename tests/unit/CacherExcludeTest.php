<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** Cacher's "Exclude URLs": paths and full addresses, with http:// or https://. */
#[RunTestsInSeparateProcesses]
final class CacherExcludeTest extends UnitTestCase {
    protected function setUp(): void {
        require_once __DIR__.'/../src/sitemap_stubs.php';
        eval('class Modules {}');
        $level = error_reporting(E_ALL & ~E_DEPRECATED);
        require_once self::ROOT.'/modules/cacher/cacher.php';
        error_reporting($level);
    }

    private function exclude(array $list): void {
        \Config::current()->cache_exclude = $list;
    }

    public function testPathsAndFullAddresses(): void {
        $site = 'https://blog.example.test';
        $lists = [
            '/?action=archive', '?action=archive', ' /?action=archive', "$site/?action=archive",
            'http://blog.example.test/?action=archive', "$site/$site/?action=archive", "$site/$site/$site/?action=archive",
        ];
        foreach ($lists as $exclude) {
            $this->exclude(['/other', $exclude]);
            $this->assertTrue(\Cacher::excluded("$site/?action=archive"), "\"$exclude\" doesn't leave the page out.");
            $this->assertFalse(\Cacher::excluded("$site/?action=archives"));
            $this->assertFalse(\Cacher::excluded("$site/"));
        }
    }

    public function testAnEmptyListLeavesNothingOut(): void {
        foreach ([[], ['']] as $list) {
            $this->exclude($list);
            $this->assertFalse(\Cacher::excluded('https://blog.example.test/'));
        }
    }

    public function testTheSettingIsKeptAsTyped(): void {
        $this->exclude(['/?action=archive']);
        \Cacher::excluded('https://blog.example.test/');
        $this->assertSame(['/?action=archive'], \Config::current()->cache_exclude);
    }
}
