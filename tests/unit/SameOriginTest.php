<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;

/** same_origin(): which requests count as coming from this site. */
#[\PHPUnit\Framework\Attributes\IgnoreDeprecations]
final class SameOriginTest extends UnitTestCase {
    private array $server;

    public static function setUpBeforeClass(): void {
        parent::setUpBeforeClass();
        require_once __DIR__.'/../src/read_more_stubs.php';
    }

    protected function setUp(): void {
        $this->server = $_SERVER;
        unset($_SERVER['HTTP_ORIGIN'], $_SERVER['HTTP_REFERER']);
        $_SERVER['HTTP_HOST'] = 'blog.example.test';
    }

    protected function tearDown(): void {
        $_SERVER = $this->server;
        \Config::current()->url = null;
        \Config::current()->chyrp_url = null;
    }

    public function testThisSiteIsAccepted(): void {
        $_SERVER['HTTP_ORIGIN'] = 'https://blog.example.test';
        $this->assertTrue(same_origin());

        unset($_SERVER['HTTP_ORIGIN']);
        $_SERVER['HTTP_REFERER'] = 'http://BLOG.example.test/?action=controls';
        $this->assertTrue(same_origin());
    }

    public function testPortsMustMatch(): void {
        $_SERVER['HTTP_HOST'] = 'localhost:8000';
        $_SERVER['HTTP_ORIGIN'] = 'http://localhost:8000';
        $this->assertTrue(same_origin());

        $_SERVER['HTTP_ORIGIN'] = 'http://localhost:9000';
        $this->assertFalse(same_origin());
    }

    public function testOtherSitesAndOpaqueOriginsAreRefused(): void {
        foreach (['https://evil.example', 'https://blog.example.test.evil.example', 'null', 'data:', 'https://evil.example/@blog.example.test'] as $origin) {
            $_SERVER['HTTP_ORIGIN'] = $origin;
            $this->assertFalse(same_origin(), "$origin was accepted.");
        }
    }

    public function testOriginWinsOverReferer(): void {
        $_SERVER['HTTP_ORIGIN'] = 'https://evil.example';
        $_SERVER['HTTP_REFERER'] = 'https://blog.example.test/';
        $this->assertFalse(same_origin());
    }

    public function testRequestsWithoutEitherHeaderAreAccepted(): void {
        $this->assertTrue(same_origin());
    }

    public function testConfiguredHostsAreAccepted(): void {
        \Config::current()->url = 'https://example.test';
        \Config::current()->chyrp_url = 'https://www.example.test:8443/chyrp';
        $_SERVER['HTTP_HOST'] = 'internal-backend:8080';

        foreach (['https://example.test', 'https://www.example.test:8443'] as $origin) {
            $_SERVER['HTTP_ORIGIN'] = $origin;
            $this->assertTrue(same_origin(), "$origin was refused.");
        }

        $_SERVER['HTTP_ORIGIN'] = 'https://example.test:9000';
        $this->assertFalse(same_origin(), 'A configured host on another port was accepted.');
    }

    public function testWwwAndBareHostsAreTheSameSite(): void {
        $_SERVER['HTTP_HOST'] = 'example.test';
        $_SERVER['HTTP_ORIGIN'] = 'https://www.example.test';
        $this->assertTrue(same_origin());

        $_SERVER['HTTP_HOST'] = 'www.example.test';
        $_SERVER['HTTP_ORIGIN'] = 'https://example.test';
        $this->assertTrue(same_origin());

        $_SERVER['HTTP_ORIGIN'] = 'https://blog.example.test';
        $this->assertFalse(same_origin(), 'Another subdomain was accepted.');
        $_SERVER['HTTP_ORIGIN'] = 'https://www.www.example.test';
        $this->assertFalse(same_origin());
    }
}
