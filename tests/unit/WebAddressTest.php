<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;

/** web_address(): only plain http and https addresses, with http:// added when there is no scheme. */
final class WebAddressTest extends UnitTestCase {
    public function testWebAddressesAreKept(): void {
        $this->assertSame('https://example.test/a?b=c#d', web_address('https://example.test/a?b=c#d'));
        $this->assertSame('http://example.test', web_address(' example.test '));
        $this->assertSame('HTTP://example.test:8080/x', web_address('HTTP://example.test:8080/x'));
    }

    public function testOtherSchemesAndMarkupAreDropped(): void {
        foreach (['', 'http://', 'javascript:alert(1)', ' JavaScript:alert(1)', 'data:text/html,x', 'vbscript:x', 'ftp://example.test',
                  'http://example.test/" onmouseover="alert(1)', "http://example.test/'x", 'http://example.test/<b>', 'http://a b'] as $url)
            $this->assertSame('', web_address($url), "$url was kept.");
    }
}
