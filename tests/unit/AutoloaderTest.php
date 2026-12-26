<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Chyrp's own classes in Autoloader::$classes load when they're first used,
 * other classes are left to the next autoloader, and common.php registers it
 * right after the package autoloader without also requiring its classes.
 * Each test runs in its own process.
 */
#[RunTestsInSeparateProcesses]
final class AutoloaderTest extends UnitTestCase {
    protected function setUp(): void {
        self::load('class/Autoloader.php');
        spl_autoload_register(['Autoloader', 'load']);
    }

    public function testEveryClassInTheMapLoads(): void {
        $this->assertNotEmpty(\Autoloader::$classes);
        foreach (\Autoloader::$classes as $class => $file) {
            $this->assertFileExists(self::ROOT.'/includes/'.$file, $class);
            $this->assertFalse(class_exists($class, false) or interface_exists($class, false), "$class was loaded before it was used.");
        }

        foreach (\Autoloader::$classes as $class => $file)
            $this->assertTrue(class_exists($class) or interface_exists($class), "$class didn't load from $file.");
    }

    public function testAClassLoadsWhateverItsLetterCase(): void {
        $this->assertTrue(class_exists('listing'));
        $this->assertSame('Listing', (new \ReflectionClass('listing'))->getName());
    }

    public function testAnUnknownClassFallsThroughToTheNextAutoloader(): void {
        $asked = [];
        spl_autoload_register(function (string $class) use (&$asked): void {
            $asked[] = $class;
        });

        $this->assertFalse(class_exists('ChyrpNoSuchClass'));
        $this->assertSame(['ChyrpNoSuchClass'], $asked);
    }

    public function testCommonRegistersItAfterThePackagesAndDoesNotRequireItsClasses(): void {
        $common = file_get_contents(self::ROOT.'/includes/common.php');

        $this->assertMatchesRegularExpression("~require_once INCLUDES_DIR\\.'/lib/packages/autoload\\.php';\\s*(#[^\\n]*\\n\\s*)*".
                                              "require_once INCLUDES_DIR\\.'/class/Autoloader\\.php';\\s*".
                                              "spl_autoload_register\\(array\\('Autoloader', 'load'\\)\\);~", $common);

        foreach (\Autoloader::$classes as $class => $file)
            $this->assertStringNotContainsString($file, $common, "common.php still requires $class.");
    }
}
