<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Settings saved by Chyrp 2.12 and earlier are read as before, without their
 * backslashes, and settings saved since then exactly as they are. Saving keeps
 * what other requests saved, and the file's place and permissions.
 */
#[RunTestsInSeparateProcesses]
final class ConfigFileTest extends UnitTestCase {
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

    private function path(): string {
        return $this->folder.'/config.yaml.php';
    }

    private function write(array $settings): void {
        file_put_contents($this->path(), self::PROTECTION.\YAML::dump(['url' => 'https://example.test', 'chyrp_url' => 'https://example.test'] + $settings));
    }

    public function testSettingsComeBackWithTheirTypes(): void {
        $values = ['empty' => '', 'zero_text' => '0', 'zero' => 0, 'off' => false, 'none' => null, 'version' => '2.10',
                   'colon' => 'a: b', 'float' => 2.0, 'nested' => ['', '0', 0, ['a' => '', 'b' => '5', 'c' => null]]];
        $this->write(['name' => 'Site']);
        $config = self::read();
        foreach ($values as $name => $value)
            $this->assertTrue($config->set($name, $value));

        foreach ([1, 2] as $round) {
            $config = self::read();
            foreach ($values as $name => $value)
                $this->assertSame($value, $config->$name, $name);
            $config->set('name', 'Round '.$round);
        }
    }

    public function testAnOldFileIsReadAsBefore(): void {
        $old = "---\nurl: https://example.test\nchyrp_url: https://example.test\nname: Site\nfeed_url:\nposts_per_page: 5\n".
               "default_group: 2\ncomments_per_page: 0\nversion: !!str \"2.10\"\nzip: !!str \"007\"\nscore: 1\nlist:\n  - a\n  -\n".
               "exact_settings: true\n";
        $expected = ['feed_url' => null, 'posts_per_page' => 5, 'default_group' => 2, 'comments_per_page' => 0,
                     'version' => '2.10', 'zip' => '007', 'score' => 1, 'list' => ['a']];
        file_put_contents($this->path(), self::PROTECTION.$old);

        $config = self::read();
        foreach ($expected as $name => $value)
            $this->assertSame($value, $config->$name, $name);

        $config->set('name', 'New');
        $config = self::read();
        $this->assertSame('New', $config->name);
        foreach ($expected as $name => $value)
            $this->assertSame($value, $config->$name, "$name, after saving");
    }

    public function testSavingKeepsWhatAnotherRequestSaved(): void {
        $this->write(['name' => 'Old', 'theme' => 'a', 'gone' => 'x']);
        $slow = self::read();
        $quick = self::read();
        $quick->set('name', 'New');
        $quick->remove('gone');

        $slow->set('theme', 'b');
        $slow->remove('missing');

        $config = self::read();
        $this->assertSame(['New', 'b'], [$config->name, $config->theme]);
        $this->assertFalse(isset($config->gone));
    }

    public function testManyRequestsAtOnce(): void {
        $this->write(['name' => 'Site', 'text' => str_repeat('long text ', 5000)]);
        $code = 'define("INCLUDES_DIR", $argv[1]); require $argv[2]."/helpers.php"; require $argv[2]."/lib/YAML.php"; require $argv[2]."/class/Config.php";'.
                'for ($i = 0; $i < 15; $i++) Config::current()->set("from_".$argv[3]."_".$i, "v".$i);';
        $running = [];
        foreach (range(1, 6) as $number)
            $running[] = proc_open([PHP_BINARY, '-d', 'error_reporting=0', '-r', $code, $this->folder, realpath(self::ROOT.'/includes'), (string) $number], [], $pipes);

        $reads = 0;
        do {
            $contents = file_get_contents($this->path());
            $this->assertStringStartsWith(self::PROTECTION, $contents);
            $this->assertSame('Site', \YAML::loadString(str_replace(self::PROTECTION, '', $contents))['name'] ?? null, 'Half a file was read.');
            $reads++;
        } while (array_filter($running, fn($process) => proc_get_status($process)['running']));

        $this->assertGreaterThan(1, $reads);
        $settings = \YAML::loadString(str_replace(self::PROTECTION, '', file_get_contents($this->path())));
        foreach (range(1, 6) as $number)
            for ($i = 0; $i < 15; $i++)
                $this->assertSame("v$i", $settings["from_{$number}_$i"] ?? null, "Setting $i of request $number was lost.");

        $this->assertCount(1, glob($this->folder.'/config*'));
    }

    public function testASymbolicLinkAndThePermissionsStay(): void {
        mkdir($this->folder.'/shared');
        $this->write(['name' => 'Old']);
        rename($this->path(), $this->folder.'/shared/settings.php');
        chmod($this->folder.'/shared/settings.php', 0600);
        symlink('shared/settings.php', $this->path());

        try {
            $this->assertTrue(self::read()->set('name', 'New'));
            clearstatcache();
            $this->assertTrue(is_link($this->path()));
            $this->assertSame('shared/settings.php', readlink($this->path()));
            $this->assertSame(0600, fileperms($this->folder.'/shared/settings.php') & 07777);
            $this->assertSame('New', self::read()->name);
            $this->assertSame(['settings.php'], array_values(array_diff(scandir($this->folder.'/shared'), ['.', '..'])));
        } finally {
            unlink($this->folder.'/shared/settings.php');
            rmdir($this->folder.'/shared');
        }
    }

    public function testAFolderThatCannotBeWrittenTo(): void {
        $this->write(['name' => str_repeat('A long name ', 50)]);
        $before = fileinode($this->path());
        chmod($this->folder, 0500);
        try {
            if (is_writable($this->folder))
                $this->markTestSkipped('This user can write anywhere.');

            $this->assertTrue(self::read()->set('name', 'New'));
            clearstatcache();
            $this->assertSame($before, fileinode($this->path()));
            $this->assertSame('New', self::read()->name);
            $this->assertStringNotContainsString('long name', file_get_contents($this->path()));
        } finally {
            chmod($this->folder, 0700);
        }
    }

    public function testAnInterruptedInstallationCanBeRepeated(): void {
        define('INSTALLING', true);
        foreach (['sql: ~', "sql:\n  host: a\nname: Half"] as $contents) {
            file_put_contents($this->path(), self::PROTECTION."---\n$contents\n");
            $config = self::read();
            foreach (['sql' => [], 'name' => 'Site', 'url' => 'https://example.test', 'chyrp_url' => 'https://example.test', 'sql ' => 'x'] as $name => $value)
                $this->assertTrue($config->set($name, $value));

            $config = self::read();
            $this->assertSame(['Site', 'https://example.test'], [$config->name, $config->url]);
        }
    }

    public function testDamagedFilesGiveAMessage(): void {
        $code = 'define("INCLUDES_DIR", $argv[1]); require $argv[2]."/helpers.php"; require $argv[2]."/lib/YAML.php"; require $argv[2]."/class/Config.php"; Config::current(); echo "read";';
        $run = fn() => shell_exec(implode(' ', array_map('escapeshellarg', [PHP_BINARY, '-d', 'error_reporting=0', '-r', $code, $this->folder, realpath(self::ROOT.'/includes')])));

        $this->write(['name' => 'Site']);
        $this->assertSame('read', $run());

        foreach (['', self::PROTECTION, self::PROTECTION."---\nsql:\n  host: a\n", self::PROTECTION."url: a\n\tb: c", self::PROTECTION."a:\n    url: c\n  d: e", 'text'] as $contents) {
            file_put_contents($this->path(), $contents);
            $this->assertStringContainsString("Chyrp can't read its settings.", (string) $run(), json_encode($contents));
            $this->assertSame($contents, file_get_contents($this->path()));
        }
    }
}
