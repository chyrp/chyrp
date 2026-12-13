<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;

/** url_is_under(): which Referer addresses the login form may send a visitor back to. */
final class LoginRedirectTest extends UnitTestCase
{
    private const SITE = 'https://blog.example.test/chyrp';

    public function testPagesOfTheSiteAreUnderIt(): void
    {
        foreach (array(self::SITE, self::SITE.'/', self::SITE.'/2026/12/a-post/', self::SITE.'/?action=archive',
                       self::SITE.'?action=archive', self::SITE.'#comments', self::SITE.'/admin/?action=write_post') as $url)
            $this->assertTrue(url_is_under($url, self::SITE), "$url wasn't treated as part of the site.");

        $this->assertTrue(url_is_under(self::SITE.'/x', self::SITE.'/'), 'A trailing slash on the base made a difference.');
    }

    public function testOtherAddressesAreNotUnderIt(): void
    {
        foreach (array('https://blog.example.test/chyrp-other/', 'https://blog.example.test/', 'https://blog.example.test/chyrpx',
                       'https://blog.example.test.evil.example/chyrp/', 'http://blog.example.test/chyrp/',
                       'https://evil.example/?u='.self::SITE, '', '/chyrp/') as $url)
            $this->assertFalse(url_is_under($url, self::SITE), "$url was treated as part of the site.");
    }

    public function testEncodedUserInfoAfterTheHostIsRefused(): void
    {
        $this->assertFalse(url_is_under('https://blog.example.test&#64;evil.example/', 'https://blog.example.test'));
        $this->assertFalse(url_is_under('https://blog.example.test&x', 'https://blog.example.test'));
    }

    public function testNonStringsAndEmptyBasesAreRefused(): void
    {
        $this->assertFalse(url_is_under(null, self::SITE));
        $this->assertFalse(url_is_under(array(self::SITE), self::SITE));
        $this->assertFalse(url_is_under(self::SITE, ''));
        $this->assertFalse(url_is_under(self::SITE, null));
    }
}
