<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;

/** No class or model returns a value from its constructor, which PHP 8.6 deprecates. */
final class ConstructorReturnTest extends UnitTestCase {
    public function testConstructorsReturnNothing(): void {
        if (PHP_VERSION_ID < 80600)
            $this->markTestSkipped('PHP reports a value returned from a constructor from 8.6 on.');

        $files = array_merge(glob(self::ROOT.'/includes/class/*.php'), glob(self::ROOT.'/includes/model/*.php'),
                             glob(self::ROOT.'/modules/*/model.*.php'));
        $this->assertNotEmpty($files);

        foreach ($files as $file) {
            exec(escapeshellarg(PHP_BINARY).' -d error_reporting=-1 -l '.escapeshellarg($file).' 2>&1', $out);
            $this->assertStringNotContainsString('Returning a value from a constructor', implode("\n", $out), basename($file));
            $out = [];
        }
    }
}
