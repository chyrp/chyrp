<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

/** A feather's own filters run in the order of their priority, and filters with the same one in the order they were added. */
final class CustomFilterTest extends UnitTestCase {
    #[RunInSeparateProcess]
    public function testFiltersAreSortedByPriority(): void {
        self::load('class/Feathers.php');
        $feather = new class extends \Feathers {
            public function add(string $name, int ...$priority): void {
                $this->customFilter('body', $name, ...$priority);
            }
        };

        $feather->add('late', 20);
        $feather->add('normal');
        $feather->add('early', 1);
        $feather->add('second_normal', 10);

        $this->assertSame(['early', 'normal', 'second_normal', 'late'], array_column(\Feathers::$custom_filters[get_class($feather)], 'name'));
    }
}
