<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/** The command line install and upgrade can't be reached through the web server, whatever the request holds. */
final class CommandLineTest extends TestCase {
    public function testTheUpgraderStillAsksForTheKey(): void {
        foreach (['/upgrade.php?--help', '/upgrade.php?--help+--key'] as $path) {
            $body = $this->guest()->get($path)->body;
            $this->assertStringContainsString('name="key"', $body);
            $this->assertStringNotContainsString('Usage: php upgrade.php', $body);
        }

        $body = $this->guest()->post('/upgrade.php?--help', ['upgrade' => 'yes'])->body;
        $this->assertStringNotContainsString('class="pane"', $body);
        $this->assertStringNotContainsString('Done!', $body);
    }

    public function testTheInstallerShowsNoCommandLineHelp(): void {
        if (!file_exists(__DIR__.'/../../install.php'))
            $this->markTestSkipped('This site has no installer.');

        $body = $this->guest()->get('/install.php?--help')->body;
        $this->assertStringContainsString('Already Installed', $body);
        $this->assertStringNotContainsString('Usage: php install.php', $body);
    }
}
