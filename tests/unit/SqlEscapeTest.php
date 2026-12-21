<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

/** SQL::escape() quotes every string, numeric-looking or not, and leaves only real numbers bare. */
final class SqlEscapeTest extends UnitTestCase {
    private static function sql(string $method): \SQL {
        $level = error_reporting(E_ALL & ~E_DEPRECATED);
        self::load('class/Model.php');
        require_once __DIR__.'/../src/attachment_stubs.php';
        self::load('class/SQL.php');
        error_reporting($level);

        $sql = \SQL::current();
        $sql->method = $method;
        if ($method === 'mysqli') {
            $sql->adapter = 'mysql';
            $sql->db = new class {
                public function escape_string($string) {
                    return addslashes((string) $string);
                }
            };
        } else {
            $sql->adapter = 'sqlite';
            $sql->db = new \PDO('sqlite::memory:');
        }
        return $sql;
    }

    public static function values(): array {
        return array('zero'             => array('0', "'0'"),
                     'zeros'            => array('00', "'00'"),
                     'exponent'         => array('1e3', "'1e3'"),
                     'zero exponent'    => array('0e0', "'0e0'"),
                     'negative zero'    => array('-0', "'-0'"),
                     'decimal'          => array('2531.0', "'2531.0'"),
                     'leading space'    => array(' 1', "' 1'"),
                     'digits'           => array('2531', "'2531'"),
                     'text'             => array('abc', "'abc'"),
                     'empty'            => array('', "''"),
                     'null'             => array(null, "''"),
                     'integer'          => array(5, '5'),
                     'negative integer' => array(-3, '-3'),
                     'float'            => array(1.5, '1.5'),
                     'true'             => array(true, '1'),
                     'false'            => array(false, '0'));
    }

    #[RunInSeparateProcess]
    #[DataProvider('values')]
    public function testMysqliQuotesEveryString(mixed $value, string $expected): void {
        $this->assertSame($expected, self::sql('mysqli')->escape($value));
    }

    #[RunInSeparateProcess]
    #[DataProvider('values')]
    public function testPdoQuotesEveryString(mixed $value, string $expected): void {
        $this->assertSame($expected, self::sql('pdo')->escape($value));
    }

    #[RunInSeparateProcess]
    public function testWithoutQuotesNothingIsAdded(): void {
        $sql = self::sql('mysqli');
        $this->assertSame('0', $sql->escape('0', false));
        $this->assertSame("it\\'s", $sql->escape("it's", false));
    }

    #[RunInSeparateProcess]
    public function testInfiniteFloatIsQuoted(): void {
        $this->assertSame("'INF'", self::sql('mysqli')->escape(INF));
    }

    #[RunInSeparateProcess]
    public function testListsQuoteNumericStringsAndKeepNumbers(): void {
        self::sql('mysqli');
        $this->assertSame("('0', 7, '', 1)", \QueryBuilder::build_list(array('0', 7, null, true)));
    }

    #[RunInSeparateProcess]
    public function testNumericLookingStringsMatchOnlyTheSameText(): void {
        $level = error_reporting(E_ALL & ~E_DEPRECATED);
        self::load('class/Model.php');
        require_once __DIR__.'/../src/attachment_stubs.php';
        self::load('class/SQL.php');
        error_reporting($level);

        # Use the CI site's adapter when requested, otherwise SQLite in memory.
        if (getenv('CHYRP_TEST_ADAPTER'))
            \Config::current()->sql = [
                'adapter' => getenv('CHYRP_TEST_ADAPTER'), 'database' => getenv('SITE_DATABASE'),
                'host' => getenv('SITE_HOST'), 'username' => getenv('SITE_USERNAME'),
                'password' => getenv('SITE_PASSWORD'), 'prefix' => 'test_',
            ];

        $sql = \SQL::current();
        $sql->connect();
        $sql->query('CREATE TEMPORARY TABLE __escape_ids (id VARCHAR(40) NOT NULL, number INTEGER NOT NULL)');
        $sql->insert('escape_ids', ['id' => 'a'.str_repeat('0', 31), 'number' => 1]);
        $sql->insert('escape_ids', ['id' => '2531d97a'.str_repeat('0', 24), 'number' => 2]);
        $sql->insert('escape_ids', ['id' => '007', 'number' => 3]);

        foreach (['0', '00', '0e0', '-0', '0.0', '2531', '2531.0', '7'] as $value)
            $this->assertSame(0, (int) $sql->count('escape_ids', ['id' => $value]), "\"$value\" matched another ID.");

        $this->assertSame('007', $sql->select('escape_ids', 'id', ['number' => 3])->fetchColumn(), 'A numeric-looking string was not stored as written.');
        $this->assertSame(1, (int) $sql->count('escape_ids', ['id' => '007']));
        $this->assertSame(1, (int) $sql->count('escape_ids', ['number' => '2']), 'An integer column no longer matches a numeric string.');
        $this->assertSame(2, (int) $sql->count('escape_ids', ['number' => ['1', 3]]));

        $sql->delete('escape_ids', ['id' => '0']);
        $sql->update('escape_ids', ['id' => '2531'], ['number' => 9]);
        $this->assertSame(3, (int) $sql->count('escape_ids'), 'Deleting by a numeric-looking ID removed another row.');
        $this->assertSame(0, (int) $sql->count('escape_ids', ['number' => 9]), 'Updating by a numeric-looking ID changed another row.');
    }
}
