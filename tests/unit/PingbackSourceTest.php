<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;

/** pingback_source(): http and https sources are kept, http:// is added when there is no scheme. */
final class PingbackSourceTest extends UnitTestCase {
    public function testWebSourcesAreKept(): void {
        $this->assertSame('https://example.test/page', pingback_source('https://example.test/page'));
        $this->assertSame('http://example.test/page', pingback_source('http://example.test/page'));
        $this->assertSame('https://example.test/', pingback_source(' HTTPS://example.test/ '));
    }

    public function testSourcesWithoutASchemeGetHttp(): void {
        $this->assertSame('http://example.test/page', pingback_source('example.test/page'));
        $this->assertSame('http://example.test:8080/x', pingback_source('example.test:8080/x'));
        $this->assertSame('http://example.test/page', pingback_source('//example.test/page'));
    }

    public function testOtherSourcesAreRefused(): void {
        foreach (['', 'ftp://example.test/x', 'file:///etc/passwd', 'gopher://example.test/', 'http://'] as $url)
            $this->assertFalse(pingback_source($url), "$url was accepted.");
    }
}
