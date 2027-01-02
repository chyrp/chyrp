<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Route::init() only calls a controller's public methods. A URL naming a
 * private or protected one gets no response, like a URL naming no method.
 */
#[RunTestsInSeparateProcesses]
final class RouteInitTest extends UnitTestCase {
    protected function setUp(): void {
        require_once __DIR__.'/../src/route_stubs.php';
        self::load('class/Route.php');
    }

    private function route(object $controller, string $action): \Route {
        $route = (new \ReflectionClass(\Route::class))->newInstanceWithoutConstructor();
        $route->controller = $controller;
        $route->try = array($action);
        $route->init();
        return $route;
    }

    public function testPublicMethodIsCalled(): void {
        $route = $this->route(new \RouteTestController(), 'index');
        $this->assertTrue($route->success);
        $this->assertSame(array('index'), $route->controller->called);
    }

    public function testPublicMethodReturningFalseIsNotASuccess(): void {
        $route = $this->route(new \RouteTestController(), 'nothing');
        $this->assertFalse($route->success);
        $this->assertSame(array('nothing'), $route->controller->called);
    }

    public function testPrivateAndProtectedMethodsAreNotCalled(): void {
        foreach (array('secret', 'helper', 'SECRET', 'no_such_method') as $action) {
            $route = $this->route(new \RouteTestController(), $action);
            $this->assertFalse($route->success, "$action was treated as a response.");
            $this->assertSame(array(), $route->controller->called);
        }
    }

    public function testMethodsThatNeedArgumentsAreOnlyCalledWithThem(): void {
        foreach (array('needs', 'Needs', 'current', 'CURRENT') as $action) {
            $route = $this->route(new \RouteTestController(), $action);
            $this->assertFalse($route->success, "$action was treated as a response.");
            $this->assertSame(array(), $route->controller->called);
        }

        $route = (new \ReflectionClass(\Route::class))->newInstanceWithoutConstructor();
        $route->controller = new \RouteTestController();
        $route->try = array('needs' => array('a file'));
        $route->init();
        $this->assertTrue($route->success);
        $this->assertSame(array('needs a file'), $route->controller->called);
    }

    public function testAnAddressLeadsToThePagesOfModules(): void {
        \Trigger::current()->answers = array('routetest_shown', 'route_shown', 'route_also');
        foreach (array('shown' => array('routetest_shown', 'route_shown'), 'also' => array('route_also')) as $action => $pages) {
            \Trigger::current()->called = array();
            $this->assertTrue($this->route(new \RouteTestController(), $action)->success);
            $this->assertSame(array_merge(array('route_init'), $pages, array('route_done')), \Trigger::current()->called);
        }
    }

    public function testAnAddressDoesNotLeadToCoresTriggers(): void {
        foreach (array('init', 'done', 'INIT') as $action) {
            \Trigger::current()->answers = array('route_'.$action);
            \Trigger::current()->called = array();
            $this->assertFalse($this->route(new \RouteTestController(), $action)->success, "$action was treated as a response.");
            $this->assertSame(array('route_init', 'route_done'), \Trigger::current()->called);
        }
    }

    public function testEveryTriggerOfCoreNamedLikeAPageIsKnown(): void {
        $files = array(self::ROOT.'/index.php');
        foreach (array('admin', 'includes') as $folder)
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::ROOT.'/'.$folder, \FilesystemIterator::SKIP_DOTS)) as $file)
                if (preg_match('/\.(php|twig)$/', $file->getFilename()))
                    $files[] = $file->getPathname();

        $found = array();
        foreach ($files as $file)
            foreach (preg_grep('/trigger(::current\(\))?(->|\.)(call|filter)\(/i', file($file)) as $line)
                if (preg_match_all('/["\']((?:main|admin|route)_\w*)["\']/', $line, $names))
                    $found = array_merge($found, $names[1]);

        $found = array_values(array_unique($found));
        sort($found);
        $known = \Route::CORE_TRIGGERS;
        sort($known);
        $this->assertSame($known, $found, 'Route::CORE_TRIGGERS has to list the triggers that Chyrp calls itself.');

        foreach ($found as $name)
            $this->assertTrue(\Route::is_core_trigger($name.(str_ends_with($name, '_') ? 'pages_index' : '')));
        foreach (array('main_tag', 'admin_manage_tags', 'main_contextual', 'admin_header', 'route_initial') as $name)
            $this->assertFalse(\Route::is_core_trigger($name));
    }

    public function testTheLoginAddressNeedsNoRewriting(): void {
        $site = new \RouteTestController();
        $route = $this->route($site, 'index');

        foreach (array('login', 'login/') as $login)
            $this->assertSame('http://localhost/?action=login', $route->url($login));
        $this->assertSame('http://localhost/controls/', $route->url('controls'));
        $this->assertSame('http://localhost/forum/login/', $route->url('login', new \RouteTestBaseController()));
    }

    public function testControllerWithABase(): void {
        foreach (array('secret', 'helper', 'display') as $action) {
            $route = $this->route(new \RouteTestBaseController(), $action);
            $this->assertFalse($route->success, "$action was treated as a response.");
            $this->assertSame(array(), $route->controller->called);
        }

        $route = $this->route(new \RouteTestBaseController(), 'index');
        $this->assertTrue($route->success);
    }

    public function testPublicDisplayFallbackIsStillCalled(): void {
        $route = $this->route(new \RouteTestFallbackController(), 'secret');
        $this->assertFalse($route->success);
        $this->assertSame(array('display missing'), $route->controller->called);
    }
}
