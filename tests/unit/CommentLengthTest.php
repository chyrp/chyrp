<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * How long a comment and its author's details may be, and what is read of longer ones, on an in-memory SQLite
 * database. Each test runs in its own process with the Attachments stand-ins (attachment_stubs.php).
 */
#[RunTestsInSeparateProcesses]
#[RequiresPhpExtension('pdo_sqlite')]
final class CommentLengthTest extends UnitTestCase {
    protected function setUp(): void {
        $level = error_reporting(E_ALL & ~E_DEPRECATED);
        self::load('class/Model.php');
        require_once __DIR__.'/../src/attachment_stubs.php';
        self::load('class/SQL.php');
        require_once self::ROOT.'/modules/comments/comments.php';
        error_reporting($level);

        \Config::current()->guest_group = 5;
        \SQL::current()->connect();
        \SQL::current()->query('CREATE TABLE permissions (id VARCHAR(100), name VARCHAR(100), group_id INTEGER)');
        \Comments::__install();
    }

    private static function add(string $body, string $author = 'Ann'): \Comment {
        return \Comment::add($body, $author, '', 'ann@example.test', '127.0.0.1', 'agent', 'denied', 1, 0, 0, 0);
    }

    /** @return array<string, array{string, string}> A text and the size in its message, empty if it isn't too long. */
    public static function texts(): array {
        return [
            'at the limit' => [str_repeat('a', 65536), ''],
            'one byte over' => [str_repeat('a', 65537), '64.1'],
            'browser line breaks at the limit' => [str_repeat("a\r\n", 32768), ''],
            'browser line breaks, one byte over' => [str_repeat("a\r\n", 32768).'a', '64.1'],
            'plain line breaks at the limit' => [str_repeat("a\n", 32768), ''],
            'UTF-8 at the limit' => [str_repeat('é', 32768), ''],
            'UTF-8, one character over' => [str_repeat('é', 32769), '64.1'],
            'much longer' => [str_repeat('a', 102400), '100'],
        ];
    }

    #[DataProvider('texts')]
    public function testTheTextIsMeasuredInBytes(string $body, string $size): void {
        $message = ($size === '') ? '' : "Message can't be longer than 64 KB. This one has $size KB.";
        $this->assertSame($message, \Comment::too_long($body, 'Ann', '', 'ann@example.test'));
    }

    public function testTheAuthorsDetailsFitTheirColumns(): void {
        $url = 'http://'.str_repeat('u', 121);
        $this->assertSame('', \Comment::too_long('Hello', str_repeat('é', 250), $url, str_repeat('e', 128)));
        $this->assertSame('', \Comment::too_long('Hello', 'Ann', str_repeat('u', 121), ''));

        $this->assertSame("Author can't be longer than 250 characters.", \Comment::too_long('Hello', str_repeat('é', 251), '', ''));
        $this->assertSame("Website can't be longer than 128 characters.", \Comment::too_long('Hello', 'Ann', $url.'u', ''));
        $this->assertSame("Website can't be longer than 128 characters.", \Comment::too_long('Hello', 'Ann', str_repeat('u', 122), ''));
        $this->assertSame("E-Mail address can't be longer than 128 characters.", \Comment::too_long('Hello', 'Ann', '', str_repeat('e', 129)));
    }

    public function testWhatIsLongerAlreadyCanStayAsItIs(): void {
        $body = str_repeat("line\n", 14000);
        $id = self::add($body, str_repeat('n', 300))->id;
        $saved = new \Comment($id, ['filter' => false]);
        $this->assertSame($body, $saved->body, 'Comment::add() changed a long text.');

        $browser = str_replace("\n", "\r\n", $body);
        $this->assertSame('', \Comment::too_long($browser, str_repeat('n', 300), '', '', $saved));
        $this->assertSame('', \Comment::too_long(substr($browser, 6), 'Ann', '', '', $saved));
        $this->assertStringStartsWith('Message', \Comment::too_long($browser.'a', 'Ann', '', '', $saved));
        $this->assertStringStartsWith('Author', \Comment::too_long($browser, str_repeat('n', 301), '', '', $saved));
    }

    public function testLongCommentsAreNotKeptInMemory(): void {
        $kept = fn(\Comment $comment) => isset(\Model::$caches['comment'][$comment->id]);
        $this->assertTrue($kept(self::add('Hello')));
        $this->assertFalse($kept(self::add(str_repeat('a', 70000))));
        $this->assertFalse($kept(self::add('Hello', str_repeat('n', 70000))));
    }

    public function testTheListsReadTheBeginningOfLongTexts(): void {
        $columns = new \ReflectionMethod(\Comments::class, 'list_columns');
        \SQL::current()->query('ALTER TABLE __comments ADD COLUMN module_column INTEGER DEFAULT 7');
        $this->assertSame([], \SQL::current()->select('comments', $columns->invoke(null))->fetchAll());

        self::add(str_repeat('é', 1500), str_repeat('n', 1500));
        $row = \SQL::current()->select('comments', $columns->invoke(null))->fetch();
        $this->assertSame([str_repeat('é', 1000), str_repeat('n', 1000), 'ann@example.test'], [$row['body'], $row['author'], $row['author_email']]);
        $this->assertSame(7, $row['module_column']);
        $this->assertSame(array_keys(\SQL::current()->select('comments')->fetch()), array_keys($row));
    }

    public function testPingbacksAreShortened(): void {
        self::load('class/Markup.php');
        if (!class_exists(\Route::class))
            class_alias(get_class(new class { public static function current(): void {} }), 'Route');
        \Group::$permissions = ['add_comment'];
        @\Visitor::current()->id = 0;
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
        $_SERVER['HTTP_USER_AGENT'] = 'agent';
        $post = (object) ['id' => 1, 'no_results' => false];
        $ping = fn(string $from, string $title, string $excerpt) =>
            (new \ReflectionClass(\Comments::class))->newInstanceWithoutConstructor()->pingback($post, '', $from, $title, $excerpt);

        $excerpt = '[...] '.str_repeat('word ', 60).'[...]';
        $this->assertNull($ping('http://a.example.test/', 'A page', $excerpt));
        $this->assertNull($ping('http://b.example.test/', str_repeat('title ', 1000), str_repeat('word ', 1000)));
        $rows = \SQL::current()->select('comments', 'body, author', null, 'id ASC')->fetchAll();
        $this->assertSame(['body' => $excerpt, 'author' => 'A page'], $rows[0]);
        $this->assertLessThanOrEqual([500, 250], [strlen($rows[1]['body']), strlen($rows[1]['author'])]);
        $this->assertStringStartsWith('word word', $rows[1]['body']);
    }
}
