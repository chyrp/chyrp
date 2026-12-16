<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/** Compiled templates in the cache folder: other requests see a whole file or none, and a page never depends on it. */
final class TwigCacheTest extends UnitTestCase {
    private static int $count = 0;
    private string $dir;

    public static function setUpBeforeClass(): void {
        parent::setUpBeforeClass();
        self::loadTwig();
    }

    protected function setUp(): void {
        $this->dir = sys_get_temp_dir().'/chyrp-twig-[cache]-'.bin2hex(random_bytes(6));
        mkdir($this->dir.'/cache', 0777, true);
    }

    protected function tearDown(): void {
        foreach ($this->cached() as $file)
            is_dir($file) ? rmdir($file) : unlink($file);
        rmdir($this->dir.'/cache');
        array_map(fn($file) => unlink($this->dir.'/'.$file), array_diff(scandir($this->dir), ['.', '..']));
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
        return array_map(fn($file) => $this->dir.'/cache/'.$file, array_values(array_diff(scandir($this->dir.'/cache'), ['.', '..'])));
    }

    public function testCompiledTemplateIsKept(): void {
        $loader = new \Twig_Loader($this->dir, $this->dir.'/cache');
        $name = $this->template('Hello $word');

        $this->assertSame('Hello cache', $this->render($loader, $name));
        $this->assertSame(array($loader->getCacheFilename($name)), $this->cached());
    }

    public function testChangedTemplateGetsANewFile(): void {
        $loader = new \Twig_Loader($this->dir, $this->dir.'/cache');
        $name = $this->template('Hello $word');
        $time = filemtime($this->dir.'/'.$name);
        $old = $loader->getCacheFilename($name);
        file_put_contents($old, 'Old');

        file_put_contents($this->dir.'/'.$name, 'Howdy $word');
        touch($this->dir.'/'.$name, $time);

        $this->assertSame('Howdy cache', $this->render($loader, $name));
        $this->assertNotSame($old, $loader->getCacheFilename($name), 'opcache could still have the old code.');
        $this->assertSame(array($loader->getCacheFilename($name)), $this->cached());
    }

    public function testThemesDoNotShareFiles(): void {
        $name = $this->template('Hello $word');
        mkdir($this->dir.'/cache/other');
        copy($this->dir.'/'.$name, $this->dir.'/cache/other/'.$name);
        $themes = array(new \Twig_Loader($this->dir, $this->dir.'/cache'), new \Twig_Loader($this->dir.'/cache/other', $this->dir.'/cache'));

        $files = array_map(fn($theme) => $theme->getCacheFilename($name), $themes);
        unlink($this->dir.'/cache/other/'.$name);
        $this->assertNotSame($files[0], $files[1]);
    }

    public static function opcacheSettings(): array {
        return array('checks files after two seconds' => array('1'), 'never checks files' => array('0'));
    }

    #[DataProvider('opcacheSettings')]
    public function testThemeChangeWithOpcache(string $validate): void {
        if (!function_exists('opcache_get_status'))
            $this->markTestSkipped('opcache is not available.');

        $themes = array('old' => 'Old $word', 'new' => 'New $word');
        foreach ($themes as $theme => $source) {
            mkdir($this->dir.'/cache/'.$theme);
            file_put_contents($this->dir.'/cache/'.$theme.'/index.twig', $source);
        }

        file_put_contents($this->dir.'/index.php', '<?php
            error_reporting(E_ALL & ~E_DEPRECATED);
            require '.var_export(realpath(self::ROOT.'/includes/lib/twig/Twig.php'), true).';
            $loader = new Twig_Loader(__DIR__."/cache/".$_GET["theme"], __DIR__."/cache");
            $text = $loader->getTemplate("index.twig")->render(array("word" => "theme"));
            $scripts = (opcache_get_status() ?: array("scripts" => array()))["scripts"];
            echo $text, "|", count(preg_grep("~/twig_~", array_keys($scripts)));');

        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $address = stream_socket_get_name($socket, false);
        fclose($socket);

        $server = proc_open(array(PHP_BINARY, '-d', 'opcache.enable=1', '-d', 'opcache.enable_cli=1', '-d', 'opcache.file_update_protection=0',
                                  '-d', 'opcache.revalidate_freq=2', '-d', 'opcache.validate_timestamps='.$validate,
                                  '-S', $address, '-t', $this->dir), array(array('file', '/dev/null', 'r'), array('file', '/dev/null', 'w'), array('file', '/dev/null', 'w')), $pipes);

        try {
            $visit = function (string $theme) use ($address) {
                for ($try = 0; $try < 100; $try++, usleep(50000))
                    if (($body = @file_get_contents("http://$address/index.php?theme=$theme")) !== false)
                        return $body;
                $this->fail('The server did not answer.');
            };

            $visit('old');
            $first = $visit('old');
            array_map('unlink', preg_grep('/\.cache$/', $this->cached()));
            $second = $visit('new');
            file_put_contents($this->dir.'/cache/new/index.twig', 'Edited $word');
            $third = $visit('new');
        } finally {
            proc_terminate($server);
            proc_close($server);
            foreach (array_keys($themes) as $theme) {
                unlink($this->dir.'/cache/'.$theme.'/index.twig');
                rmdir($this->dir.'/cache/'.$theme);
            }
        }

        if (!str_ends_with($first, '|1'))
            $this->markTestSkipped('opcache is not available.');

        $this->assertStringStartsWith('Old theme', $first);
        $this->assertStringStartsWith('New theme', $second);
        $this->assertStringStartsWith('Edited theme', $third);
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
