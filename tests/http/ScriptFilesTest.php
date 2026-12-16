<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/** gz.php serves Chyrp's own scripts and the themes' .js files, and nothing else. */
final class ScriptFilesTest extends TestCase {
    private const FOLDER = __DIR__.'/../../themes/stardust/chyrp-test-scripts';

    protected function setUp(): void {
        mkdir(self::FOLDER);
        file_put_contents(self::FOLDER.'/test.js', '/* marker */');
        file_put_contents(self::FOLDER.'/test.php', '<?php /* marker */');
    }

    protected function tearDown(): void {
        array_map('unlink', glob(self::FOLDER.'/*'));
        rmdir(self::FOLDER);
    }

    private function script(string $file): string {
        return $this->page($this->guest(), '/includes/lib/gz.php?file='.$file)->body;
    }

    public function testScriptsOfTheThemeAndOfChyrp(): void {
        $this->assertSame('/* marker */', $this->script('/themes/stardust/chyrp-test-scripts/test.js'));
        $this->assertStringContainsString('jQuery', $this->script('jquery.js'));
    }

    public function testOtherFilesAreRefused(): void {
        foreach (array('test.php', 'test.js') as $name) {
            $full = urlencode(realpath(self::FOLDER).'/'.$name);
            $this->assertSame('Access Denied.', $this->script($full), "$name is served by its full path.");
        }

        $this->assertSame('Access Denied.', $this->script('/themes/stardust/chyrp-test-scripts/test.php'));
        $this->assertSame('Access Denied.', $this->script('/themes/stardust/info.yaml'));
        $this->assertSame('Access Denied.', $this->script('x&file[]=jquery.js'));
        $this->assertSame('GTFO.', $this->script('/themes/stardust/chyrp-test-scripts/test.php%00.js'));

        symlink(realpath(self::FOLDER).'/test.php', self::FOLDER.'/link.js');
        $this->assertStringNotContainsString('marker', $this->script('/themes/stardust/chyrp-test-scripts/link.js'));
    }
}
