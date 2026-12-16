<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Disabling Categorize removes the categories only when that was asked for.
 * On an in-memory SQLite database, with the Attachments stand-ins
 * (attachment_stubs.php).
 */
#[RunTestsInSeparateProcesses]
#[RequiresPhpExtension('pdo_sqlite')]
final class CategorizeUninstallTest extends UnitTestCase {
    protected function setUp(): void {
        $level = error_reporting(E_ALL & ~E_DEPRECATED);
        self::load('class/Model.php');
        self::load('model/Group.php');
        require_once __DIR__.'/../src/attachment_stubs.php';
        self::load('class/SQL.php');
        if (!class_exists('Modules', false))
            eval('class Modules {}');
        eval('class Route { static function current() { return new self; } function add() {} function remove() {} }');
        require_once self::ROOT.'/modules/categorize/categorize.php';
        error_reporting($level);

        $sql = \SQL::current();
        $sql->connect();
        $sql->query('CREATE TABLE permissions (id VARCHAR(100), name VARCHAR(100), group_id INTEGER)');
        $sql->query('CREATE TABLE post_attributes (post_id INTEGER, name VARCHAR(100), value TEXT)');
        \Categorize::__install();
        $sql->insert('categorize', ['name' => 'Food', 'clean' => 'food', 'show_on_home' => 1]);
        foreach (['category_id' => '1', 'title' => 'Bread'] as $name => $value)
            $sql->insert('post_attributes', ['post_id' => 7, 'name' => $name, 'value' => $value]);
    }

    private static function tables(): int {
        return (int) \SQL::current()->query("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = 'categorize'")->fetchColumn();
    }

    public function testYesRemovesTheCategories(): void {
        \Categorize::__uninstall(true);
        $this->assertSame(0, self::tables());
        $this->assertSame(0, (int) \SQL::current()->count('post_attributes', ['name' => 'category_id']));
        $this->assertSame(1, (int) \SQL::current()->count('post_attributes', ['name' => 'title']));
    }

    public function testNoKeepsThem(): void {
        \Categorize::__uninstall(false);
        $this->assertSame(1, (int) \SQL::current()->count('categorize', ['clean' => 'food']));
        $this->assertSame(1, (int) \SQL::current()->count('post_attributes', ['name' => 'category_id']));
    }
}
