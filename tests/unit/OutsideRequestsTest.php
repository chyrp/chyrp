<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;

/** Requests to other servers aren't made for every visitor. */
final class OutsideRequestsTest extends UnitTestCase {
    public function testThePhotoFeatherReadsNoAddressWhileLoading(): void {
        $source = file_get_contents(self::ROOT.'/feathers/photo/photo.php');
        $init = substr($source, strpos($source, 'function __init'), strpos($source, 'function submit') - strpos($source, 'function __init'));

        $this->assertStringContainsString('setField', $init);
        $this->assertStringNotContainsString('get_remote', $init);
        $this->assertStringNotContainsString('get_public_remote', $init);
    }
}
