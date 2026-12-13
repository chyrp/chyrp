<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * SQL on an in-memory SQLite database: connecting, the date functions SQLite
 * lacks, and Query::fetchAll() raise no deprecations. Each test runs in its own
 * process with the Attachments stand-ins (attachment_stubs.php).
 */
#[RunTestsInSeparateProcesses]
#[RequiresPhpExtension('pdo_sqlite')]
final class SqliteConnectionTest extends UnitTestCase {
    private array $deprecations = [];

    protected function setUp(): void {
        $level = error_reporting(E_ALL & ~E_DEPRECATED);
        self::load('class/Model.php');
        require_once __DIR__.'/../src/attachment_stubs.php';
        self::load('class/SQL.php');
        error_reporting($level);

        set_error_handler(function (int $errno, string $message): bool {
            $this->deprecations[] = $message;
            return true;
        }, E_DEPRECATED);
    }

    protected function tearDown(): void {
        restore_error_handler();
    }

    public function testConnectingAndFetchingRaiseNoDeprecations(): void {
        $sql = \SQL::current();
        $sql->connect();
        $row = $sql->query("SELECT YEAR('2026-05-06 07:08:09') AS year, MONTH('2026-05-06 07:08:09') AS month,
                                   DAY('2026-05-06 07:08:09') AS day, HOUR('2026-05-06 07:08:09') AS hour,
                                   MINUTE('2026-05-06 07:08:09') AS minute, SECOND('2026-05-06 07:08:09') AS second")
                   ->fetchAll();

        $this->assertEquals([['year' => 2026, 'month' => 5, 'day' => 6, 'hour' => 7, 'minute' => 8, 'second' => 9]], $row);
        $this->assertSame([], $this->deprecations);
    }
}
