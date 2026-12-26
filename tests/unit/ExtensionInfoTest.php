<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/** Reading a module's or feather's info.yaml: text fields that YAML takes as something else are left out (#811). */
final class ExtensionInfoTest extends UnitTestCase {
    private string $folder;

    public static function setUpBeforeClass(): void {
        parent::setUpBeforeClass();
        self::load('lib/YAML.php');
    }

    protected function setUp(): void {
        $this->folder = sys_get_temp_dir().'/chyrp-test-'.bin2hex(random_bytes(4));
        mkdir($this->folder);
    }

    protected function tearDown(): void {
        unlink($this->folder.'/info.yaml');
        rmdir($this->folder);
    }

    private function info(string $yaml): array {
        file_put_contents($this->folder.'/info.yaml', $yaml);
        return extension_info($this->folder);
    }

    public static function fields(): array {
        return [['version'], ['url'], ['description'], ['help']];
    }

    #[DataProvider('fields')]
    public function testAFieldThatIsNotTextIsLeftOut(string $field): void {
        $this->assertSame(['name' => 'Test'], $this->info("name: Test\n$field: Two parts: one, two\n"));
        $this->assertSame(['name' => 'Test'], $this->info("name: Test\n$field: [one, two]\n"));
    }

    public function testANameThatIsNotTextIsTheFolders(): void {
        $name = ['name' => basename($this->folder)];
        $this->assertSame($name, $this->info("name: Two parts: one, two\n"));
        $this->assertSame(['url' => 'https://example.org/'] + $name, $this->info("url: https://example.org/\n"));
    }

    public function testOtherValuesStay(): void {
        $info = $this->info("name: Test\nversion: 1.5\ndescription: \"Two parts: one, two\"\nauthor:\n  name: Ann\ndepends: [tags]\n");
        $this->assertSame(['name' => 'Test', 'version' => 1.5, 'description' => 'Two parts: one, two',
                           'author' => ['name' => 'Ann'], 'depends' => ['tags']], $info);
    }
}
