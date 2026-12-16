<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Settings saved by Chyrp 2.12 and earlier are read as before, without their
 * backslashes, and settings saved since then exactly as they are.
 */
#[RunTestsInSeparateProcesses]
final class ConfigBackslashTest extends UnitTestCase {
    private const PROTECTION = "<?php header(\"Status: 403\"); exit(\"Access denied.\"); ?>\n";

    private string $folder;

    public static function setUpBeforeClass(): void {}

    protected function setUp(): void {
        $this->folder = sys_get_temp_dir().'/chyrp-test-'.bin2hex(random_bytes(4));
        mkdir($this->folder);
        define('INCLUDES_DIR', $this->folder);
        require_once self::ROOT.'/includes/helpers.php';
        require_once self::ROOT.'/includes/lib/YAML.php';
        self::load('class/Config.php');
    }

    protected function tearDown(): void {
        @unlink($this->folder.'/config.yaml.php');
        rmdir($this->folder);
    }

    private static function read(): \Config {
        $class = new \ReflectionClass(\Config::class);
        $config = $class->newInstanceWithoutConstructor();
        $class->getConstructor()->invoke($config);
        return $config;
    }

    public function testOldSettingsAreReadAsBeforeAndNewOnesExactly(): void {
        file_put_contents($this->folder.'/config.yaml.php',
                          self::PROTECTION.\YAML::dump(['name' => 'It\\\'s C:\\notes', 'list' => ['a' => 'b\\c'], 'chyrp_url' => 'https://example.test']));

        $config = self::read();
        $this->assertSame('It\'s C:notes', $config->name);
        $this->assertSame(['a' => 'b\\c'], $config->list);

        $this->assertTrue($config->set('description', 'D:\\new \\\\server'));

        foreach ([1, 2] as $round) {
            $config = self::read();
            $this->assertSame('It\'s C:notes', $config->name);
            $this->assertSame('D:\\new \\\\server', $config->description);
            $this->assertSame(['a' => 'b\\c'], $config->list);
            $config->set('name', $config->name);
        }
    }

    public function testANewFileKeepsThem(): void {
        $config = self::read();
        $config->set('name', 'C:\\notes');
        $config->set('chyrp_url', 'https://example.test');
        $config->set('feed_url', '');
        $this->assertSame('C:\\notes', self::read()->name);

        $config->remove('feed_url');
        $this->assertSame('C:\\notes', self::read()->name);
    }
}
