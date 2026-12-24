<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * upgrade.php says whether a SQLite database is in WAL mode, and tries again
 * to switch one that other requests were reading when it connected (#816).
 */
#[RunTestsInSeparateProcesses]
#[RequiresPhpExtension('pdo_sqlite')]
final class UpgradeWalTest extends UnitTestCase {
    private string $file;

    protected function setUp(): void {
        $level = error_reporting(E_ALL & ~E_DEPRECATED);
        self::load('helpers/i18n.php');
        require_once __DIR__.'/../src/upgrade_stubs.php';
        self::load('class/Model.php');
        require_once __DIR__.'/../src/attachment_stubs.php';
        self::load('class/SQL.php');
        error_reporting($level);

        $this->assertSame(1, preg_match('/^    function sqlite_wal_mode\(\) \{.+?^    \}$/ms', file_get_contents(self::ROOT.'/upgrade.php'), $code));
        eval($code[0]);

        $this->file = tempnam(sys_get_temp_dir(), 'chyrp-upgrade-wal-');
        \Config::current()->sql = ['adapter' => 'sqlite', 'database' => $this->file, 'prefix' => ''];
    }

    protected function tearDown(): void {
        foreach (['', '-wal', '-shm'] as $suffix)
            if (file_exists($this->file.$suffix))
                unlink($this->file.$suffix);
    }

    private static function step(): string {
        ob_start();
        sqlite_wal_mode();
        return ob_get_clean();
    }

    public function testADatabaseInWalModeIsReported(): void {
        \SQL::current()->connect();
        $this->assertSame("Checking that the SQLite database is in WAL mode... done\n", self::step());
        $this->assertSame("Checking that the SQLite database is in WAL mode... done\n", self::step());
    }

    public function testADatabaseThatCouldNotBeSwitchedIsReportedAndTriedAgain(): void {
        $db = new \PDO('sqlite:'.$this->file);
        $db->exec('CREATE TABLE notes (body VARCHAR(32))');
        $db = null;

        $code = '$db = new PDO("sqlite:".$argv[1]);'.
                '$db->beginTransaction();'.
                '$db->query("SELECT COUNT(*) FROM notes")->fetchColumn();'.
                'echo "reading\n";'.
                'usleep(1500000);'.
                '$db->commit();';
        $reader = proc_open([PHP_BINARY, '-r', $code, $this->file], [1 => ['pipe', 'w']], $pipes);
        $this->assertSame("reading\n", fgets($pipes[1]));

        $sql = \SQL::current();
        $sql->connect();
        $this->assertSame("Checking that the SQLite database is in WAL mode... failed\n", self::step());

        fclose($pipes[1]);
        $this->assertSame(0, proc_close($reader));

        $this->assertSame("Checking that the SQLite database is in WAL mode... done\n", self::step());
        $this->assertSame('wal', $sql->db->query('PRAGMA journal_mode')->fetchColumn());
    }
}
