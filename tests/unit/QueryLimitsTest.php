<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;

/** LIMIT and OFFSET only ever hold whole numbers. */
final class QueryLimitsTest extends UnitTestCase {
    protected function setUp(): void {
        self::load('class/QueryBuilder.php');
    }

    public function testNumbers(): void {
        $this->assertSame('', \QueryBuilder::build_limits(null, null));
        $this->assertSame('LIMIT 5', \QueryBuilder::build_limits(null, 5));
        $this->assertSame('LIMIT 5', \QueryBuilder::build_limits(null, '5'));
        $this->assertSame('LIMIT 5 OFFSET 0', \QueryBuilder::build_limits(0, '5'));
    }

    public function testTextIsDropped(): void {
        $this->assertSame('LIMIT 5', \QueryBuilder::build_limits(null, '5 marker'));
        $this->assertSame('LIMIT 0', \QueryBuilder::build_limits(null, '(marker)'));
        $this->assertSame('LIMIT 5 OFFSET 10', \QueryBuilder::build_limits('10 marker', '5 marker'));
    }
}
