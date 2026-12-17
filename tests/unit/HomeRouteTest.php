<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** The "/" route answers at the home address, also with a query string that doesn't ask for something else (#662). */
#[RunTestsInSeparateProcesses]
final class HomeRouteTest extends UnitTestCase {
    protected function setUp(): void {
        require_once __DIR__.'/../src/home_route_stubs.php';
        self::load('class/Paginator.php');
        self::load('class/Route.php');
        self::load('controller/Main.php');
    }

    private function route(string $address, array $routes, string $folder = ''): \Route {
        \Config::current()->url = 'http://localhost'.$folder;
        \Config::current()->routes = $routes;
        $_SERVER['REQUEST_URI'] = $folder.$address;
        parse_str((string) parse_url('http://localhost'.$address, PHP_URL_QUERY), $_GET);

        $main = (new \ReflectionClass(\MainController::class))->newInstanceWithoutConstructor();
        $main->feed = isset($_GET['feed']) || ($_GET['action'] ?? '') == 'feed';
        return \Route::current($main);
    }

    public static function homeAddresses(): array {
        return [['/'], ['/?'], ['/?fbclid=x'], ['/?utm_source=x&utm_medium=y'], ['/?from=https://example.com/a/b'], ['/?action='],
                ['/index.php'], ['/index.php?fbclid=x']];
    }

    #[DataProvider('homeAddresses')]
    public function testTheHomePage(string $address): void {
        $this->assertSame('home', $this->route($address, ['/' => 'home', 'blog' => 'index'])->action);
    }

    #[DataProvider('homeAddresses')]
    public function testTheHomePageOfASiteInASubfolder(string $address): void {
        $this->assertSame('home', $this->route($address, ['blog' => 'index', '/' => 'home'], '/site')->action);
    }

    #[DataProvider('homeAddresses')]
    public function testARouteWithParameters(string $address): void {
        $this->assertSame('page', $this->route($address, ['/' => 'page;url=about'])->action);
        $this->assertSame('about', $_GET['url']);
    }

    public static function otherAddresses(): array {
        return [['/?action=view&url=x', 'view'], ['/?action=index', 'index'], ['/index.php?action=login', 'login'], ['/?feed', 'index'],
                ['/?action=feed', 'feed'], ['/blog/', 'index'], ['/blog/?fbclid=x', 'index'], ['/about/?fbclid=x', 'about']];
    }

    #[DataProvider('otherAddresses')]
    public function testOtherAddresses(string $address, string $action): void {
        $this->assertSame($action, $this->route($address, ['/' => 'home', 'blog' => 'index'])->action);
    }

    public static function addressesWithoutAHomeRoute(): array {
        return [['/', 'index'], ['/?fbclid=x', 'index'], ['/?action=view&url=x', 'view'], ['/?feed', 'index']];
    }

    #[DataProvider('addressesWithoutAHomeRoute')]
    public function testSitesWithoutAHomeRoute(string $address, string $action): void {
        $this->assertSame($action, $this->route($address, ['blog' => 'index'])->action);
    }
}
