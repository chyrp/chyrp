<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** Paginator: a page number that isn't a whole number from 1 up shows the first page. */
#[RunTestsInSeparateProcesses]
final class PaginatorPageTest extends UnitTestCase {
    protected function setUp(): void {
        require_once __DIR__.'/../src/route_stubs.php';
        self::load('class/Paginator.php');
    }

    public static function pages(): array {
        return [[null, 1], ['', 1], ['1', 1], ['3', 3], [3, 3], ['abc', 1], ["1'", 1], [['1'], 1], ['0', 1], ['-3', 1], ['1.5', 1],
                ['99999999999999999999', 1], [(string) PHP_INT_MAX, 1]];
    }

    #[DataProvider('pages')]
    public function testThePageFromTheAddress(mixed $value, int $page): void {
        $_GET = ['page' => $value];
        $paginator = new \Paginator(range(1, 12), 5);
        $this->assertSame($page, $paginator->page);
        $this->assertSame(array_slice(range(1, 12), ($page - 1) * 5, 5), $paginator->result);
        $this->assertSame($page > 1, $paginator->prev_page());
        $this->assertSame($page < 3, $paginator->next_page());
    }

    public function testAPageAfterTheLastOneIsEmpty(): void {
        $_GET = ['page' => '4'];
        $paginator = new \Paginator(range(1, 12), 5);
        $this->assertSame(4, $paginator->page);
        $this->assertSame([], $paginator->result);
        $this->assertFalse($paginator->next_page());
    }
}
