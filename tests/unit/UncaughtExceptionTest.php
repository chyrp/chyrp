<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;

/** Exceptions that nothing catches are logged, and the page has their details only with DEBUG. */
final class UncaughtExceptionTest extends UnitTestCase {
    private const TEXT = "Chyrp couldn't answer this request. The details are in the server's error log.";

    /**
     * Runs code in its own PHP process, because error() exits, and from a file, because PHP's -r option calls no exception
     * handler. Returns what it printed and what it logged.
     */
    private function runCode(string $code, array $constants = []): array {
        $log = tempnam(sys_get_temp_dir(), 'chyrp');
        $file = tempnam(sys_get_temp_dir(), 'chyrp');
        $constants += ['MAIN_DIR' => realpath(self::ROOT), 'INCLUDES_DIR' => realpath(self::ROOT.'/includes'), 'DEBUG' => false,
                       'UPGRADING' => false, 'TESTER' => true, 'USE_ZLIB' => false];
        $setup = '<?php foreach ('.var_export($constants, true).' as $name => $value) define($name, $value); '.
                 'require INCLUDES_DIR."/helpers.php"; set_exception_handler("uncaught_exception"); ob_start(); ';
        $options = ['error_reporting='.(E_ALL & ~E_DEPRECATED), 'display_errors=1', 'log_errors=1', 'error_log='.$log];
        $command = escapeshellarg(PHP_BINARY).' -d '.implode(' -d ', array_map('escapeshellarg', $options));
        try {
            file_put_contents($file, $setup.$code);
            exec($command.' '.escapeshellarg($file).' 2>&1', $printed);
            return [implode("\n", $printed), file_get_contents($log)];
        } finally {
            unlink($log);
            unlink($file);
        }
    }

    public function testTheDetailsAreOnlyLogged(): void {
        [$page, $log] = $this->runCode('echo "half a page"; $_SERVER["REQUEST_URI"] = "/probe"; throw new PDOException("first\nsecond line");');

        $this->assertSame('ERROR: '.self::TEXT, $page);
        $this->assertStringContainsString('Chyrp uncaught exception: PDOException: first second line in ', $log);
        $this->assertStringContainsString('(/probe)', $log);
        $this->assertSame(1, substr_count($log, "\n"));
    }

    public function testDebuggingShowsTheDetails(): void {
        [$page] = $this->runCode('throw new TypeError("a <b>probe</b>");', ['DEBUG' => true]);

        $this->assertSame('ERROR: TypeError: a &lt;b&gt;probe&lt;/b&gt;', $page);
    }

    public function testAnExceptionOnTheErrorPageEndsIt(): void {
        $code = 'class Config { static function current() { throw new Exception("second_probe"); } } throw new Error("first_probe");';
        [$page, $log] = $this->runCode($code, ['TESTER' => false, 'AJAX' => false, 'ADMIN' => true]);

        $this->assertSame(self::TEXT, $page);
        $this->assertStringContainsString('first_probe', $log);
        $this->assertStringContainsString('second_probe', $log);
    }
}
