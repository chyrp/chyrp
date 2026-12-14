<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Depends;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * {% url "..." in Module %} links into a module's controller whether or not
 * the module was enabled when the template was compiled and cached. Each
 * test runs in its own process, so that the module's controller
 * (twig_url_controller.php) is loaded only where a test loads it.
 */
#[RunTestsInSeparateProcesses]
final class TwigUrlTest extends UnitTestCase {
    private const SOURCE = '{% url "index" %} {% url "index" in UrlTest %}';

    protected function setUp(): void {
        self::loadTwig();
        require_once __DIR__.'/../src/twig_url_stubs.php';
    }

    private static function loader(string $dir): \Twig_Loader {
        if (!is_dir($dir)) {
            mkdir($dir.'/cache', 0777, true);
            file_put_contents($dir.'/url.twig', self::SOURCE);
        }

        return new \Twig_Loader($dir, $dir.'/cache');
    }

    private static function remove(string $dir): void {
        array_map('unlink', glob($dir.'/cache/*'));
        rmdir($dir.'/cache');
        unlink($dir.'/url.twig');
        rmdir($dir);
    }

    public function testModuleEnabledAfterCompiling(): void {
        $dir = sys_get_temp_dir().'/chyrp-twig-url-'.bin2hex(random_bytes(6));
        $template = self::loader($dir)->getTemplate('url.twig');

        $this->assertSame('index/ index/', $template->render([]));

        require_once __DIR__.'/../src/twig_url_controller.php';
        $this->assertSame('index/ urltest/index/', $template->render([]));

        self::remove($dir);
    }

    public function testCompiledWithModuleEnabled(): string {
        require_once __DIR__.'/../src/twig_url_controller.php';

        $dir = sys_get_temp_dir().'/chyrp-twig-url-'.bin2hex(random_bytes(6));
        $this->assertSame('index/ urltest/index/', self::loader($dir)->getTemplate('url.twig')->render([]));
        $this->assertCount(1, glob($dir.'/cache/*.cache'), 'The template is cached.');

        return $dir;
    }

    #[Depends('testCompiledWithModuleEnabled')]
    public function testModuleDisabledAfterCompiling(string $dir): void {
        $this->assertFalse(class_exists('UrlTestController', false));
        $this->assertSame('index/ index/', self::loader($dir)->getTemplate('url.twig')->render([]));

        self::remove($dir);
    }
}
