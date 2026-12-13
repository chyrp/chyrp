<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;

/** Comment::recipients() and Comment::is_shown(): who gets emailed about a new comment, and for which comments. */
final class CommentNotifyTest extends UnitTestCase
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        require_once INCLUDES_DIR.'/class/Model.php';
        require_once realpath(self::ROOT.'/modules/comments/model.Comment.php');
    }

    public function testNobodySubscribedMeansNobodyToEmail(): void
    {
        $this->assertSame([], \Comment::recipients([], 'author@example.test'));
    }

    public function testSubscribersAreEmailed(): void
    {
        $this->assertSame(['one@example.test', 'two@example.test'],
                          \Comment::recipients(['one@example.test', 'two@example.test'], 'author@example.test'));
    }

    public function testTheAuthorIsNotEmailedAboutTheirOwnComment(): void
    {
        $this->assertSame(['one@example.test'],
                          \Comment::recipients(['one@example.test', 'Author@Example.test'], 'author@example.test'));
        $this->assertSame([], \Comment::recipients(['author@example.test'], 'author@example.test'));
    }

    public function testBlankAndRepeatedAddressesAreDropped(): void
    {
        $this->assertSame(['one@example.test'],
                          \Comment::recipients(['one@example.test', '', ' ', 'one@example.test', 'ONE@example.test'], ''));
    }

    public function testInvalidAddressesAreDropped(): void
    {
        $this->assertSame(['one@example.test'],
                          \Comment::recipients(['one@example.test',
                                                'two@example.test, three@example.test',
                                                "four@example.test\r\nBcc: five@example.test",
                                                'not an address'], ''));
    }

    public function testOnlyCommentsShownOnTheSiteAreEmailed(): void
    {
        foreach (['approved', 'pingback', 'trackback'] as $status)
            $this->assertTrue(\Comment::is_shown($status), "A $status comment isn't emailed.");

        foreach (['spam', 'denied'] as $status)
            $this->assertFalse(\Comment::is_shown($status), "A $status comment is emailed.");
    }
}
