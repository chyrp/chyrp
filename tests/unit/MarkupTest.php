<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Markup::once(): a text from outside is marked up once, and shown without markup if that failed.
 * Each test runs in its own process, with a temporary folder in place of includes/.
 */
#[RunTestsInSeparateProcesses]
final class MarkupTest extends UnitTestCase {
    private int $calls = 0;

    public static function setUpBeforeClass(): void {}

    protected function setUp(): void {
        $folder = sys_get_temp_dir().'/chyrp-markup-'.bin2hex(random_bytes(6));
        mkdir($folder.'/caches', 0777, true);

        define('INCLUDES_DIR', $folder);
        define('CHYRP_VERSION', '2.0');
        define('MARKUP_KEY', 'key');

        $level = error_reporting(E_ALL & ~E_DEPRECATED);
        require_once self::ROOT.'/includes/helpers.php';
        require_once self::ROOT.'/includes/lib/packages/autoload.php';
        self::load('class/Model.php');
        self::load('class/Markup.php');
        require_once __DIR__.'/../src/attachment_stubs.php';
        error_reporting($level);

        \Modules::$instances['cacher'] = new class { public bool $cancelled = false; };
    }

    protected function tearDown(): void {
        chmod(INCLUDES_DIR.'/caches', 0777);
        array_map('unlink', self::files());
        rmdir(INCLUDES_DIR.'/caches');
        rmdir(INCLUDES_DIR);
    }

    private static function files(string $extension = ''): array {
        return glob(INCLUDES_DIR.'/caches/*'.$extension);
    }

    private static function cancelled(): bool {
        $cancelled = \Modules::$instances['cacher']->cancelled;
        \Modules::$instances['cacher']->cancelled = false;
        return $cancelled;
    }

    private function mark(string $text, ?\Closure $markup = null, string $name = 'test'): ?string {
        $result = null;
        \Markup::outside(function() use (&$result, $text, $markup, $name) {
            $result = \Markup::once($name, $text, function($text) use ($markup) {
                $this->calls++;
                return $markup ? $markup($text) : "<p>$text</p>";
            });
        });
        return $result;
    }

    public function testATextFromOutsideIsMarkedUpOnce(): void {
        foreach (['first', 'second'] as $time)
            $this->assertSame('<p>one</p>', $this->mark('one'), "The $time time.");
        $this->assertSame(1, $this->calls);

        $this->assertSame('<p>two</p>', $this->mark('two'));
        $this->assertSame('<i>one</i>', $this->mark('one', fn($text) => "<i>$text</i>", 'other'));
        $this->assertSame('', $this->mark('nothing', fn() => ''));
        $this->assertSame('', $this->mark('nothing', fn() => 'something'));
        $this->assertSame(4, $this->calls);

        $this->assertCount(4, self::files('.php'));
        $this->assertSame([], self::files('.tried'));
        $this->assertFalse(self::cancelled());
    }

    public function testOtherTextsAreMarkedUpEveryTime(): void {
        $post = $this->createStub(\stdClass::class);
        foreach ([null, $post] as $object)
            for ($time = 1; $time <= 2; $time++)
                $this->assertSame("one $time", \Markup::once('test', 'one', fn($text) => "$text $time", $object));

        $this->mark('nested', function() {
            \Markup::outside(fn() => null);
            return $this->mark('inner');
        });
        $this->assertSame('one 3', \Markup::once('test', 'one', fn($text) => "$text 3"));
        $this->assertCount(2, self::files());
    }

    public function testPostsByGuestsAndFromFeedsAreFromOutside(): void {
        eval('class Post { public $user_id = 1; public $aggregate; }');
        $markup = function($text) { $this->calls++; return $text; };

        foreach ([[1, null, 2], [0, null, 1], [1, 'A feed', 1]] as $index => [$user, $aggregate, $calls]) {
            $post = new \Post;
            $post->user_id = $user;
            $post->aggregate = $aggregate;
            $this->calls = 0;
            \Markup::once('test', "post $index", $markup, $post);
            \Markup::once('test', "post $index", $markup, $post);
            $this->assertSame($calls, $this->calls, "Post $index.");
        }
    }

    public function testATextThatFailedIsNotTriedAgainAtOnce(): void {
        $failures = ['an exception' => fn() => throw new \RuntimeException, 'an error' => fn() => intdiv(1, 0),
                     'a far larger result' => fn($text) => str_repeat($text, 20000)];
        foreach ($failures as $label => $markup) {
            $this->calls = 0;
            $this->assertNull($this->mark($label, $markup), "The first time, with $label.");
            $this->assertNull($this->mark($label), "The second time, with $label.");
            $this->assertSame(1, $this->calls);
        }

        $this->assertCount(3, self::files('.tried'));
        $this->assertSame([], self::files('.php'));
    }

    public function testATextThatEndedTheRequestIsNotTriedAgainAtOnce(): void {
        $this->mark('endless', function() {
            $this->assertNull($this->mark('endless'), 'Another request tried it at the same time.');
            $this->assertTrue(self::cancelled(), 'Cacher could keep a page made while another request was marking up the text.');
            throw new \RuntimeException;
        });
        $this->assertSame(1, $this->calls);

        [$file] = self::files('.tried');
        touch($file, time() - 3600);
        clearstatcache();
        $this->assertNull($this->mark('endless'));
        $this->assertFalse(self::cancelled(), 'Cacher should keep a page with a text that failed.');
        $this->assertSame(1, $this->calls);
    }

    public function testATextThatFailedTwiceIsNotTriedAgain(): void {
        $this->mark('endless', fn() => throw new \RuntimeException);
        [$tried] = self::files('.tried');
        $file = substr($tried, 0, -6).'.again';
        rename($tried, $file);
        $this->assertNull($this->mark('endless'));
        $this->assertTrue(self::cancelled(), 'Another request could be trying it.');

        touch($file, time() - 20 * 86400);
        clearstatcache();
        $this->assertNull($this->mark('endless'));
        clearstatcache();
        $this->assertGreaterThan(time() - 60, filemtime($file), 'The mark of a text in use gets too old.');
        $this->assertFalse(self::cancelled());
        $this->assertSame(1, $this->calls);
    }

    /** Starts a request in a PHP of its own, whose page is what it shows for the text and whose markup runs $markup. */
    private static function request(string $markup): mixed {
        $code = '$_SERVER["HTTP_USER_AGENT"] = "test";
                 define("INCLUDES_DIR", '.var_export(INCLUDES_DIR, true).');
                 define("CHYRP_VERSION", "2.0");
                 define("MARKUP_KEY", "key");
                 error_reporting(E_ALL & ~E_DEPRECATED);
                 require '.var_export(self::ROOT.'/includes/helpers.php', true).';
                 require '.var_export(self::ROOT.'/includes/class/Model.php', true).';
                 require '.var_export(self::ROOT.'/includes/class/Markup.php', true).';
                 require '.var_export(self::ROOT.'/tests/src/attachment_stubs.php', true).';
                 ob_start();
                 Markup::outside(function() {
                     echo "Page: ".var_export(Markup::once("test", "one", function($text) {
                         file_put_contents(INCLUDES_DIR."/caches/calls", "x", FILE_APPEND);
                         '.$markup.'
                     }), true);
                 });';
        return popen(escapeshellarg(PHP_BINARY).' -d display_errors=1 -d log_errors=0 -d memory_limit=64M -r '.escapeshellarg($code).' 2>&1', 'r');
    }

    private static function page(mixed $request): string {
        $page = stream_get_contents($request);
        pclose($request);
        return $page;
    }

    private static function calls(): int {
        return strlen(file_get_contents(INCLUDES_DIR.'/caches/calls'));
    }

    /** Makes the request's mark five hours old. */
    private static function wait(): void {
        clearstatcache();
        foreach ([...self::files('.tried'), ...self::files('.again')] as $file)
            touch($file, time() - 5 * 3600);
    }

    public function testATextThatFailedByAccidentIsTriedOnceMore(): void {
        $works = 'usleep(300000); return "<p>$text</p>";';
        self::page(self::request('exit;'));
        $this->assertSame('Page: NULL', self::page(self::request($works)));
        $this->assertSame(1, self::calls(), 'It was tried again at once.');

        self::wait();
        $requests = array_map(fn() => self::request($works), range(1, 4));
        foreach ($requests as $request)
            $this->assertContains(self::page($request), ['Page: NULL', "Page: '<p>one</p>'"]);
        $this->assertSame(2, self::calls(), 'Requests at the same time all tried it.');

        $this->assertSame("Page: '<p>one</p>'", self::page(self::request($works)));
        $this->assertSame(2, self::calls());
        $this->assertSame([[], []], [self::files('.tried'), self::files('.again')]);
    }

    public function testTheSecondTimeEndsNoPageAndIsTheLast(): void {
        $fails = 'str_repeat($text, 100000000);';
        $this->assertStringContainsString('Allowed memory size', self::page(self::request($fails)));

        foreach ([2, 2, 2] as $visit => $calls) {
            self::wait();
            $this->assertSame('Page: NULL', self::page(self::request($fails)), "Visit $visit.");
            $this->assertSame($calls, self::calls(), "Visit $visit.");
        }
        $this->assertSame([], self::files('.php'));
    }

    public function testTheTimeAndSizeOfOneRequestAreLimited(): void {
        $this->mark('stored');
        new \ReflectionProperty(\Markup::class, 'time')->setValue(null, 5.1);
        $this->assertNull($this->mark('late'));
        $this->assertTrue(self::cancelled());
        $this->assertSame('<p>stored</p>', $this->mark('stored'), 'A stored result takes no time.');
        $this->assertSame([], self::files('.tried'), 'A text that was left out counts as tried.');

        new \ReflectionProperty(\Markup::class, 'size')->setValue(null, 20000000);
        $this->assertNull($this->mark('stored'));
        $this->assertTrue(self::cancelled());
    }

    public function testNothingIsTriedIfThatCannotBeStored(): void {
        chmod(INCLUDES_DIR.'/caches', 0555);
        if (is_writable(INCLUDES_DIR.'/caches'))
            $this->markTestSkipped('This user can write to every folder.');

        $this->assertNull($this->mark('one'));
        $this->assertSame(0, $this->calls);
    }

    public function testStoredTextsCannotBeReadFromOutside(): void {
        $this->mark('<?php echo "run"; ?>secret');
        [$file] = self::files('.php');

        exec(escapeshellarg(PHP_BINARY).' -d display_errors=1 '.escapeshellarg($file).' 2>&1', $output, $status);
        $this->assertSame([[], 0], [$output, $status]);
    }

    public function testOldFilesAreRemoved(): void {
        foreach (['used' => 86400, 'unused' => 31 * 86400] as $name => $age)
            foreach (['.php', '.tried'] as $extension)
                touch(INCLUDES_DIR."/caches/markup_$name$extension", time() - $age);
        touch(INCLUDES_DIR.'/caches/thumb_old.png', time() - 90 * 86400);
        for ($number = 0; $number < 5000; $number++)
            touch(INCLUDES_DIR."/caches/markup_$number.php", time() - 3600);

        $this->mark('new');
        $names = array_map('basename', self::files());
        $this->assertContains('markup_used.tried', $names);
        $this->assertContains('thumb_old.png', $names);
        foreach (['markup_unused.php', 'markup_unused.tried', 'markup_used.php'] as $name)
            $this->assertNotContains($name, $names);
        $this->assertCount(5000, self::files('.php'));
    }

    public function testAStoredTextInUseIsKept(): void {
        $this->mark('one');
        [$file] = self::files('.php');

        foreach ([3600, 20 * 86400] as $age) {
            touch($file, $time = time() - $age);
            clearstatcache();
            $this->assertSame('<p>one</p>', $this->mark('one'));
            clearstatcache();
            if ($age < 86400)
                $this->assertSame($time, filemtime($file), 'The file is touched each time.');
            else
                $this->assertGreaterThan(time() - 60, filemtime($file), 'The result of a text in use gets too old.');
        }
        $this->assertSame(1, $this->calls);
    }

    public function testEachStepIsMeasuredAgainstTheFirstText(): void {
        $grows = fn($text) => str_repeat($text, 5);
        $text = str_repeat('a', 20000);
        $first = $this->mark($text, $grows, 'first');
        $this->assertSame(100000, strlen($first));
        $this->assertSame(300000, strlen($this->mark($first, fn($text) => $text.str_repeat('b', 200000), 'second')));
        $this->assertNull($this->mark($first, $grows, 'third'));
        $this->assertSame(500000, strlen($this->mark(str_repeat('c', 100000), $grows, 'fourth')), 'Another text with the same size.');
    }

    public function testTextShownPlainIsMeasuredAgainstTheFirstText(): void {
        $text = str_repeat('&', 20000);
        $this->assertNull($this->mark($text, fn() => throw new \RuntimeException, 'first'));
        $plain = \Markup::plain($text);
        $this->assertSame(100008, strlen($plain));
        $this->assertNull($this->mark($plain, fn($text) => str_repeat($text, 3), 'second'));
        $this->assertSame(300039, strlen($this->mark(plain_html(str_repeat('&', 20001)), fn($text) => str_repeat($text, 3), 'third')),
                          'A text that was never left out.');
    }

    public function testTheOldestFilesAreRemovedIfTheyAreTooLarge(): void {
        foreach (['old' => 7200, 'newer' => 3600] as $name => $age) {
            $file = fopen(INCLUDES_DIR."/caches/markup_$name.php", 'w');
            ftruncate($file, 120000000);
            fclose($file);
            touch(INCLUDES_DIR."/caches/markup_$name.php", time() - $age);
        }

        $this->mark('new');
        $names = array_map('basename', self::files('.php'));
        $this->assertCount(2, $names);
        $this->assertContains('markup_newer.php', $names);
        $this->assertNotContains('markup_old.php', $names);
    }

    public function testMarkingUpATextUsesAtMostAMarginMoreMemory(): void {
        $code = 'define("INCLUDES_DIR", '.var_export(INCLUDES_DIR, true).');
                 define("CHYRP_VERSION", "2.0");
                 define("MARKUP_KEY", "key");
                 error_reporting(E_ALL & ~E_DEPRECATED);
                 require '.var_export(self::ROOT.'/includes/helpers.php', true).';
                 require '.var_export(self::ROOT.'/includes/class/Model.php', true).';
                 require '.var_export(self::ROOT.'/includes/class/Markup.php', true).';
                 require '.var_export(self::ROOT.'/tests/src/attachment_stubs.php', true).';
                 register_shutdown_function(function() {
                     register_shutdown_function(function() {
                         echo "\nAfterwards: ", memory_get_peak_usage(true), " ", ini_get("memory_limit");
                     });
                 });
                 $before = memory_get_usage(true);
                 echo "Before: $before\n";
                 Markup::outside(function() {
                     Markup::once("test", "one", function($text) {
                         for ($parts = array(); ; $parts[] = str_repeat($text, 100000));
                     });
                 });';
        $page = shell_exec(escapeshellarg(PHP_BINARY).' -d display_errors=1 -d log_errors=0 -d memory_limit=128M -r '.escapeshellarg($code).' 2>&1');

        $this->assertStringContainsString('Allowed memory size', $page);
        $this->assertMatchesRegularExpression('/^Before: (\d+)$.*^Afterwards: (\d+) 128M$/ms', $page);
        preg_match('/^Before: (\d+)$.*^Afterwards: (\d+) /ms', $page, $match);
        $this->assertLessThanOrEqual((int) $match[1] + \Markup::MEMORY + 2097152, (int) $match[2]);
        $this->assertLessThan(64 * 1048576, (int) $match[2]);
        $this->assertCount(1, self::files('.tried'));
    }

    public function testALongTextIsMarkedUpAsBefore(): void {
        $text = str_repeat("Some *words* and a [link](https://example.com/) with `code`.\n\n- one\n- two\n\n> A quote.\n\n", 750);
        $this->assertGreaterThan(60000, strlen($text));
        $expected = \Michelf\MarkdownExtra::defaultTransform($text);

        foreach (['128M', '-1'] as $limit) {
            ini_set('memory_limit', $limit);
            $html = $this->mark("$limit $text", function($text) use (&$during) {
                $during = ini_parse_quantity(ini_get('memory_limit'));
                return \Michelf\MarkdownExtra::defaultTransform(substr($text, strpos($text, ' ') + 1));
            });

            $this->assertSame($expected, $html, "With a limit of $limit.");
            $this->assertSame($limit, ini_get('memory_limit'), 'The limit is given back.');
            $this->assertGreaterThan(memory_get_usage(true) + \Markup::MEMORY, $during);
            $this->assertLessThanOrEqual(memory_get_usage(true) + \Markup::MEMORY + \Markup::MEMORY_PER_BYTE * strlen($text) + 4194304, $during);
        }
    }

    public function testALowerLimitIsKept(): void {
        $limit = (string) (memory_get_usage(true) + 8388608);
        ini_set('memory_limit', $limit);
        $this->mark('one', function($text) use (&$during) {
            $during = ini_get('memory_limit');
            throw new \RuntimeException;
        });

        $this->assertSame($limit, $during);
        $this->assertSame($limit, ini_get('memory_limit'));
    }

    public function testPlainHtmlShowsTheTextAsItIs(): void {
        $this->assertSame("<p>&lt;b onclick=x&gt; &amp; &lt;i&gt;\n*two*</p>\n\n<p>\"three\"</p>\n",
                          plain_html("\r\n<b onclick=x> & &lt;i>\r\n*two*\r\n \t\r\n\r\n\"three\"\n\n"));
        $this->assertStringContainsString('caf', plain_html("caf\xE9"));
    }
}
