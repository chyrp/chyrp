<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Group::add_permission() on an in-memory SQLite database gives a newly
 * registered permission to the groups that can both enable extensions and
 * edit groups, and only to them. Each test runs in its own process with the real Group model and
 * the Attachments stand-ins (attachment_stubs.php) for the rest.
 */
#[RunTestsInSeparateProcesses]
#[RequiresPhpExtension('pdo_sqlite')]
final class GroupPermissionTest extends UnitTestCase {
    private array $groups = [];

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
        $sql->query('CREATE TABLE permissions (id VARCHAR(100), name VARCHAR(100), group_id INTEGER, PRIMARY KEY (id, group_id))');
        foreach (['view_site' => 'View Site', 'toggle_extensions' => 'Toggle Extensions', 'edit_group' => 'Edit Groups',
                  'change_settings' => 'Change Settings'] as $id => $name)
            $sql->insert('permissions', ['id' => $id, 'name' => $name, 'group_id' => 0]);

        foreach (['Admin' => ['view_site', 'toggle_extensions', 'edit_group', 'change_settings'],
                  'Manager' => ['view_site', 'toggle_extensions', 'edit_group'], 'Toggler' => ['view_site', 'toggle_extensions'],
                  'Editor' => ['view_site', 'edit_group'], 'Settings' => ['view_site', 'change_settings'],
                  'Guest' => ['view_site']] as $name => $permissions)
            $this->groups[$name] = (int) \Group::add($name, $permissions)->id;
    }

    private function holders(string $permission): array {
        $rows = \SQL::current()->select('permissions', 'group_id', ['id' => $permission], 'group_id ASC')->fetchAll();
        return array_map(fn ($row) => (int) $row['group_id'], $rows);
    }

    public function testANewPermissionGoesToGroupsThatCanEnableExtensionsAndEditGroups(): void {
        \Group::add_permission('submit_article', 'Submit Articles');
        $this->assertSame([0, $this->groups['Admin'], $this->groups['Manager']], $this->holders('submit_article'));
    }

    public function testAttachmentsGivesItsPermissionOnceToEachGroup(): void {
        require_once self::ROOT.'/modules/attachments/attachments.php';
        \Attachments::add_permission();
        $this->assertSame([0, $this->groups['Admin'], $this->groups['Manager'], $this->groups['Settings']], $this->holders('manage_attachments'));
    }

    public function testAnExistingPermissionIsLeftAsItIs(): void {
        \Group::add_permission('submit_article', 'Submit Articles');
        \SQL::current()->delete('permissions', ['id' => 'submit_article', 'group_id' => $this->groups['Manager']]);

        \Group::add_permission('submit_article', 'Submit Articles');
        $this->assertSame([0, $this->groups['Admin']], $this->holders('submit_article'));
    }
}
