<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/** SQL::select() with a limit and an offset, on the database the site uses. */
final class QueryOffsetTest extends TestCase {
    public function testASelectSkipsTheRowsBeforeItsOffset(): void {
        $restore = $this->setModule('test_database', true);
        try {
            $groups = json_decode($this->page($this->guest(), '/?action=test_database_offset')->body, true);
            $this->assertGreaterThan(3, count($groups['all']));
            $this->assertSame(array_slice($groups['all'], 1, 2), $groups['part']);
        } finally {
            $restore();
        }
    }
}
