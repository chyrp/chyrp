<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;

/** Requests to other servers aren't made for every visitor, and Akismet's are encrypted. */
final class OutsideRequestsTest extends UnitTestCase {
    public function testThePhotoFeatherReadsNoAddressWhileLoading(): void {
        $source = file_get_contents(self::ROOT.'/feathers/photo/photo.php');
        $init = substr($source, strpos($source, 'function __init'), strpos($source, 'function submit') - strpos($source, 'function __init'));

        $this->assertStringContainsString('setField', $init);
        $this->assertStringNotContainsString('get_remote', $init);
        $this->assertStringNotContainsString('get_public_remote', $init);
    }

    public function testAkismetIsAskedOverTls(): void {
        require_once self::ROOT.'/modules/comments/lib/Akismet.php';
        $akismet = (new \ReflectionClass(\Akismet::class))->newInstanceWithoutConstructor();
        $_SERVER['HTTP_USER_AGENT'] = $_SERVER['HTTP_REFERER'] = $_SERVER['REMOTE_ADDR'] = '';
        $akismet->__construct('http://example.test/', 'marker');
        $this->assertSame(443, (new \ReflectionProperty($akismet, 'apiPort'))->getValue($akismet));

        $this->assertStringContainsString("fsockopen((\$this->port == 443 ? 'ssl://' : '').\$this->host", file_get_contents(self::ROOT.'/modules/comments/lib/Akismet.php'));
    }
}
