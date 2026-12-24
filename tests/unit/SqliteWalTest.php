<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * SQL::connect() opens a SQLite database in WAL mode with a busy timeout, so
 * a read doesn't wait for another process's write and a second writer waits
 * for the first instead of failing. Each test runs in its own process, on a
 * database file in the system's temporary folder.
 */
#[RunTestsInSeparateProcesses]
#[RequiresPhpExtension('pdo_sqlite')]
final class SqliteWalTest extends UnitTestCase {
    private string $file;

    protected function setUp(): void {
        $level = error_reporting(E_ALL & ~E_DEPRECATED);
        self::load('class/Model.php');
        require_once __DIR__.'/../src/attachment_stubs.php';
        self::load('class/SQL.php');
        error_reporting($level);

        $this->file = tempnam(sys_get_temp_dir(), 'chyrp-wal-');
        \Config::current()->sql = ['adapter' => 'sqlite', 'database' => $this->file, 'prefix' => ''];
        \SQL::current()->connect();
    }

    protected function tearDown(): void {
        foreach (['', '-wal', '-shm'] as $suffix)
            if (file_exists($this->file.$suffix))
                unlink($this->file.$suffix);
    }

    private static function pragma(string $name): string {
        return (string) \SQL::current()->db->query("PRAGMA $name")->fetchColumn();
    }

    public function testTheDatabaseIsInWalModeWithABusyTimeout(): void {
        $this->assertSame('wal', self::pragma('journal_mode'));
        $this->assertSame('60000', self::pragma('busy_timeout'));
        $this->assertSame('1', self::pragma('synchronous'));

        $other = new \PDO('sqlite:'.$this->file);
        $this->assertSame('wal', $other->query('PRAGMA journal_mode')->fetchColumn());
    }

    public function testAReadDoesNotWaitForAWriteAndASecondWriterWaits(): void {
        $sql = \SQL::current();
        $sql->query('CREATE TABLE notes (body VARCHAR(32))');
        $sql->insert('notes', ['body' => 'first']);

        $code = '$db = new PDO("sqlite:".$argv[1]);'.
                '$db->exec("BEGIN EXCLUSIVE");'.
                '$db->exec("INSERT INTO notes (body) VALUES (\'held\')");'.
                'echo "locked\n";'.
                'usleep(1000000);'.
                '$db->exec("COMMIT");';
        $writer = proc_open([PHP_BINARY, '-r', $code, $this->file], [1 => ['pipe', 'w']], $pipes);
        $this->assertSame("locked\n", fgets($pipes[1]));

        $start = microtime(true);
        $this->assertSame(1, $sql->count('notes'));
        $this->assertLessThan(0.5, microtime(true) - $start, "A read waited for another process's write.");

        $start = microtime(true);
        $sql->insert('notes', ['body' => 'second']);
        $this->assertGreaterThan(0.5, microtime(true) - $start, "A second writer didn't wait for the first.");

        fclose($pipes[1]);
        $this->assertSame(0, proc_close($writer));
        $this->assertSame(3, $sql->count('notes'));
    }
}
