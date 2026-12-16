<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** upgrade.php and the modules' upgraders add columns on every database (#652). */
#[RunTestsInSeparateProcesses]
#[RequiresPhpExtension('pdo_sqlite')]
final class UpgradeColumnsTest extends UnitTestCase {
    public static function steps(): array {
        return ['bio' =>                 ['upgrade.php', 'add_user_bio_column', 'users', ['bio' => '']],
                'public' =>              ['upgrade.php', 'pages_public_column', 'pages', ['public' => '1']],
                'parent of a page' =>    ['upgrade.php', 'pages_parent_id_column', 'pages', ['parent_id' => '0']],
                'list order' =>          ['upgrade.php', 'pages_list_order_column', 'pages', ['list_order' => '0']],
                'date of an update' =>   ['modules/comments/upgrades.php', 'remove_signature_add_updated_at', 'comments', ['updated_at' => null]],
                'parent of a comment' => ['modules/comments/upgrades.php', 'add_comment_parent_id_field', 'comments', ['parent_id' => '0']],
                'notify' =>              ['modules/comments/upgrades.php', 'add_comment_notify_field', 'comments', ['notify' => '0']]];
    }

    #[DataProvider('steps')]
    public function testAColumnIsAddedOnce(string $file, string $function, string $table, array $added): void {
        $level = error_reporting(E_ALL & ~E_DEPRECATED);
        self::load('helpers/i18n.php');
        require_once __DIR__.'/../src/upgrade_stubs.php';
        self::load('class/Model.php');
        require_once __DIR__.'/../src/attachment_stubs.php';
        self::load('class/SQL.php');
        error_reporting($level);

        $this->assertSame(1, preg_match("/^    function $function\(\) \{.+?^    \}$/ms", file_get_contents(self::ROOT.'/'.$file), $code));
        eval($code[0]);

        $sql = \SQL::current();
        $sql->connect();
        $sql->query("CREATE TABLE __$table (id INTEGER PRIMARY KEY)");
        $sql->query("INSERT INTO __$table (id) VALUES (1)");

        ob_start();
        $function();
        $first = ob_get_clean();
        ob_start();
        $function();
        $second = ob_get_clean();

        $this->assertStringEndsWith(" done\n", $first);
        $this->assertSame('', $second);
        $row = $sql->query("SELECT * FROM __$table")->fetch();
        $this->assertSame(['id' => '1'] + $added, array_map(fn($value) => $value === null ? null : (string) $value, $row));
    }

    public function testNoStepNeedsMySQL(): void {
        $files = array_merge([self::ROOT.'/upgrade.php'], glob(self::ROOT.'/{modules,feathers}/*/upgrades.php', GLOB_BRACE));
        foreach ($files as $file)
            $this->assertDoesNotMatchRegularExpression('/ALTER TABLE[^"\']+ADD[^;]+ AFTER /', file_get_contents($file), $file);
    }
}
