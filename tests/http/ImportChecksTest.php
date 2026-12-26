<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/**
 * Each importer refuses a guest, sends back a request without a form, and refuses a form without the security
 * key, before it reads anything (#851).
 */
final class ImportChecksTest extends TestCase {
    private const IMPORTERS = ['import_chyrp', 'import_wordpress', 'import_ghost', 'import_tumblr', 'import_textpattern', 'import_movabletype'];

    public function testGuestsMayNotImport(): void {
        foreach (self::IMPORTERS as $action) {
            $response = $this->guest()->post("/admin/?action=$action", ['host' => 'localhost', 'tumblr_url' => 'example.test']);
            $this->assertSame(403, $response->status, $action);
            $this->assertStringContainsString('You do not have sufficient privileges to import content.', $response->body, $action);
        }
    }

    public function testARequestWithoutAFormGoesBackToImport(): void {
        foreach (self::IMPORTERS as $action) {
            $response = $this->admin()->post("/admin/?action=$action", []);
            $this->assertSame(302, $response->status, $action);
            $this->assertStringEndsWith('/admin/?action=import', (string) $response->header('location'), $action);
        }
    }

    public function testAFormNeedsTheSecurityKey(): void {
        foreach (self::IMPORTERS as $action)
            foreach (['no key' => [], 'wrong key' => ['hash' => str_repeat('0', 40)]] as $case => $key) {
                $response = $this->admin()->post("/admin/?action=$action", ['host' => 'localhost', 'tumblr_url' => 'example.test'] + $key);
                $this->assertSame(403, $response->status, "$action, $case");
                $this->assertStringContainsString('Invalid security key.', $response->body, "$action, $case");
            }
    }
}
