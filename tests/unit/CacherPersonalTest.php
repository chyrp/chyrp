<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** Cacher keeps the pages of guests, but not of logged-in users or guests who commented, who may see comments awaiting moderation. */
#[RunTestsInSeparateProcesses]
final class CacherPersonalTest extends UnitTestCase {
    protected function setUp(): void {
        require_once __DIR__.'/../src/sitemap_stubs.php';
        eval('#[\AllowDynamicProperties] class Modules {}
              class MainController {}
              class Flash { static function exists() { return false; } }
              class Visitor {
                  public $id = 0;
                  static function current() { static $visitor; return $visitor = $visitor ?: new self; }
              }');
        $_SERVER['HTTP_HOST'] = 'blog.example.test';
        $_SERVER['REQUEST_URI'] = '/';
        $_SERVER['SERVER_PORT'] = 80;
        $level = error_reporting(E_ALL & ~E_DEPRECATED);
        require_once self::ROOT.'/modules/cacher/cacher.php';
        error_reporting($level);
        \Config::current()->cache_exclude = [];
    }

    private function stored(bool $logged_in, array $session): bool {
        \Visitor::current()->id = (int) $logged_in;
        $_SESSION = $session;

        $store = new class {
            public bool $stored = false;
            public function url_available() { return false; }
            public function set($contents) { $this->stored = true; }
        };
        $cacher = (new \ReflectionClass('Cacher'))->newInstanceWithoutConstructor();
        $cacher->cacher = $store;
        $cacher->cancelled = false;
        $cacher->end((object) ['controller' => new \MainController]);
        return $store->stored;
    }

    public function testOnlyPagesWithoutPersonalContentAreStored(): void {
        $this->assertTrue($this->stored(false, []), "A guest's page wasn't cached.");
        $this->assertTrue($this->stored(false, ['comments' => []]), "The page of a guest without comments wasn't cached.");
        $this->assertFalse($this->stored(false, ['comments' => [5]]), 'The page of a guest who commented was cached.');
        $this->assertFalse($this->stored(true, []), "A logged-in user's page was cached.");
    }

    public function testFeedsKeepTheirType(): void {
        $feed = ['Content-Type: application/atom+xml; charset=UTF-8'];
        $this->assertSame($feed, \Cacher::headers("<?xml version=\"1.0\" encoding=\"utf-8\"?>\r<feed xmlns=\"http://www.w3.org/2005/Atom\">"));
        $this->assertSame([], \Cacher::headers('<!DOCTYPE html><html><body><p>A page about &lt;feed> and <feed>.</p></body></html>'));

        foreach (['filecacher', 'memcacher'] as $file)
            $this->assertStringContainsString('Cacher::headers(', file_get_contents(self::ROOT."/modules/cacher/$file.php"));
    }

    public function testCachedPagesAreNotServedToGuestsWhoCommented(): void {
        $_SESSION = ['comments' => [5]];
        $cacher = (new \ReflectionClass('Cacher'))->newInstanceWithoutConstructor();
        $cacher->cancelled = false;
        $cacher->cacher = new class {
            public function url_available() { return true; }
            public function get($route) { throw new \LogicException('The cached page was served.'); }
        };
        $cacher->route_init((object) ['controller' => new \MainController]);

        $_SESSION = [];
        $this->expectExceptionMessage('The cached page was served.');
        $cacher->route_init((object) ['controller' => new \MainController]);
    }

    public function testAFailureToStoreAPageIsOnlyLogged(): void {
        \Config::current()->cache_expire = 60;
        $cacher = (new \ReflectionClass(\MemCacher::class))->newInstanceWithoutConstructor();
        $cacher->user_url_key = 'marker';
        $cacher->memcache = new class { public function set(): bool { return false; } };

        $log = ini_set('error_log', '/dev/null');
        $cacher->set('A page');
        ini_set('error_log', (string) $log);
        $this->expectOutputString('');
    }

    public function testPagesAreKeptWithoutAnExpiryWhenItIsEmpty(): void {
        \Config::current()->cache_expire = '';
        $cacher = (new \ReflectionClass(\MemCacher::class))->newInstanceWithoutConstructor();
        $cacher->user_url_key = 'marker';
        $cacher->memcache = new class {
            public ?int $expire = null;
            public function set(string $key, $value, int $flag, int $expire): bool { $this->expire = $expire; return true; }
        };

        $cacher->set('A page');
        $this->assertSame(0, $cacher->memcache->expire);
    }
}
