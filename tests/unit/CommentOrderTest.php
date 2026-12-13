<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;

final class CommentOrderTest extends UnitTestCase
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        require_once __DIR__."/../src/read_more_stubs.php";
        self::load("class/Model.php");
        self::load("class/Modules.php");
        require_once self::ROOT."/modules/comments/comments.php";
    }

    private function order(array $parents, bool $nested): array
    {
        $rows = [];
        foreach ($parents as $id => $parent)
            $rows[] = ["id" => $id, "parent_id" => $parent];

        $comments = [$rows, "Comment"];
        \Config::current()->allow_nested_comments = $nested;
        try {
            (new \Comments())->comments_process($comments);
            return array_column($comments[0], "id");
        } finally {
            \Config::current()->allow_nested_comments = false;
        }
    }

    public function testRepliesStayWithTheirParentOnlyWhenNested(): void
    {
        $parents = [1 => 0, 2 => 0, 3 => 1, 4 => 3];
        $this->assertSame([1, 3, 4, 2], $this->order($parents, true));
        $this->assertSame([1, 2, 3, 4], $this->order($parents, false));
    }

    public function testKeepsDateOrderAndRepliesWhoseParentIsHidden(): void
    {
        $parents = [8 => 0, 7 => 8, 4 => 8, 3 => 2, 5 => 3, 1 => 0];
        $this->assertSame([8, 7, 4, 3, 5, 1], $this->order($parents, true));
    }
}
