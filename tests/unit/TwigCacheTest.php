<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;

/** Compiled templates in the cache folder: other requests see a whole file or none, and a page never depends on it. */
final class TwigCacheTest extends UnitTestCase {
    private static int $count = 0;
    private string $dir;

    public static function setUpBeforeClass(): void {
        parent::setUpBeforeClass();
        self::loadTwig();
    }

    protected function setUp(): void {
        $this->dir = sys_get_temp_dir().'/chyrp-twig-cache-'.bin2hex(random_bytes(6));
        mkdir($this->dir.'/cache', 0777, true);
    }

    protected function tearDown(): void {
        foreach (glob($this->dir.'/cache/*') as $file)
            is_dir($file) ? rmdir($file) : unlink($file);
        rmdir($this->dir.'/cache');
        array_map('unlink', glob($this->dir.'/*'));
        rmdir($this->dir);
    }

    private function template(string $source): string {
        $name = 'cached'.(++self::$count).'.twig';
        file_put_contents($this->dir.'/'.$name, $source);
        touch($this->dir.'/'.$name, time() - 60);
        return $name;
    }

    private function render(\Twig_Loader $loader, string $name): string {
        return $loader->getTemplate($name)->render(array('word' => 'cache'));
    }

    private function cached(): array {
        return glob($this->dir.'/cache/*');
    }

    public function testCompiledTemplateIsKept(): void {
        $loader = new \Twig_Loader($this->dir, $this->dir.'/cache');
        $name = $this->template('Hello $word');

        $this->assertSame('Hello cache', $this->render($loader, $name));
        $this->assertSame(array($loader->getCacheFilename($name)), $this->cached());
    }

    public function testOutdatedFileIsReplaced(): void {
        $loader = new \Twig_Loader($this->dir, $this->dir.'/cache');
        $name = $this->template('Hello $word');
        file_put_contents($loader->getCacheFilename($name), 'Old');
        touch($loader->getCacheFilename($name), time() - 120);

        $this->assertSame('Hello cache', $this->render($loader, $name));
        $this->assertStringContainsString('class __TwigTemplate_', file_get_contents($loader->getCacheFilename($name)));
        $this->assertCount(1, $this->cached());
    }

    public function testNoFileWhileCompiling(): void {
        $loader = new class($this->dir, $this->dir.'/cache') extends \Twig_Loader {
            public array $seen = array();

            public function compileTemplate($name, $compiler = null, $fn = null) {
                $this->seen[] = file_exists($this->getCacheFilename($name));
                return parent::compileTemplate($name, $compiler, $fn);
            }
        };

        $this->assertSame('Hello cache', $this->render($loader, $this->template('Hello $word')));
        $this->assertSame(array(false), $loader->seen, 'Another request could have read an incomplete template.');
    }

    public function testTemplateFromTheFutureIsCompiledOnce(): void {
        $loader = new class($this->dir, $this->dir.'/cache') extends \Twig_Loader {
            public int $compiled = 0;

            public function compileTemplate($name, $compiler = null, $fn = null) {
                $this->compiled++;
                return parent::compileTemplate($name, $compiler, $fn);
            }
        };
        $name = $this->template('Hello $word');
        touch($this->dir.'/'.$name, time() + 3600);

        $this->assertSame('Hello cache', $this->render($loader, $name));
        $this->assertSame(1, $loader->compiled);
    }

    public function testFolderThatCannotBeWrittenTo(): void {
        $loader = new \Twig_Loader($this->dir, $this->dir.'/missing');

        $this->assertSame('Hello cache', $this->render($loader, $this->template('Hello $word')));
        $this->assertSame(array(), $this->cached());
    }

    public function testFileThatCannotBeReplacedOrRead(): void {
        $loader = new \Twig_Loader($this->dir, $this->dir.'/cache');

        foreach (array(time() - 120, time()) as $time) {
            $name = $this->template('Hello $word');
            mkdir($loader->getCacheFilename($name));
            touch($loader->getCacheFilename($name), $time);

            $this->assertSame('Hello cache', $this->render($loader, $name));
            rmdir($loader->getCacheFilename($name));
            $this->assertSame(array(), $this->cached(), 'A temporary file stayed behind.');
        }
    }

    public function testTemplateWithAnErrorLeavesNothing(): void {
        $loader = new \Twig_Loader($this->dir, $this->dir.'/cache');
        $name = $this->template('{% nosuchtag %}Hello');

        try {
            $this->render($loader, $name);
            $this->fail('The template was accepted.');
        } catch (\Twig_SyntaxError $e) {
            $this->assertSame(array(), $this->cached());
        }
    }
}
