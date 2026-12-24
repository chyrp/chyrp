<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * SQL::connect() opens a SQLite database in WAL mode with a busy timeout, so
 * a read doesn't wait for another process's write and a second writer waits
 * for the first instead of failing. A database that other processes are
 * reading stays in its mode until a later connection, instead of making the
 * connection wait and fail (#816). Each test runs in its own process, on a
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
    }

    protected function tearDown(): void {
        foreach (['', '-wal', '-shm'] as $suffix)
            if (file_exists($this->file.$suffix))
                unlink($this->file.$suffix);
    }

    /** @return array{0: resource, 1: resource} A process that reads the database for a second and a half, and its output. */
    private function reader(): array {
        $code = '$db = new PDO("sqlite:".$argv[1]);'.
                '$db->beginTransaction();'.
                '$db->query("SELECT COUNT(*) FROM notes")->fetchColumn();'.
                'echo "reading\n";'.
                'usleep(1500000);'.
                '$db->commit();';
        $reader = proc_open([PHP_BINARY, '-r', $code, $this->file], [1 => ['pipe', 'w']], $pipes);
        $this->assertSame("reading\n", fgets($pipes[1]));
        return [$reader, $pipes[1]];
    }

    private function rollback_database(): void {
        $db = new \PDO('sqlite:'.$this->file);
        $db->exec('CREATE TABLE notes (body VARCHAR(32))');
        $this->assertSame('delete', $db->query('PRAGMA journal_mode')->fetchColumn());
    }

    private static function pragma(string $name): string {
        return (string) \SQL::current()->db->query("PRAGMA $name")->fetchColumn();
    }

    public function testTheDatabaseIsInWalModeWithABusyTimeout(): void {
        \SQL::current()->connect();
        $this->assertTrue(\SQL::current()->wal_switch);
        $this->assertSame('wal', self::pragma('journal_mode'));
        $this->assertSame('60000', self::pragma('busy_timeout'));
        $this->assertSame('1', self::pragma('synchronous'));

        $other = new \PDO('sqlite:'.$this->file);
        $this->assertSame('wal', $other->query('PRAGMA journal_mode')->fetchColumn());
    }

    public function testAReadDoesNotWaitForAWriteAndASecondWriterWaits(): void {
        $sql = \SQL::current();
        $sql->connect();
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

    public function testAConnectionDoesNotWaitForReadsToSwitch(): void {
        $this->rollback_database();
        [$reader, $output] = $this->reader();

        $sql = \SQL::current();
        $start = microtime(true);
        $sql->connect();
        $this->assertLessThan(1.0, microtime(true) - $start, 'Connecting waited for the other reader.');
        $this->assertFalse($sql->wal_switch);
        $this->assertSame('delete', self::pragma('journal_mode'));
        $this->assertSame('60000', self::pragma('busy_timeout'));
        $this->assertSame(0, $sql->count('notes'));

        fclose($output);
        $this->assertSame(0, proc_close($reader));

        $this->assertTrue($sql->wal());
        $this->assertSame('wal', self::pragma('journal_mode'));
        $this->assertSame('60000', self::pragma('busy_timeout'));
    }

    public function testADatabaseInWalModeIsNotSwitchedAgain(): void {
        $db = new \PDO('sqlite:'.$this->file);
        $this->assertSame('wal', $db->query('PRAGMA journal_mode = WAL')->fetchColumn());
        $db = null;

        \SQL::current()->connect();
        $this->assertNull(\SQL::current()->wal_switch);
        $this->assertNull(\SQL::current()->wal());
        $this->assertSame('wal', self::pragma('journal_mode'));
    }
}
