<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * fetch_url() and get_remote() against PHP's built-in server on a loopback
 * port (fetch_router.php), and no $http_response_header deprecation when
 * helpers.php and the Aggregator module are compiled. Each test runs in its
 * own process.
 */
#[RunTestsInSeparateProcesses]
final class FetchUrlTest extends UnitTestCase {
    private static array $deprecations = [];
    private static $server;
    private static string $base;

    private static function collectDeprecations(): void {
        set_error_handler(function (int $errno, string $message, string $file): bool {
            if (strpos($message, 'http_response_header') !== false)
                self::$deprecations[] = basename($file).': '.$message;
            return true;
        }, E_DEPRECATED);
    }

    public static function setUpBeforeClass(): void {
        self::collectDeprecations();
        parent::setUpBeforeClass();
        restore_error_handler();
    }

    protected function setUp(): void {
        self::collectDeprecations();
        foreach (['DEBUG', 'UPGRADING', 'INSTALLING', 'XML_RPC', 'ADMIN', 'AJAX'] as $constant)
            if (!defined($constant))
                define($constant, false);
        if (!defined('CHYRP_VERSION'))
            define('CHYRP_VERSION', 'test');
        self::load('class/Model.php');
        require_once __DIR__.'/../src/attachment_stubs.php';
        require_once self::ROOT.'/modules/aggregator/aggregator.php';
        restore_error_handler();

        $probe = stream_socket_server('tcp://127.0.0.1:0');
        $port = (int) substr(strrchr(stream_socket_get_name($probe, false), ':'), 1);
        fclose($probe);

        self::$base = "http://127.0.0.1:$port";
        self::$server = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", __DIR__.'/../src/fetch_router.php'],
                                  [['file', '/dev/null', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']], $pipes);
        $this->assertNotFalse(self::$server, "PHP's built-in server didn't start.");

        for ($i = 0; $i < 50 and !($up = @fsockopen('127.0.0.1', $port)); $i++)
            usleep(100000);
        $this->assertNotFalse($up, "PHP's built-in server isn't answering on port $port.");
    }

    protected function tearDown(): void {
        proc_terminate(self::$server);
        proc_close(self::$server);
    }

    public function testCompilingRaisesNoDeprecation(): void {
        $this->assertSame([], self::$deprecations);
    }

    public function testFetchUrlReturnsTheBodyAndHeaders(): void {
        [$content, $headers] = fetch_url(self::$base.'/');
        $this->assertSame('hello', $content);
        $this->assertStringContainsString(' 200 ', $headers[0]);
        $this->assertContains('X-Chyrp-Test: found', $headers);
    }

    public function testFetchUrlKeepsTheHeadersOfAnError(): void {
        [$content, $headers] = fetch_url(self::$base.'/missing',
                                         stream_context_create(['http' => ['ignore_errors' => true]]));
        $this->assertSame('gone', $content);
        $this->assertStringContainsString(' 404 ', $headers[0]);
    }

    public function testFetchUrlFollowsRedirectsAndKeepsEveryResponsesHeaders(): void {
        [$content, $headers] = fetch_url(self::$base.'/redirect');
        $this->assertSame('hello', $content);
        $this->assertStringContainsString(' 302 ', $headers[0]);
        $this->assertContains('X-Chyrp-Test: redirect', $headers);
        $this->assertContains('X-Chyrp-Test: found', $headers);
    }

    public function testFetchUrlOfAnUnreachableAddressIsFalse(): void {
        $this->assertSame([false, []], fetch_url('http://127.0.0.1:1/'));
    }

    public function testGetRemote(): void {
        $this->assertSame('hello', get_remote(self::$base.'/'));
        $this->assertSame('Server returned a message: HTTP/1.1 404 Not Found', get_remote(self::$base.'/missing'));
    }
}
