<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The Post constructor on an in-memory SQLite database: posts of disabled
 * feathers stay hidden, also when a lookup names their feather (as
 * permalinks with "(feather)" do), unless the caller asks for all feathers.
 * Each test runs in its own process with the Attachments stand-ins
 * (attachment_stubs.php).
 */
#[RunTestsInSeparateProcesses]
#[RequiresPhpExtension('pdo_sqlite')]
final class PostFeathersTest extends UnitTestCase {
    protected function setUp(): void {
        $level = error_reporting(E_ALL & ~E_DEPRECATED);
        self::load('class/Model.php');
        require_once __DIR__.'/../src/attachment_stubs.php';
        self::load('class/SQL.php');
        self::load('model/Post.php');
        error_reporting($level);

        \Config::current()->set('enabled_feathers', ['text']);
        $sql = \SQL::current();
        $sql->connect();
        $sql->query('CREATE TABLE posts (id INTEGER PRIMARY KEY, feather VARCHAR(32), clean VARCHAR(128), url VARCHAR(128),
                                         pinned BOOLEAN DEFAULT 0, status VARCHAR(32), user_id INTEGER,
                                         created_at DATETIME, updated_at DATETIME)');
        $sql->query('CREATE TABLE post_attributes (post_id INTEGER, name VARCHAR(100), value TEXT)');
        $sql->insert('posts', ['id' => 1, 'feather' => 'quote', 'clean' => 'a-quote', 'url' => 'a-quote', 'status' => 'public', 'user_id' => 1]);
    }

    public function testADisabledFeathersPostStaysHidden(): void {
        $this->assertTrue((new \Post(1, ['where' => ['status' => 'public'], 'filter' => false]))->no_results);
        $this->assertTrue((new \Post(null, ['where' => ['url' => 'a-quote', 'feather' => 'quote', 'status' => 'public'], 'filter' => false]))->no_results,
                          'A lookup that names a disabled feather found its post.');
    }

    public function testAllFeathersFindsIt(): void {
        $post = new \Post(1, ['where' => ['status IS NOT NULL'], 'all_feathers' => true, 'filter' => false]);
        $this->assertFalse($post->no_results);
        $this->assertSame('quote', $post->feather);
    }

    public function testADisabledFeathersPostSendsNoPings(): void {
        \Config::current()->set('send_pingbacks', false);
        $post = new \Post(1, ['where' => ['status IS NOT NULL'], 'all_feathers' => true, 'filter' => false]);
        $error = null;
        try {
            $post->send_pings('http://1.1.1.1:1/trackback');
        } catch (\Throwable $error) {
        }

        $this->assertNull($error, 'A ping was sent: '.$error?->getMessage());
    }

    public function testUpdateCanKeepTheEditDate(): void {
        $post = new \Post(1, ['where' => ['status IS NOT NULL'], 'all_feathers' => true, 'filter' => false]);
        $stored = fn() => \SQL::current()->select('posts', 'updated_at', ['id' => 1])->fetchColumn();

        $date = '2001-02-03 04:05:06';
        $post->update(url: $post->url, updated_at: $date);
        $this->assertSame($date, $stored());

        $post->update(url: $post->url, updated_at: false);
        $this->assertSame($date, $stored());
        $this->assertSame($date, $post->updated_at);

        $before = datetime();
        $post->update(url: $post->url);
        $this->assertGreaterThanOrEqual($before, $stored());
        $this->assertLessThanOrEqual(datetime(), $stored());
    }

    public function testFeaturedImageKeepsItsAltText(): void {
        $config = \Config::current();
        $config->set('chyrp_url', 'https://blog.example.test');
        $config->set('uploads_path', '/uploads/');
        $post = new \Post(1, ['where' => ['status IS NOT NULL'], 'all_feathers' => true, 'filter' => false]);
        $post->title = 'A "B" & C &amp; D';
        $post->body = '<img src="https://blog.example.test/uploads/cat.jpg" />';

        $document = new \DOMDocument();
        $document->loadHTML($post->featured_image());
        $this->assertSame('A "B" & C & D', $document->getElementsByTagName('img')->item(0)->getAttribute('alt'));
    }
}
