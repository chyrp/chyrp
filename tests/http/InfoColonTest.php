<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/** A module whose info.yaml has colons without quotes in its name and description can still be used (#811). */
final class InfoColonTest extends TestCase {
    private const MODULES = '/admin/?action=modules';

    protected function setUp(): void {
        if (!str_contains($this->admin()->get(self::MODULES)->body, 'module=test_colon&amp;'))
            $this->markTestSkipped('Needs the module in tests/modules/test_colon, which tests/site.sh copies to the test site.');
    }

    protected function tearDown(): void {
        $this->setModule('test_colon', false);
    }

    public function testTheModuleIsListedUnderItsFolder(): void {
        $page = $this->page($this->admin(), self::MODULES)->body;
        $this->assertStringContainsString('<a href="https://chyrp.net/">test_colon</a> v1.0', $page);
        $this->assertStringNotContainsString('Array', $page);
    }

    public function testTheModuleIsEnabledAndDisabled(): void {
        foreach (['enable' => 'enabled', 'disable' => 'disabled'] as $action => $done) {
            $response = $this->admin()->get("/admin/?action=$action&module=test_colon&hash=".$this->hash());
            $this->assertCleanResponse($response, 302);
            $this->assertStringContainsString("&#8220;test_colon&#8221; module $done.", $this->page($this->admin(), self::MODULES)->body);
        }
    }
}
