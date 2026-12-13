<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;

/** The Comments and Tags import hooks query the importer's mysqli connection, with IDs cast to integers. */
final class ImportHooksTest extends UnitTestCase
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        $level = error_reporting(E_ALL & ~E_DEPRECATED);
        self::load("class/Model.php");
        self::load("class/Modules.php");
        require_once realpath(self::ROOT."/modules/comments/comments.php");
        require_once realpath(self::ROOT."/modules/tags/tags.php");
        error_reporting($level);
    }

    protected function tearDown(): void
    {
        unset($_POST['prefix']);
    }

    private static function post(): object
    {
        return (object) array("id" => 7);
    }

    public function testTextpatternCommentsAreReadFromTheSourceConnection(): void
    {
        $_POST['prefix'] = "txp'";
        $link = new FakeSourceDb();
        \Comments::import_textpattern_post(array("ID" => "5 OR 1=1"), self::post(), $link);

        $this->assertSame(array("SELECT * FROM txp\\'txp_discuss WHERE parentid = 5 ORDER BY discussid ASC"), $link->queries);
    }

    public function testMovableTypeCommentsAreReadFromTheSourceConnection(): void
    {
        $link = new FakeSourceDb();
        \Comments::import_movabletype_post(array("entry_id" => "5 OR 1=1"), self::post(), $link);

        $this->assertSame(array("SELECT * FROM mt_comment WHERE comment_entry_id = 5 ORDER BY comment_id ASC"), $link->queries);
    }

    public function testMovableTypeTagsAreReadFromTheSourceConnection(): void
    {
        $link = new FakeSourceDb(array(array(array("objecttag_tag_id" => "3 OR 1=1")), array()));
        $tags = (new \ReflectionClass(\Tags::class))->newInstanceWithoutConstructor();
        $tags->import_movabletype_post(array("entry_id" => "5 OR 1=1"), self::post(), $link);

        $this->assertSame(array("SELECT * FROM mt_objecttag WHERE objecttag_object_id = 5 ORDER BY objecttag_object_id ASC",
                                "SELECT tag_name, tag_n8d_id FROM mt_tag WHERE tag_id = 3"), $link->queries);
    }

    public function testMovableTypeEntryWithoutTagsStopsAfterOneQuery(): void
    {
        $link = new FakeSourceDb();
        $tags = (new \ReflectionClass(\Tags::class))->newInstanceWithoutConstructor();
        $tags->import_movabletype_post(array("entry_id" => "9"), self::post(), $link);

        $this->assertCount(1, $link->queries);
    }
}

/** Stands in for the mysqli connection to the source database: records queries and returns canned rows, one result per query. */
final class FakeSourceDb
{
    public array $queries = array();
    public string $error = "";

    public function __construct(private array $results = array()) {}

    public function real_escape_string(string $value): string
    {
        return addslashes($value);
    }

    public function query(string $sql): FakeSourceResult
    {
        $this->queries[] = $sql;
        return new FakeSourceResult(array_shift($this->results) ?? array());
    }
}

final class FakeSourceResult
{
    public int $num_rows;

    public function __construct(private array $rows)
    {
        $this->num_rows = count($rows);
    }

    public function fetch_assoc(): ?array
    {
        return array_shift($this->rows);
    }

    public function fetch_row(): ?array
    {
        $row = array_shift($this->rows);
        return $row === null ? null : array_values($row);
    }
}
