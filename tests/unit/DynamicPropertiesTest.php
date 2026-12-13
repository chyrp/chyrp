<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The classes that keep settings, routes, controllers and extensions in
 * properties they don't declare allow dynamic properties, so PHP 8.2+ raises
 * no "Creation of dynamic property" deprecation for them or for the modules
 * and feathers that extend them. Each test runs in its own process.
 */
#[RunTestsInSeparateProcesses]
final class DynamicPropertiesTest extends UnitTestCase {
    public static function classes(): array {
        return ['Config'          => ['class/Config.php', 'Config'],
                'Modules'         => ['class/Modules.php', 'Modules'],
                'Feathers'        => ['class/Feathers.php', 'Feathers'],
                'Route'           => ['class/Route.php', 'Route'],
                'Theme'           => ['class/Theme.php', 'Theme'],
                'Paginator'       => ['class/Paginator.php', 'Paginator'],
                'MainController'  => ['controller/Main.php', 'MainController'],
                'AdminController' => ['controller/Admin.php', 'AdminController']];
    }

    #[DataProvider('classes')]
    public function testClassAllowsDynamicProperties(string $file, string $class): void {
        self::load($file);
        $this->assertNotEmpty((new \ReflectionClass($class))->getAttributes(\AllowDynamicProperties::class));
    }

    public function testModulesAndFeathersInheritIt(): void {
        self::load('class/Modules.php');
        self::load('class/Feathers.php');
        $deprecations = [];
        set_error_handler(function (int $errno, string $message) use (&$deprecations): bool {
            $deprecations[] = $message;
            return true;
        }, E_DEPRECATED);

        try {
            $module = new class extends \Modules {};
            $module->setting = true;
            $feather = new class extends \Feathers {};
            $feather->setting = true;
        } finally {
            restore_error_handler();
        }

        $this->assertSame([], $deprecations);
    }
}
