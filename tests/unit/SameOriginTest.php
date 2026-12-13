<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;

/** same_origin(): which requests count as coming from this site. */
final class SameOriginTest extends UnitTestCase {
    private array $server;

    protected function setUp(): void {
        $this->server = $_SERVER;
        unset($_SERVER['HTTP_ORIGIN'], $_SERVER['HTTP_REFERER']);
        $_SERVER['HTTP_HOST'] = 'blog.example.test';
    }

    protected function tearDown(): void {
        $_SERVER = $this->server;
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
}
