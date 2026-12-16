<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** timezones() lists the current names, UTC and the time zone that is set, even if the server doesn't know it. */
#[RunTestsInSeparateProcesses]
final class TimezonesTest extends UnitTestCase {
    private function names(?string $current = null): array {
        self::load('helpers/time.php');
        return array_column(timezones($current), 'name');
    }

    public function testTheListHasUtcAndNoOldNames(): void {
        $names = $this->names();
        $this->assertContains('UTC', $names);
        $this->assertContains('Europe/Berlin', $names);
        $this->assertNotContains('US/Eastern', $names);
    }

    public function testTheTimezoneThatIsSetIsListedOnce(): void {
        foreach (['US/Eastern', 'Etc/GMT+5', 'Mars/Olympus', 'Europe/Berlin', 'UTC'] as $current) {
            $zone = date_default_timezone_get();
            $this->assertCount(1, array_keys($this->names($current), $current, true), $current);
            $this->assertSame($zone, date_default_timezone_get());
        }
    }
}
