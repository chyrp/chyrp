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
