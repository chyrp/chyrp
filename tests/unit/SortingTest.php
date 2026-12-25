<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;

/**
 * Sorting reads sort= and dir= only for the columns a list allows, and its
 * header links keep the rest of the request.
 */
final class SortingTest extends UnitTestCase {
    private array $get = [];

    public static function setUpBeforeClass(): void {
        parent::setUpBeforeClass();
        self::load('class/Sorting.php');
    }

    protected function setUp(): void {
        $this->get = $_GET;
    }

    protected function tearDown(): void {
        $_GET = $this->get;
    }

    private static function sorting(array $get): \Sorting {
        $_GET = $get;
        return new \Sorting(['name' => ['value' => fn($item) => $item['name']],
                             'size' => ['value' => fn($item) => $item['size'], 'first' => 'desc']],
                            'size', 'desc');
    }

    public function testOnlyAllowedColumnsAndDirectionsAreRead(): void {
        $this->assertNull(self::sorting(['sort' => 'id'])->key);
        $this->assertNull(self::sorting(['sort' => ['name']])->key);
        $this->assertNull(self::sorting(['sort' => 'name DESC'])->key);

        $sorting = self::sorting(['sort' => 'name', 'dir' => 'sideways']);
        $this->assertSame(['name', 'asc'], [$sorting->key, $sorting->dir]);

        $sorting = self::sorting(['sort' => 'size']);
        $this->assertSame(['size', 'desc'], [$sorting->key, $sorting->dir], 'A column is sorted in its first direction.');

        $sorting = self::sorting(['sort' => 'size', 'dir' => 'asc']);
        $this->assertSame(['size', 'asc'], [$sorting->key, $sorting->dir]);
    }

    public function testItemsAreSortedNaturallyAndStably(): void {
        $items = [['name' => 'b10', 'size' => 2], ['name' => 'B2', 'size' => 10], ['name' => 'a', 'size' => 2]];

        $this->assertSame(['a', 'B2', 'b10'], array_column(self::sorting(['sort' => 'name'])->items($items), 'name'));
        $this->assertSame(['b10', 'B2', 'a'], array_column(self::sorting(['sort' => 'name', 'dir' => 'desc'])->items($items), 'name'));
        $this->assertSame(['B2', 'b10', 'a'], array_column(self::sorting(['sort' => 'size'])->items($items), 'name'));
        $this->assertSame($items, self::sorting([])->items($items), 'Without sort= the order is kept.');
    }

    public function testHeaderLinksKeepTheRequestAndReverse(): void {
        $sorting = self::sorting(['action' => 'manage_things', 'query' => 'a b', 'page' => '3', 'sort' => 'name', 'dir' => 'asc', 'list' => ['x'], 'hash' => 'key']);

        $this->assertSame('?action=manage_things&query=a%20b&sort=name&dir=desc', $sorting->url('name'));
        $this->assertSame('?action=manage_things&query=a%20b&sort=size&dir=desc', $sorting->url('size'));
        $this->assertSame('<th aria-sort="ascending"><a class="sort-link" href="?action=manage_things&amp;query=a%20b&amp;sort=name&amp;dir=desc">Name'.
                          '<span class="sort-arrow" aria-hidden="true"></span></a></th>', $sorting->th('name', 'Name'));
        $this->assertSame('<th class="wide">Tags</th>', $sorting->th('tags', 'Tags', 'wide'));
    }

    public function testTheDefaultColumnIsMarkedWithoutSort(): void {
        $sorting = self::sorting(['action' => 'manage_things']);

        $this->assertStringContainsString('aria-sort="descending"', $sorting->th('size', 'Size'));
        $this->assertStringContainsString('sort=size&amp;dir=asc', $sorting->th('size', 'Size'));
        $this->assertStringNotContainsString('aria-sort', $sorting->th('name', 'Name'));
    }
}
