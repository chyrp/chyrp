<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/** install.php does nothing on a site that's installed, also where the web server doesn't use .htaccess. */
final class InstalledTest extends TestCase {
    private const HTACCESS = __DIR__.'/../../.htaccess';

    protected function tearDown(): void {
        if (file_exists(self::HTACCESS.'.chyrp-test'))
            rename(self::HTACCESS.'.chyrp-test', self::HTACCESS);
    }

    public function testTheInstallerRefuses(): void {
        if (!file_exists(__DIR__.'/../../install.php'))
            $this->markTestSkipped('This site has no installer.');

        $this->assertRefused();

        if (file_exists(self::HTACCESS)) {
            rename(self::HTACCESS, self::HTACCESS.'.chyrp-test');
            $this->assertRefused();
        }
    }

    private function assertRefused(): void {
        $body = $this->guest()->get('/install.php')->body;
        $this->assertStringContainsString('Already Installed', $body);
        $this->assertStringNotContainsString('name="password_1"', $body);
    }
}
