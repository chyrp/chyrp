<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The Likes model on an in-memory SQLite database: enabling the module again
 * finds the indexes it made the first time, and liking a post twice from the
 * same browser keeps one like. Each test runs in its own process with the
 * Attachments stand-ins (attachment_stubs.php).
 */
#[RunTestsInSeparateProcesses]
#[RequiresPhpExtension('pdo_sqlite')]
final class LikeInstallTest extends UnitTestCase {
    protected function setUp(): void {
        $level = error_reporting(E_ALL & ~E_DEPRECATED);
        self::load('class/Model.php');
        require_once __DIR__.'/../src/attachment_stubs.php';
        self::load('class/SQL.php');
        require_once self::ROOT.'/modules/likes/model.Like.php';
        error_reporting($level);

        \SQL::current()->connect();
        \SQL::current()->query('CREATE TABLE permissions (id VARCHAR(100), name VARCHAR(100), group_id INTEGER)');
    }

    private static function indexes(): array {
        return \SQL::current()->query("SELECT name FROM sqlite_master WHERE type = 'index' AND tbl_name = 'likes' ORDER BY name")
                              ->fetchAll(\PDO::FETCH_COLUMN);
    }

    public function testInstallingTwiceKeepsOneSetOfIndexes(): void {
        \Like::install();
        \Like::install();
        $this->assertSame(array('key_post_id', 'key_post_id_sh_pair'), self::indexes());
    }

    private static function likeAs(string $hash, int $post_id): void {
        $_COOKIE['likes_sh'] = $hash;
        (new \Like(['action' => 'like', 'post_id' => (string) $post_id], 0))->like();
    }

    public function testLikingAPostTwiceKeepsOneLike(): void {
        \Like::install();
        self::likeAs(str_repeat('a', 32), 7);
        self::likeAs(str_repeat('a', 32), 7);
        self::likeAs(str_repeat('b', 32), 7);

        $this->assertSame(2, (int) \SQL::current()->count('likes', ['post_id' => 7]));
    }

    public function testInstallingAfterUninstallingCreatesTheIndexesAgain(): void {
        \Like::install();
        \Like::uninstall();
        \Like::install();
        $this->assertSame(array('key_post_id', 'key_post_id_sh_pair'), self::indexes());
    }
}
