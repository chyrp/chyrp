<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Group::delete() on an in-memory SQLite database removes the group's
 * permissions with it. Each test runs in its own process with the real Group
 * model and the Attachments stand-ins (attachment_stubs.php) for the rest.
 */
#[RunTestsInSeparateProcesses]
#[RequiresPhpExtension('pdo_sqlite')]
final class GroupDeleteTest extends UnitTestCase {
    protected function setUp(): void {
        $level = error_reporting(E_ALL & ~E_DEPRECATED);
        self::load('class/Model.php');
        self::load('model/Group.php');
        require_once __DIR__.'/../src/attachment_stubs.php';
        self::load('class/SQL.php');
        error_reporting($level);

        $sql = \SQL::current();
        $sql->connect();
        $sql->query('CREATE TABLE groups (id INTEGER PRIMARY KEY AUTOINCREMENT, name VARCHAR(100))');
        $sql->query('CREATE TABLE permissions (id VARCHAR(100), name VARCHAR(100), group_id INTEGER)');
        $sql->query('CREATE TABLE users (id INTEGER PRIMARY KEY, group_id INTEGER)');
        foreach (['view_site' => 'View Site', 'edit_user' => 'Edit Users'] as $id => $name)
            $sql->insert('permissions', ['id' => $id, 'name' => $name, 'group_id' => 0]);
    }

    public function testDeletingAGroupRemovesItsPermissions(): void {
        $kept = \Group::add('Kept', ['view_site']);
        $deleted = \Group::add('Deleted', ['view_site', 'edit_user']);

        \Group::delete($deleted->id);

        $sql = \SQL::current();
        $this->assertSame(0, (int) $sql->count('permissions', ['group_id' => $deleted->id]));
        $this->assertSame(1, (int) $sql->count('permissions', ['group_id' => $kept->id]));
        $this->assertSame(2, (int) $sql->count('permissions', ['group_id' => 0]));
    }
}
