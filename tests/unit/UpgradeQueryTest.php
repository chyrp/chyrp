<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * While upgrading, SQL::query() returns false for a statement that fails, as
 * upgrade.php's steps expect, also when the failure only comes at execute()
 * (which is where PostgreSQL reports errors). Each test runs in its own
 * process, with UPGRADING on and the Attachments stand-ins.
 */
#[RunTestsInSeparateProcesses]
#[RequiresPhpExtension('pdo_sqlite')]
final class UpgradeQueryTest extends UnitTestCase {
    protected function setUp(): void {
        define('UPGRADING', true);
        $level = error_reporting(E_ALL & ~E_DEPRECATED);
        self::load('class/Model.php');
        require_once __DIR__.'/../src/attachment_stubs.php';
        self::load('class/SQL.php');
        error_reporting($level);

        \SQL::current()->connect();
        \SQL::current()->query('CREATE TABLE things (id INTEGER PRIMARY KEY)');
        \SQL::current()->query('INSERT INTO things (id) VALUES (1)');
    }

    public function testAStatementThatFailsAtExecuteReturnsFalse(): void {
        $this->assertFalse(\SQL::current()->query('INSERT INTO things (id) VALUES (1)'));
        $this->assertNotFalse(\SQL::current()->query('INSERT INTO things (id) VALUES (2)'));
    }

    public function testAStatementThatFailsAtPrepareReturnsFalse(): void {
        $this->assertFalse(\SQL::current()->query('SHOW COLUMNS FROM things'));
    }
}
