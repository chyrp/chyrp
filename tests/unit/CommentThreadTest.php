<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;

/** With nested comments on, replies at any depth are listed under the comment they answer. */
#[\PHPUnit\Framework\Attributes\IgnoreDeprecations]
final class CommentThreadTest extends UnitTestCase {
    public static function setUpBeforeClass(): void {
        parent::setUpBeforeClass();
        $level = error_reporting(E_ALL & ~E_DEPRECATED);
        require_once __DIR__.'/../src/read_more_stubs.php';
        self::load('class/Model.php');
        self::load('class/Modules.php');
        require_once realpath(self::ROOT.'/modules/comments/comments.php');
        error_reporting($level);
    }

    /** @param array<int, int> $parents Comment ID => parent ID, in date order. */
    private static function order(array $parents, bool $nested = true): array {
        \Config::current()->allow_nested_comments = $nested;
        $rows = [];
        foreach ($parents as $id => $parent)
            $rows[] = ['id' => $id, 'parent_id' => $parent];

        $comments = [$rows, 'Comment'];
        (new \ReflectionClass(\Comments::class))->newInstanceWithoutConstructor()->comments_process($comments);
        return array_column($comments[0], 'id');
    }

    public function testRepliesFollowTheCommentTheyAnswer(): void {
        $this->assertSame([1, 3, 4, 2], self::order([1 => 0, 2 => 0, 3 => 1, 4 => 3]));
        $this->assertSame([1, 3, 6, 5, 2, 4], self::order([1 => 0, 2 => 0, 3 => 1, 4 => 2, 5 => 1, 6 => 3]));
    }

    public function testRepliesToMissingCommentsAreKept(): void {
        $this->assertSame([7, 8, 1], self::order([7 => 99, 1 => 0, 8 => 7]));
        $this->assertSame([5, 1, 2], self::order([5 => 0, 1 => 99, 2 => 1]), 'A reply to a missing comment moved away from its place.');
    }

    public function testCyclesAndEmptyListsDontBreakTheList(): void {
        $this->assertSame([1, 2, 3], self::order([1 => 2, 2 => 1, 3 => 3]));
        $this->assertSame([], self::order([]));
    }

    public function testOrderIsUnchangedWithNestingOff(): void {
        $this->assertSame([1, 2, 3, 4], self::order([1 => 0, 2 => 0, 3 => 1, 4 => 3], false));
    }

    public function testCommentObjectsAreLeftAlone(): void {
        \Config::current()->allow_nested_comments = true;
        $comments = [(object) ['id' => 2, 'parent_id' => 1], (object) ['id' => 1, 'parent_id' => 0]];
        $before = $comments;

        (new \ReflectionClass(\Comments::class))->newInstanceWithoutConstructor()->comments_process($comments);
        $this->assertSame($before, $comments);
    }
}
