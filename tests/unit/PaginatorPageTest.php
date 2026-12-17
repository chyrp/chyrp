<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** Paginator: a page number in the address that doesn't exist is a 404 on the blog, and the nearest page in the admin (#569, #661). */
#[RunTestsInSeparateProcesses]
final class PaginatorPageTest extends UnitTestCase {
    private function load_paginator(bool $admin = false): void {
        define('ADMIN', $admin);
        define('CHYRP_VERSION', 'test');
        require_once __DIR__.'/../src/route_stubs.php';
        self::load('class/Paginator.php');
    }

    public static function pages(): array {
        return [[null, 1], ['1', 1], ['2', 2], ['3', 3], [3, 3]];
    }

    public static function wrongNumbers(): array {
        return [[''], ['abc'], ["1'"], ['2abc'], ['02'], [['1']], ['0'], ['-3'], ['1.5'], ['99999999999999999999']];
    }

    public static function numbersPastTheLast(): array {
        return [['4'], ['999'], [(string) intdiv(PHP_INT_MAX, 5)]];
    }

    #[DataProvider('pages')]
    public function testThePageFromTheAddress(mixed $value, int $page): void {
        $this->load_paginator();
        $_GET = ['page' => $value];
        $this->assertPage($page, new \Paginator(range(1, 12), 5));
    }

    #[DataProvider('wrongNumbers')]
    #[DataProvider('numbersPastTheLast')]
    public function testANumberThatDoesNotExistIsNotFound(mixed $value): void {
        $this->load_paginator();
        $_GET = ['page' => $value];
        $this->expectExceptionMessage('Not found.');
        new \Paginator(range(1, 12), 5);
    }

    #[DataProvider('wrongNumbers')]
    public function testTheAdminShowsTheFirstPageForAWrongNumber(mixed $value): void {
        $this->load_paginator(true);
        $_GET = ['page' => $value];
        $this->assertPage(1, new \Paginator(range(1, 12), 5));
    }

    #[DataProvider('numbersPastTheLast')]
    public function testTheAdminShowsTheLastPageForANumberPastIt(string $value): void {
        $this->load_paginator(true);
        $_GET = ['page' => $value];
        $this->assertPage(3, new \Paginator(range(1, 12), 5));
        $this->assertSame(1, (new \Paginator([], 5))->page);
    }

    public function testAnEmptyListHasOnePage(): void {
        $this->load_paginator();
        $_GET = ['page' => '1', 'other_page' => '2'];
        $this->assertSame([], (new \Paginator([], 5))->result);
        $this->expectExceptionMessage('Not found.');
        new \Paginator([], 5, 'other_page');
    }

    public function testOnlyTheFirstListWithANameDecides(): void {
        $this->load_paginator();
        $_GET = ['page' => '3'];
        $this->assertPage(3, new \Paginator(range(1, 12), 5));
        $this->assertSame([], (new \Paginator([1, 2], 5))->result);
    }

    public function testAPageTheCodeAsksForIsNotChecked(): void {
        $this->load_paginator();
        $_GET = ['page' => 'abc'];
        $paginator = new \Paginator(range(1, 12), 5, 'page', false, 3);
        $this->assertPage(3, $paginator);
        $this->assertSame([], $paginator->next()->result);
    }

    public static function addresses(): array {
        return [['/', []],
                ['/page/2/', ['page' => '2']],
                ['/tag/news/page/2', ['page' => '2']],
                ['/tag/news/page/a%20b/', ['page' => 'a b']],
                ['/tag/news/page/abc/page/2/', ['page' => '']],
                ['/page/2/page/3/', ['page' => '']],
                ['/2026/12/17/post/page/2/comments_page/3/', ['page' => '2', 'comments_page' => '3']],
                ['/tag/news/page/2/feed/', ['page' => '2']],
                ['/tag/page/', []],
                ['/tag/page/feed/', []],
                ['/tag/page/page/2/', ['page' => '2']],
                ['/tag/page/page/abc/', ['page' => 'abc']],
                ['/?from=/page/about', []],
                ['/homepage/about/', []]];
    }

    #[DataProvider('addresses')]
    public function testTheNumbersInAnAddress(string $address, array $numbers): void {
        $this->load_paginator();
        $this->assertSame($numbers, \Paginator::numbers($address));
    }

    private function assertPage(int $page, \Paginator $paginator): void {
        $this->assertSame($page, $paginator->page);
        $this->assertSame(array_slice(range(1, 12), ($page - 1) * 5, 5), $paginator->result);
        $this->assertSame($page > 1, $paginator->prev_page());
        $this->assertSame($page < 3, $paginator->next_page());
    }
}
