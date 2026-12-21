<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

final class CommentUpdateTest extends UnitTestCase {
    #[RunInSeparateProcess]
    public function testUpdatingAnUneditedCommentKeepsItsNullDate(): void {
        $level = error_reporting(E_ALL & ~E_DEPRECATED);
        self::load('class/Model.php');
        require_once __DIR__.'/../src/attachment_stubs.php';
        self::load('class/SQL.php');
        require_once self::ROOT.'/modules/comments/model.Comment.php';
        error_reporting($level);

        # Use the CI site's adapter when requested, otherwise SQLite in memory.
        if (getenv('CHYRP_TEST_ADAPTER'))
            \Config::current()->sql = [
                'adapter' => getenv('CHYRP_TEST_ADAPTER'), 'database' => getenv('SITE_DATABASE'),
                'host' => getenv('SITE_HOST'), 'username' => getenv('SITE_USERNAME'),
                'password' => getenv('SITE_PASSWORD'), 'prefix' => 'test_',
            ];

        \Config::current()->guest_group = 1;
        $sql = \SQL::current();
        $sql->connect();
        $sql->query('CREATE TEMPORARY TABLE __comments (id INTEGER PRIMARY KEY, user_id INTEGER, body TEXT,
                     author TEXT, author_url TEXT, author_email TEXT, status VARCHAR(32), notify INTEGER,
                     created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL)');
        $sql->insert('comments', ['id' => 1, 'user_id' => 0, 'body' => 'Original', 'status' => 'approved',
                                  'created_at' => '2020-03-04 05:06:07']);
        $comment = new \Comment(1, ['filter' => false]);
        $comment->update('Edited', 'Author', '', '', 'approved', 0, $comment->created_at, false);
        $row = $sql->select('comments', 'body, updated_at', ['id' => 1])->fetch();
        $this->assertSame('Edited', $row['body']);
        $this->assertNull($row['updated_at']);
    }
}
