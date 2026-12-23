<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

/** chyrp_like() for SQLite ignores letter case beyond ASCII, keeps LIKE's wildcards and takes linear time (#768). */
final class SqlLikeTest extends UnitTestCase {
    private static function sql(): \SQL {
        $level = error_reporting(E_ALL & ~E_DEPRECATED);
        self::load('class/Model.php');
        require_once __DIR__.'/../src/attachment_stubs.php';
        self::load('class/SQL.php');
        error_reporting($level);
        return \SQL::current();
    }

    private const PATTERNS = array('same text'                => array('Chyrp', 'Chyrp', 1),
                                   'other case'               => array('chyrp', 'CHYRP', 1),
                                   'umlauts'                  => array('%über%', 'Ein Text ÜBER Chyrp', 1),
                                   'sharp s'                  => array('straße', 'STRASSE', 0),
                                   'percent'                  => array('a%c', 'abbbc', 1),
                                   'percent, nothing between' => array('a%c', 'ac', 1),
                                   'only percent'             => array('%', '', 1),
                                   'empty pattern'            => array('', 'a', 0),
                                   'underscore'               => array('a_c', 'abc', 1),
                                   'one letter'               => array('a_c', 'aÄc', 1),
                                   'too short'                => array('a_c', 'ac', 0),
                                   'whole text'               => array('chyrp', 'chyrp blog', 0),
                                   'start'                    => array('chyrp%', 'chyrp blog', 1),
                                   'end'                      => array('%blog', 'chyrp blog', 1),
                                   'overlap'                  => array('ab%ba', 'aba', 0),
                                   'in order'                 => array('%b%a%', 'ab', 0),
                                   'regex characters'         => array('a.c', 'abc', 0),
                                   'slashes'                  => array('%/x/%', 'a/x/b', 1),
                                   'line breaks'              => array('a%b', "a\nb", 1),
                                   'trailing line break'      => array('abc', "abc\n", 0),
                                   'backslash'                => array('a\\%', 'a\\b', 1),
                                   'invalid UTF-8'            => array('%ab%', "\xffAB\xfe", 1),
                                   'null value'               => array('a', null, null));

    #[RunInSeparateProcess]
    public function testLike(): void {
        $sql = self::sql();
        foreach (self::PATTERNS as $name => [$pattern, $value, $expected])
            $this->assertSame($expected, $sql->like($pattern, $value), $name);
    }

    #[RunInSeparateProcess]
    public function testManyWildcardsTakeLittleTime(): void {
        $sql = self::sql();
        $text = str_repeat('Chyrp is a blogging engine. ', 1000);
        $start = microtime(true);

        $this->assertSame(0, $sql->like('%'.str_repeat('e%', 2500), $text));
        $this->assertSame(1, $sql->like('%'.str_repeat('e%', 1500), $text));
        $this->assertSame(0, $sql->like('%'.str_repeat('g', 2000).'x%', str_repeat('g', 30000)));
        $this->assertSame(0, $sql->like('%'.str_repeat('g_', 1000).'x%', str_repeat('g', 30000)));
        $this->assertLessThan(1.0, microtime(true) - $start);
    }

    #[RunInSeparateProcess]
    #[RequiresPhpExtension('pdo_sqlite')]
    public function testItIsAnSqliteFunction(): void {
        $sql = self::sql();
        $pdo = method_exists('PDO', 'connect') ? \PDO::connect('sqlite::memory:') : new \PDO('sqlite::memory:');
        $create = method_exists($pdo, 'createFunction') ? 'createFunction' : 'sqliteCreateFunction';
        $pdo->$create('chyrp_like', array($sql, 'like'), 2);

        $this->assertSame(1, (int) $pdo->query("SELECT chyrp_like('%ärg%', 'Ärger')")->fetchColumn());
        $this->assertSame(0, (int) $pdo->query("SELECT chyrp_like('%x%', 'Ärger')")->fetchColumn());
        $this->assertSame(0, (int) $pdo->query("SELECT 'Ärger' LIKE '%ärg%'")->fetchColumn());
    }
}
