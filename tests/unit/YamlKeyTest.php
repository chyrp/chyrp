<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/** Keys the YAML library would misread are quoted when dumped; other keys, and files written before, read as they did. */
final class YamlKeyTest extends UnitTestCase {
    public static function setUpBeforeClass(): void {
        self::load('lib/YAML.php');
    }

    public static function specialKeys(): array {
        $keys = ['"quoted"', "'single'", 'a: b', 'a:b', 'key:', ':', '#1', '# one', '- dash', '- dash:', '---', "it's: here", "'", "''", '"',
                 "'a': 'b'", "'a' and 'b'", ' padded '];
        return array_combine(array_map('json_encode', $keys), array_map(fn($key) => [$key], $keys));
    }

    #[DataProvider('specialKeys')]
    public function testSpecialKeysSurvive(string $key): void {
        foreach ([[$key => 'slug'], ['first' => 'one', $key => 'two', 'last' => 'three'], ['outer' => [$key => 'slug']],
                  [$key => ['inner' => 'slug']], [$key => "it's: 'quoted'"], [$key => str_repeat('long words ', 8).'end']] as $data)
            $this->assertSame($data, \YAML::load(\YAML::dump($data)));
    }

    public function testOrdinaryKeysAreNotQuoted(): void {
        $data = ['name' => 'a', 'two words' => 'b', "it's" => 'c', 'R&B "live"' => 'd', 'C#' => 'e', 'tag/(name)/' => 'f', '-dash' => 'g', 2024 => 'h'];
        $dump = \YAML::dump($data);
        $this->assertSame("---\nname: a\ntwo words: b\nit's: c\nR&B \"live\": d\nC#: e\ntag/(name)/: f\n-dash: g\n2024: h\n", $dump);
        $this->assertSame($data, \YAML::load($dump));
    }

    public function testKeysWrittenBeforeReadAsTheyDid(): void {
        $this->assertSame(['quoted' => 'a', 'single' => 'b', "a' and 'b" => 'c', 'url' => 'https://example.test/'],
                          \YAML::load("---\n\"quoted\": a\n'single': b\n'a' and 'b': c\nurl: https://example.test/\n"));
    }
}
