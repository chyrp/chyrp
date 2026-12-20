<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * SQL::update() changes a column it also filters on, keeps the caller's
 * parameters, and builds other updates as before. The updates run on an
 * in-memory SQLite database, in a process of their own with the Attachments
 * stand-ins (attachment_stubs.php).
 */
#[RunTestsInSeparateProcesses]
#[RequiresPhpExtension('pdo_sqlite')]
final class SqlUpdateTest extends UnitTestCase {
    protected function setUp(): void {
        $level = error_reporting(E_ALL & ~E_DEPRECATED);
        self::load('class/Model.php');
        require_once __DIR__.'/../src/attachment_stubs.php';
        self::load('class/SQL.php');
        error_reporting($level);

        $sql = \SQL::current();
        $sql->connect();
        $sql->adapter = 'sqlite';
        $sql->query('CREATE TABLE __things (id INTEGER PRIMARY KEY, owner INTEGER, title VARCHAR(50))');
        foreach ([[1, 2, 'one'], [2, 2, 'two'], [3, 3, 'three']] as [$id, $owner, $title])
            $sql->insert('things', ['id' => $id, 'owner' => $owner, 'title' => $title]);
    }

    /** @return array<int, int> Each thing's owner, by id. */
    private static function owners(): array {
        $owners = [];
        foreach (\SQL::current()->select('things', 'id, owner', [], 'id')->fetchAll() as $row)
            $owners[(int) $row['id']] = (int) $row['owner'];
        return $owners;
    }

    public function testAColumnCanBeChangedWhereItIsAlsoTheCondition(): void {
        \SQL::current()->update('things', ['owner' => 2], ['owner' => 5]);
        $this->assertSame([1 => 5, 2 => 5, 3 => 3], self::owners());

        \SQL::current()->update('things', ['owner' => 5, 'title' => 'one'], ['owner' => 0, 'title' => 'first']);
        $this->assertSame([1 => 0, 2 => 5, 3 => 3], self::owners());
        $this->assertSame('first', \SQL::current()->select('things', 'title', ['id' => 1])->fetchColumn());
    }

    public function testTheCallersParametersAreKept(): void {
        \SQL::current()->update('things', ['owner = :owner'], ['owner' => 7], [':owner' => 3]);
        $this->assertSame([1 => 2, 2 => 2, 3 => 7], self::owners());

        \SQL::current()->update('things', ['id' => 1], ['owner' => ':new'], [':new' => 9]);
        $this->assertSame([1 => 9, 2 => 2, 3 => 7], self::owners());
    }

    public function testNullAndEmptyStringAreDistinct(): void {
        $sql = \SQL::current();
        $sql->update('things', ['id' => 1], ['owner' => null, 'title' => '']);
        $row = $sql->select('things', 'owner, title', ['id' => 1])->fetch();
        $this->assertNull($row['owner']);
        $this->assertSame('', $row['title']);
    }

    public function testOtherUpdatesAreBuiltAsBefore(): void {
        $params = [];
        $this->assertSame("UPDATE __things\nSET title = :title,\n    owner = :owner\nWHERE (__things.id = :id)",
                          \QueryBuilder::build_update('things', ['id' => 1], ['title' => 'new', 'owner' => 4], $params));
        $this->assertEquals([':id' => 1, ':title' => 'new', ':owner' => 4], $params);

        $params = [];
        $this->assertSame("UPDATE __things\nSET title = :title\n",
                          \QueryBuilder::build_update('things', [], ['title' => 'all'], $params));
        $this->assertSame([':title' => 'all'], $params);
    }
}
