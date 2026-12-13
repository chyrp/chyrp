<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;

/** Comment::recipients(): who gets emailed about a new comment. */
final class CommentNotifyTest extends UnitTestCase
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        require_once INCLUDES_DIR."/class/Model.php";
        require_once realpath(self::ROOT."/modules/comments/model.Comment.php");
    }

    public function testNobodySubscribedMeansNobodyToEmail(): void
    {
        $this->assertSame([], \Comment::recipients([], "author@example.test"));
    }

    public function testSubscribersAreEmailed(): void
    {
        $this->assertSame(["one@example.test", "two@example.test"],
                          \Comment::recipients(["one@example.test", "two@example.test"], "author@example.test"));
    }

    public function testTheAuthorIsNotEmailedAboutTheirOwnComment(): void
    {
        $this->assertSame(["one@example.test"],
                          \Comment::recipients(["one@example.test", "Author@Example.test"], "author@example.test"));
        $this->assertSame([], \Comment::recipients(["author@example.test"], "author@example.test"));
    }

    public function testBlankAndRepeatedAddressesAreDropped(): void
    {
        $this->assertSame(["one@example.test"],
                          \Comment::recipients(["one@example.test", "", " ", "one@example.test", "ONE@example.test"], ""));
    }
}
