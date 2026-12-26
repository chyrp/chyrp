<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * upgrade.php adds the permissions to view scheduled posts and pages that aren't public, and gives them
 * to the administrators' groups only (#642).
 */
#[RunTestsInSeparateProcesses]
#[RequiresPhpExtension('pdo_sqlite')]
final class UpgradePermissionsTest extends UnitTestCase {
    private const ADMIN = ['toggle_extensions', 'edit_group', 'view_private'];
    private const GROUPS = [1 => self::ADMIN, 2 => ['view_site', 'view_private'], 3 => ['toggle_extensions', 'edit_group'],
                            4 => ['toggle_extensions', 'view_private'], 5 => ['edit_group', 'view_private'], 6 => [], 7 => self::ADMIN];

    protected function setUp(): void {
        $level = error_reporting(E_ALL & ~E_DEPRECATED);
        self::load('helpers/i18n.php');
        require_once __DIR__.'/../src/upgrade_stubs.php';
        self::load('class/Model.php');
        require_once __DIR__.'/../src/attachment_stubs.php';
        self::load('class/SQL.php');
        error_reporting($level);

        $this->assertSame(1, preg_match('/^    function add_view_permissions\(\) \{.+?^    \}$/ms', self::source('upgrade.php'), $function));
        eval($function[0]);

        \SQL::current()->connect();
        \SQL::current()->query('CREATE TABLE __permissions (id VARCHAR(100), name VARCHAR(100), group_id INTEGER, PRIMARY KEY (id, group_id))');
        foreach (self::GROUPS as $group => $permissions)
            foreach ($permissions as $permission)
                $this->give($permission, $group);
    }

    private static function source(string $file): string {
        return file_get_contents(self::ROOT.'/'.$file);
    }

    private function give(string $permission, int $group): void {
        \SQL::current()->insert('permissions', ['id' => $permission, 'name' => $permission, 'group_id' => $group]);
    }

    private function holders(string $permission): array {
        $rows = \SQL::current()->select('permissions', 'group_id', ['id' => $permission], 'group_id ASC')->fetchAll();
        return array_map(fn($row) => (int) $row['group_id'], $rows);
    }

    private function upgrade(): string {
        ob_start();
        \add_view_permissions();
        return ob_get_clean();
    }

    public function testOnlyAdministratorsGetThem(): void {
        $output = $this->upgrade();

        $this->assertSame([0, 1, 7], $this->holders('view_scheduled'));
        $this->assertSame([0, 1, 7], $this->holders('view_page'));
        $this->assertSame(6, substr_count($output, 'done'));
        $this->assertStringNotContainsString('failed', $output);
        $this->assertSame('View Scheduled Posts', \SQL::current()->select('permissions', 'name', ['id' => 'view_scheduled', 'group_id' => 0])->fetchColumn());
        $this->assertSame('', $this->upgrade(), 'The second run did something.');
    }

    public function testPermissionsThatNoGroupHas(): void {
        $this->give('view_page', 0);
        $this->give('view_scheduled', 0);
        $this->upgrade();

        $this->assertSame([0, 1, 7], $this->holders('view_page'), 'Older upgrades gave it to no group.');
        $this->assertSame([0], $this->holders('view_scheduled'), 'The owner took it from every group.');
    }

    public function testGroupsThatHaveThemStayAsTheyAre(): void {
        foreach (['view_scheduled', 'view_page'] as $permission) {
            $this->give($permission, 0);
            $this->give($permission, 2);
        }

        $this->assertSame('', $this->upgrade());
        $this->assertSame([0, 2], $this->holders('view_scheduled'));
        $this->assertSame([0, 2], $this->holders('view_page'));
    }

    public function testTheUpgraderKnowsEveryPermissionOfANewSite(): void {
        $this->assertSame(1, preg_match('/\$names = array\((.+?)\);/s', self::source('install.php'), $installed));
        $this->assertSame(1, preg_match('/function add_permissions_table\(\).+?\$permissions = array\((.+?)\);/s', self::source('upgrade.php'), $upgraded));
        $this->upgrade();

        $names = fn(string $list) => preg_match_all('/([\'"])(\w+)\1\s*=>\s*([\'"])([^\'"]+)\3/', $list, $match) ? array_combine($match[2], $match[4]) : [];
        $added = \SQL::current()->select('permissions', ['id', 'name'], ['group_id' => 0])->fetchAll();
        $this->assertCount(27, $names($installed[1]));
        $this->assertEquals($names($installed[1]), array_merge($names($upgraded[1]), array_column($added, 'name', 'id')));
    }
}
