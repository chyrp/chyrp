<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The installer and upgrader learn that MySQL can't be reached from connect()'s
 * answer and SQL::$error, also on PHP versions where MySQLi throws.
 */
#[RunTestsInSeparateProcesses]
#[RequiresPhpExtension('mysqli')]
final class SqlConnectTest extends UnitTestCase {
    public function testAnUnreachableServerIsReported(): void {
        require_once __DIR__.'/../src/upgrade_stubs.php';
        \Config::current()->sql = ['adapter' => 'mysql', 'host' => 'db.invalid', 'username' => 'user',
                                   'password' => 'password', 'database' => 'chyrp', 'prefix' => ''];
        self::load('class/SQL.php');

        $sql = \SQL::current();
        $this->assertFalse($sql->connect(true));
        $this->assertNotSame('', (string) $sql->error);
        $this->assertFalse($sql->connected);
    }
}
