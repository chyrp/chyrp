<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The list of categories counts the posts that the visitor can view, with and without a table prefix,
 * in the SQL for MySQL and for the other databases. On an in-memory SQLite
 * database, with the Attachments stand-ins (attachment_stubs.php).
 */
#[RunTestsInSeparateProcesses]
#[RequiresPhpExtension('pdo_sqlite')]
final class CategoryListTest extends UnitTestCase {
    public static function databases(): array {
        return [['sqlite', ''], ['sqlite', 'chyrp_'], ['mysql', ''], ['mysql', 'chyrp_']];
    }

    #[DataProvider('databases')]
    public function testPostsAreCounted(string $adapter, string $prefix): void {
        $level = error_reporting(E_ALL & ~E_DEPRECATED);
        self::load('class/Model.php');
        require_once __DIR__.'/../src/attachment_stubs.php';
        self::load('class/SQL.php');
        eval('class Route {
                  static function current() { return new self; }
                  function url($url) { return "https://blog.example.test/".$url; }
              }
              class Post {
                  static function statuses() { return "posts.status = \'public\'"; }
                  static function feathers() { return "posts.feather IN (\'text\')"; }
              }');
        require_once self::ROOT.'/modules/categorize/model.category.php';
        error_reporting($level);

        $sql = \SQL::current();
        $sql->connect();
        $sql->prefix = $prefix;
        $create = method_exists($sql->db, 'createFunction') ? 'createFunction' : 'sqliteCreateFunction';
        $sql->db->$create('concat', fn(...$parts) => implode('', $parts));
        $sql->query('CREATE TABLE __posts (id INTEGER PRIMARY KEY, status VARCHAR(32), feather VARCHAR(32))');
        $sql->query('CREATE TABLE __post_attributes (post_id INTEGER, name VARCHAR(100), value TEXT)');
        $sql->query('CREATE TABLE __categorize (id INTEGER PRIMARY KEY, name VARCHAR(128), clean VARCHAR(128), show_on_home INTEGER)');

        foreach ([1 => 'Food', 2 => 'Art', 3 => 'Empty'] as $id => $name)
            $sql->insert('categorize', ['id' => $id, 'name' => $name, 'clean' => strtolower($name), 'show_on_home' => 1]);
        foreach ([7 => '1', 8 => '1', 9 => '2', 10 => '2', 11 => '3'] as $post => $category) {
            $sql->insert('posts', ['id' => $post, 'status' => ($post < 10) ? 'public' : 'private', 'feather' => 'text']);
            $sql->insert('post_attributes', ['post_id' => $post, 'name' => 'category_id', 'value' => $category]);
            $sql->insert('post_attributes', ['post_id' => $post, 'name' => 'title', 'value' => '3']);
        }

        $sql->adapter = $adapter;
        $list = \Category::getCategoryList();
        $this->assertSame(['Art' => 1, 'Food' => 2], array_map('intval', array_column($list, 'total', 'name')));
        $this->assertSame('https://blog.example.test/category/art', $list[0]['url']);
    }
}
