<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Disabling a bundled module keeps its settings and the permissions groups have from it, and enabling it again leaves
 * them alone, unless its data is to be deleted (#725). On an in-memory SQLite database, with the Attachments stand-ins
 * (attachment_stubs.php).
 */
#[RunTestsInSeparateProcesses]
#[RequiresPhpExtension('pdo_sqlite')]
final class KeepModuleDataTest extends UnitTestCase {
    /** Every bundled module that has something to remove, with the number of settings and permissions it adds. */
    public static function modules(): array {
        return ['aggregator' => ['aggregator', 4, 3], 'attachments' => ['attachments', 3, 1], 'cacher' => ['cacher', 3, 0],
                'categorize' => ['categorize', 0, 1], 'comments' => ['comments', 8, 7], 'emailblog' => ['emailblog', 7, 0],
                'likes' => ['likes', 1, 2], 'recaptcha' => ['recaptcha', 3, 0], 'submission' => ['submission', 0, 1]];
    }

    private static function start(string $module): void {
        $level = error_reporting(E_ALL & ~E_DEPRECATED);
        self::load('class/Model.php');
        self::load('model/Group.php');
        require_once __DIR__.'/../src/attachment_stubs.php';
        self::load('class/SQL.php');
        eval('class Route { static function current() { return new self; } function add() {} function remove() {} }');
        require_once self::ROOT."/modules/$module/$module.php";
        error_reporting($level);

        $sql = \SQL::current();
        $sql->connect();
        $sql->query('CREATE TABLE permissions (id VARCHAR(100), name VARCHAR(100), group_id INTEGER)');
        $sql->query('CREATE TABLE post_attributes (post_id INTEGER, name VARCHAR(100), value TEXT)');
    }

    private static function permissions(): array {
        return \SQL::current()->query('SELECT id, group_id FROM permissions ORDER BY id, group_id')->fetchAll(\PDO::FETCH_NUM);
    }

    #[DataProvider('modules')]
    public function testOnlyDeletingTheDataRemovesSettingsAndPermissions(string $module, int $settings, int $permissions): void {
        self::start($module);
        $before = get_object_vars(\Config::current());

        $module::__install();
        $added = array_keys(array_diff_key(get_object_vars(\Config::current()), $before));
        $this->assertCount($settings, $added);
        $this->assertCount($permissions, self::permissions());

        foreach ($added as $setting)
            \Config::current()->set($setting, "chosen $setting");
        foreach (array_slice(self::permissions(), 0, 2) as [$id])
            \SQL::current()->insert('permissions', ['id' => $id, 'name' => $id, 'group_id' => 7]);

        $chosen = get_object_vars(\Config::current());
        $granted = self::permissions();

        $module::__uninstall(false);
        $this->assertSame($chosen, get_object_vars(\Config::current()), 'Keep Data removed settings.');
        $this->assertSame($granted, self::permissions(), 'Keep Data removed permissions.');

        $module::__install();
        $this->assertSame($chosen, get_object_vars(\Config::current()), 'Enabling the module again changed settings.');
        $this->assertSame($granted, self::permissions(), 'Enabling the module again changed permissions.');

        $module::__uninstall(true);
        $this->assertSame($before, get_object_vars(\Config::current()), 'Delete Data left settings.');
        $this->assertSame([], self::permissions(), 'Delete Data left permissions.');
    }

    public function testEveryModuleWithSomethingToRemoveIsListed(): void {
        $found = [];
        foreach (glob(self::ROOT.'/modules/*/*.php') as $file)
            if (!str_starts_with(basename(dirname($file)), 'test_') and
                preg_match('/->remove\(["\']\w+["\']\)|->remove\(\$setting\)|remove_permission\(/', file_get_contents($file)))
                $found[] = basename(dirname($file));

        $this->assertSame(array_keys(self::modules()), array_values(array_unique($found)));
    }
}
