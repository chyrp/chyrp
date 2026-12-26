<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;

/**
 * An error before startup reaches the theme, such as a database that doesn't answer, shows Chyrp's own error page
 * without loading Route, the controllers or the Visitor. Runs in its own PHP process, because error() exits.
 */
final class EarlyErrorTest extends UnitTestCase {
    private function page(): string {
        $constants = ['MAIN_DIR' => realpath(self::ROOT), 'INCLUDES_DIR' => realpath(self::ROOT.'/includes'), 'DEBUG' => false,
                      'UPGRADING' => false, 'INSTALLING' => false, 'XML_RPC' => false, 'TESTER' => false, 'USE_ZLIB' => false,
                      'AJAX' => false, 'ADMIN' => false, 'INDEX' => true];
        $settings = ['adapter' => 'mysql', 'host' => '127.0.0.1:1', 'username' => 'probe_user', 'password' => 'probe_password',
                     'database' => 'probe_database', 'prefix' => ''];
        $code = 'foreach ('.var_export($constants, true).' as $name => $value) define($name, $value); '.
                'require INCLUDES_DIR."/class/Autoloader.php"; spl_autoload_register(array("Autoloader", "load")); '.
                'require INCLUDES_DIR."/helpers.php"; '.
                'class Config { public $sql; public $url = "http://example.test"; public $chyrp_url = "http://example.test"; public $locale = "en_US"; '.
                'static function current() { static $config; return $config ??= new self; } } '.
                'Config::current()->sql = '.var_export($settings, true).'; '.
                'register_shutdown_function(function () { foreach (array("Route", "MainController", "AdminController", "Visitor", "Theme") as $class) '.
                'echo "\n", $class, class_exists($class, false) ? " loaded" : " not loaded"; }); '.
                'ob_start(); SQL::current()->connect();';
        $options = ['error_reporting='.(E_ALL & ~E_DEPRECATED), 'display_errors=1', 'log_errors=0'];
        exec(escapeshellarg(PHP_BINARY).' -d '.implode(' -d ', array_map('escapeshellarg', $options)).' -r '.escapeshellarg($code).' 2>&1', $printed);
        return implode("\n", $printed);
    }

    public function testADatabaseThatDoesNotAnswerShowsTheErrorPage(): void {
        $page = $this->page();

        $this->assertStringContainsString('<h1>', $page);
        $this->assertStringContainsString('class="big back"', $page);
        $this->assertStringNotContainsString('Fatal error', $page);
        $this->assertStringNotContainsString('class="big login"', $page);
        foreach (['Route', 'MainController', 'AdminController', 'Visitor', 'Theme'] as $class)
            $this->assertStringContainsString("\n$class not loaded", $page);
    }
}
