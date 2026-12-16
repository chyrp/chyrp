<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** Route: the query string isn't part of the path, except in addresses without one, such as /?action=view. */
#[RunTestsInSeparateProcesses]
final class RouteQueryTest extends UnitTestCase {
    protected function setUp(): void {
        require_once __DIR__.'/../src/route_stubs.php';
        self::load('class/Route.php');
    }

    private function route(string $site, string $address, ?string $base = null): \Route {
        \Config::current()->url = $site;
        $_SERVER['REQUEST_URI'] = $address;
        parse_str((string) parse_url('http://localhost'.$address, PHP_URL_QUERY), $_GET);

        $controller = isset($base) ? new \RouteTestBaseController() : new \RouteTestController() ;
        return \Route::current($controller);
    }

    public static function addresses(): array {
        return array(array('/about/?fbclid=abc', array('about'), '/about/'),
                     array('/about?fbclid=abc', array('about'), '/about'),
                     array('/parent/child/?a=1&b=2', array('parent', 'child'), '/parent/child/'),
                     array('/feed/?c=1', array('feed'), '/feed/'),
                     array('/search/?query=a/b', array('search'), '/search/'),
                     array('/search/what%3F/', array('search', 'what?'), '/search/what%3F/'),
                     array('/tag/php/page/2?a=/page/7', array('tag', 'php', 'page', '2'), '/tag/php/page/2'),
                     array('/about/', array('about'), '/about/'),
                     array('/', array(''), '/'),
                     array('/?action=view&id=1', array('?action=view&id=1'), '/?action=view&id=1'),
                     array('/?fbclid=abc', array('?fbclid=abc'), '/?fbclid=abc'),
                     array('/index.php?action=view&id=1', array('index.php?action=view&id=1'), '/index.php?action=view&id=1'));
    }

    #[DataProvider('addresses')]
    public function testSiteAtTheRoot(string $address, array $arg, string $request): void {
        $route = $this->route('http://localhost', $address);
        $this->assertSame($arg, $route->arg);
        $this->assertSame($request, $route->request);
    }

    #[DataProvider('addresses')]
    public function testSiteInASubfolder(string $address, array $arg, string $request): void {
        $this->assertSame($arg, $this->route('http://localhost/blog', '/blog'.$address)->arg);
    }

    public function testControllerWithABase(): void {
        $this->assertSame(array('topics', 'open'), $this->route('http://localhost', '/forum/topics/open/?a=1', 'forum')->arg);
    }

    public function testControllerWithABaseAndAnAction(): void {
        $this->assertSame(array('?action=topics'), $this->route('http://localhost', '/forum/?action=topics', 'forum')->arg);
    }

    public function testTheActionIsGuessedFromThePath(): void {
        $this->assertSame('about', $this->route('http://localhost', '/about?fbclid=abc')->action);
    }
}
