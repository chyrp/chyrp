<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;

/** Database errors: the page has details only with DEBUG, the server's error log says what failed. */
final class DatabaseErrorTest extends UnitTestCase {
    private const SQLITE = ['adapter' => 'sqlite', 'database' => ':memory:', 'prefix' => ''];
    private const UNREACHABLE = ['adapter' => 'mysql', 'host' => '127.0.0.1:1', 'username' => 'probe_user', 'password' => 'probe_password',
                                 'database' => 'probe_database', 'prefix' => ''];
    private const UPDATE = '$sql->connect(); $sql->query("CREATE TABLE people (id INTEGER, password TEXT)"); '.
                           '$sql->update("people", array("id" => 1), array("password" => "probe_hash", "absent" => "x")%s);';
    private const TEXT = "The database couldn't answer this request. The details are in the server's error log.";

    /** Runs code in its own PHP process, because error() exits. Returns what it printed and what it logged. */
    private function runCode(array $settings, string $code, array $constants = []): array {
        $log = tempnam(sys_get_temp_dir(), 'chyrp');
        $constants += ['MAIN_DIR' => realpath(self::ROOT), 'INCLUDES_DIR' => realpath(self::ROOT.'/includes'), 'DEBUG' => false,
                       'UPGRADING' => false, 'INSTALLING' => false, 'XML_RPC' => false, 'TESTER' => true, 'USE_ZLIB' => false];
        $setup = 'foreach ('.var_export($constants, true).' as $name => $value) define($name, $value); '.
                 'class Config { public $sql; static function current() { static $config; return $config ??= new self; } } '.
                 'Config::current()->sql = '.var_export($settings, true).'; '.
                 'require INCLUDES_DIR."/helpers.php"; require INCLUDES_DIR."/class/SQL.php"; ob_start(); $sql = SQL::current(); ';
        $options = ['error_reporting='.(E_ALL & ~E_DEPRECATED), 'display_errors=1', 'log_errors=1', 'error_log='.$log];
        $command = escapeshellarg(PHP_BINARY).' -d '.implode(' -d ', array_map('escapeshellarg', $options));
        try {
            exec($command.' -r '.escapeshellarg($setup.$code).' 2>&1', $printed);
            return [implode("\n", $printed), file_get_contents($log)];
        } finally {
            unlink($log);
        }
    }

    #[RequiresPhpExtension('pdo_sqlite')]
    public function testAFailedQueryIsLoggedAndNotShown(): void {
        [$page, $log] = $this->runCode(self::SQLITE, sprintf(self::UPDATE, ''));

        $this->assertSame('ERROR: '.self::TEXT, $page);
        $this->assertStringContainsString('absent', $log);
        $this->assertStringNotContainsString('probe_hash', $log);
    }

    #[RequiresPhpExtension('pdo_sqlite')]
    public function testDebuggingShowsTheDetails(): void {
        [$page] = $this->runCode(self::SQLITE, sprintf(self::UPDATE, ''), ['DEBUG' => true]);

        $this->assertStringContainsString('absent', $page);
        $this->assertStringContainsString('UPDATE', $page);
    }

    #[RequiresPhpExtension('pdo_sqlite')]
    public function testAnErrorOnTheErrorPageEndsIt(): void {
        $code = 'class MainController { static function current() { return new self; } } '.
                'class Visitor { static function current() { SQL::current()->query("SELECT second_probe FROM nowhere"); } } '.
                '$sql->connect(); $sql->query("SELECT first_probe FROM nowhere");';
        [$page, $log] = $this->runCode(self::SQLITE, $code, ['TESTER' => false, 'AJAX' => false, 'ADMIN' => true]);

        $this->assertSame(self::TEXT, $page);
        $this->assertSame(2, substr_count($log, 'Chyrp database error: '));
    }

    #[RequiresPhpExtension('pdo_sqlite')]
    public function testXmlRpcGetsAnExceptionOnceItCanHandleIt(): void {
        $update = sprintf(self::UPDATE, '');
        [$page] = $this->runCode(self::SQLITE, $update, ['XML_RPC' => true]);
        $this->assertSame('ERROR: '.self::TEXT, $page);

        $code = 'class XMLRPC {} try { '.$update.' } catch (Exception $error) { echo "caught"; }';
        [$page] = $this->runCode(self::SQLITE, $code, ['XML_RPC' => true]);
        $this->assertSame('caught', $page);
    }

    #[RequiresPhpExtension('mysqli')]
    public function testAFailedConnectionIsLoggedAndNotShown(): void {
        [$page, $log] = $this->runCode(self::UNREACHABLE, '$sql->connect();');

        $this->assertSame('ERROR: '.self::TEXT, $page);
        $this->assertStringContainsString('Chyrp database error: ', $log);
        $this->assertStringNotContainsString('probe_password', $log);
    }

    #[RequiresPhpExtension('mysqli')]
    public function testCheckingAConnectionReturnsFalse(): void {
        [$page] = $this->runCode(self::UNREACHABLE, 'var_dump($sql->connect(true)); echo $sql->error == "" ? "no message" : "message";');

        $this->assertSame("bool(false)\nmessage", $page);
    }
}
