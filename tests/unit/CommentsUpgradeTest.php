<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** The Comments module's upgrader gives every trackback and pingback its type, also when it's repeated. */
#[RunTestsInSeparateProcesses]
#[RequiresPhpExtension('pdo_sqlite')]
final class CommentsUpgradeTest extends UnitTestCase {
    protected function setUp(): void {
        $level = error_reporting(E_ALL & ~E_DEPRECATED);
        self::load('helpers/i18n.php');
        require_once __DIR__.'/../src/upgrade_stubs.php';
        self::load('class/Model.php');
        require_once __DIR__.'/../src/attachment_stubs.php';
        self::load('class/SQL.php');
        error_reporting($level);

        \SQL::current()->connect();
        \SQL::current()->query('CREATE TABLE __comments (id INTEGER PRIMARY KEY, status VARCHAR(32), author_ip VARCHAR(45), updated_at DATETIME, parent_id INTEGER, notify INTEGER)');
        foreach (['approved', 'denied', 'spam', 'trackback', 'pingback'] as $status)
            \SQL::current()->insert('comments', ['status' => $status, 'author_ip' => '']);
    }

    private static function types(): array {
        return array_column(\SQL::current()->select('comments', ['status', 'type'], null, 'id ASC')->fetchAll(), 'type', 'status');
    }

    private static function printed(callable $step): string {
        ob_start();
        $step();

        return ob_get_clean();
    }

    public function testPingsGetTheirTypeAndRepeatingChangesNothing(): void {
        $types = ['approved' => 'comment', 'denied' => 'comment', 'spam' => 'comment', 'trackback' => 'trackback', 'pingback' => 'pingback'];

        $output = self::printed(fn() => require self::ROOT.'/modules/comments/upgrades.php');
        $this->assertSame(3, substr_count($output, 'done'));
        $this->assertStringNotContainsString('failed', $output);
        $this->assertSame($types, self::types());
        $this->assertTrue(\Config::get('hold_pings'));

        \SQL::current()->update('comments', ['status' => 'pingback'], ['status' => 'denied']);
        $this->assertSame('', self::printed(add_comment_type_field(...)));
        $this->assertSame(1, (int) \SQL::current()->count('comments', ['status' => 'denied', 'type' => 'pingback']), 'A held pingback lost its type.');

        \SQL::current()->update('comments', ['status' => 'trackback'], ['type' => 'comment']);
        $this->assertSame(1, substr_count(self::printed(add_comment_type_field(...)), 'done'));
        $this->assertSame('trackback', self::types()['trackback']);
    }
}
