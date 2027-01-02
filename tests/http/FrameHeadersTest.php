<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\Client;
use Chyrp\Tests\TestCase;

/** The admin, the login form and the account pages can't be shown in a frame on another site. */
final class FrameHeadersTest extends TestCase {
    private function assertHeaders(Client $client, string $path, array $frames, array $policies): void {
        $response = $client->get($path);
        $this->assertSame($frames, $response->headers('x-frame-options'), $path);
        $this->assertSame($policies, $response->headers('content-security-policy'), $path);
    }

    public function testPagesForTheVisitorsAccount(): void {
        $own = [['SAMEORIGIN'], ["frame-ancestors 'self'"]];
        foreach (['/?action=login', '/?action=LOGIN', '/login/', '/?action=lost_password', '/?action=register', '/?action=reset_password', '/admin/'] as $path)
            $this->assertHeaders($this->guest(), $path, ...$own);

        foreach (['/admin/?action=manage_posts', '/admin/?action=bookmarklet', '/admin/?action=missing', '/?action=controls'] as $path)
            $this->assertHeaders($this->admin(), $path, ...$own);
    }

    public function testTheSiteItselfCanBeFramed(): void {
        foreach (['/', '/?action=archive', '/?action=missing'] as $path)
            $this->assertHeaders($this->guest(), $path, [], []);
    }

    public function testAModuleCanChangeThem(): void {
        $restore = $this->setModule('test_frames', true);
        try {
            foreach (['/?action=login', '/admin/?action=manage_posts'] as $path)
                $this->assertHeaders($this->admin(), $path, [], ["frame-ancestors 'self' https://frames.example.test"]);
        } finally {
            $restore();
        }
    }
}
