<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;

/** Comment::website() and Comment::author_link(): a commenter's website can't add markup or script. */
#[\PHPUnit\Framework\Attributes\IgnoreDeprecations]
final class CommentAuthorLinkTest extends UnitTestCase {
    public static function setUpBeforeClass(): void {
        parent::setUpBeforeClass();
        require_once __DIR__.'/../src/read_more_stubs.php';
        require_once INCLUDES_DIR.'/class/Model.php';
        require_once realpath(self::ROOT.'/modules/comments/model.Comment.php');
    }

    private static function comment(string $author, string $url): \Comment {
        $comment = (new \ReflectionClass(\Comment::class))->newInstanceWithoutConstructor();
        $comment->author = $author;
        $comment->author_url = $url;
        return $comment;
    }

    public function testWebAddressesAreKept(): void {
        $this->assertSame('https://example.test/a?b=c#d', \Comment::website('https://example.test/a?b=c#d'));
        $this->assertSame('http://example.test', \Comment::website('example.test'));
        $this->assertSame('http://example.test:8080/x', \Comment::website(' example.test:8080/x '));
        $this->assertSame('', \Comment::website(''));
    }

    public function testOtherSchemesAndMarkupAreDropped(): void {
        foreach (['http://', 'HTTPS://', 'javascript:alert(1)', ' JavaScript:alert(1)', 'data:text/html,x', 'vbscript:x', 'ftp://example.test',
                  'http://example.test/" onmouseover="alert(1)', "http://example.test/'x", 'http://example.test/<b>',
                  'http://example.test/a b'] as $url)
            $this->assertSame('', \Comment::website($url), "$url was kept.");
    }

    public function testAuthorLinkEscapesTheAddressAndName(): void {
        $link = self::comment('Ann & <Bob>', 'http://example.test/" onmouseover="alert(1)" x="')->author_link();

        $this->assertStringNotContainsString('" onmouseover', $link);
        $this->assertSame('<a href="http://example.test/&quot; onmouseover=&quot;alert(1)&quot; x=&quot;">Ann &amp; &lt;Bob&gt;</a>', $link);
    }

    public function testAuthorLinkOnlyLinksWebAddresses(): void {
        $this->assertSame('Mallory', self::comment('Mallory', 'javascript:alert(1)')->author_link());
        $this->assertSame('Ann &amp; Bob', self::comment('Ann & Bob', '')->author_link());
        $this->assertSame('<a href="https://example.test/">Ann</a>', self::comment('Ann', 'https://example.test/')->author_link());
    }

    public function testReplyLinkEscapesTheName(): void {
        \Config::current()->allow_nested_comments = true;
        $comment = self::comment('x" onmouseover="alert(1)', '');
        $comment->id = 5;
        $comment->parent_id = 0;

        ob_start();
        $comment->reply_link('Reply');
        $link = ob_get_clean();

        $this->assertStringContainsString('title="Reply to x&quot; onmouseover=&quot;alert(1)"', $link);
        $this->assertStringNotContainsString('" onmouseover', $link);
    }
}
