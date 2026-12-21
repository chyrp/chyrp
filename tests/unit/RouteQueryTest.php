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
                     array('/?', array(''), '/'),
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

    public static function refusedAddresses(): array {
        return array(array('/forum/topics/open/?a=1', array('forum', 'topics', 'open'), '/forum/topics/open/'),
                     array('/forum/?action=topics', array('forum'), '/forum/'),
                     array('/forum', array('forum'), '/forum'));
    }

    #[DataProvider('refusedAddresses')]
    public function testARequestGivenToAControllerWithoutABase(string $address, array $arg, string $request): void {
        foreach (array('', '/blog') as $folder) {
            $route = $this->route('http://localhost'.$folder, $folder.$address, 'forum');
            $site = new \RouteTestController();
            $route->set_controller($site);
            $this->assertSame($site, $route->controller);
            $this->assertSame($arg, $route->arg);
            $this->assertSame($request, $route->request);
        }
    }

    public function testTheRouteIsAvailableWhileItIsParsed(): void {
        \Config::current()->url = 'http://localhost';
        $_SERVER['REQUEST_URI'] = '/about/';

        $controller = new \RouteTestParsingController();
        $route = \Route::current($controller);
        $this->assertCount(1, $controller->routes, 'The address was parsed again.');
        $this->assertSame($route, $controller->routes[0]);
        $this->assertSame($route, \Route::current());
    }

    public static function folders(): array {
        return array(array('/../', true), array('/a/../b', true), array('/..', true), array('/a/%2e%2e/b', true),
                     array('/%2E./b?c=1', true), array('/%2e%2e%2flayouts%2fdefault/', true), array('/a%5c..%5cb/', true),
                     array('/wait.../', false), array('/a..b/', false), array('/..a/', false), array('/.../', false),
                     array('/./a/', false), array('/?query=../..', false), array('/a/?file=%2e%2e/b', false),
                     array('/%252e%252e%252fa/', false), array('/', false), array('', false));
    }

    #[DataProvider('folders')]
    public function testParentFoldersInThePath(string $address, bool $expected): void {
        $this->assertSame($expected, \Route::has_parent_folder($address));
    }

    public function testParentFoldersAreNotParsed(): void {
        define('CHYRP_VERSION', 'test');
        \Config::current()->url = 'http://localhost';
        $_SERVER['REQUEST_URI'] = '/about/%2e%2e/';
        $controller = new \RouteTestParsingController();

        try {
            \Route::current($controller);
            $this->fail('The address was accepted.');
        } catch (\RuntimeException $e) {
            $this->assertSame('Not found.', $e->getMessage());
        }

        $this->assertSame(array(), $controller->routes, 'The controller got the address.');
    }

    public function testTheActionIsGuessedFromThePath(): void {
        $this->assertSame('about', $this->route('http://localhost', '/about?fbclid=abc')->action);
    }
}
