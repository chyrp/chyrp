<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/** Text is read as text, files only where a path is expected, and malformed text ends in an exception. */
final class YamlStringTest extends UnitTestCase {
    public static function setUpBeforeClass(): void {
        self::load('lib/YAML.php');
    }

    public function testStringsAreNotTakenForPaths(): void {
        $path = realpath(self::ROOT.'/modules/tags/info.yaml');
        $this->assertSame('Tagginator', \YAML::load($path)['name'] ?? null);
        $this->assertSame([], \YAML::loadString($path));
    }

    public function testPhpTagsAreOrdinaryText(): void {
        $data = ['value' => '!php/array [a]', 'list' => ['!php/hash b']];
        $this->assertSame($data, \YAML::loadString(\YAML::dump($data)));
    }

    public function testNestedAndLongListsAreRead(): void {
        $this->assertSame(['a' => [[['b']]]], \YAML::loadString('a: [[[b]]]'));
        $this->assertSame(['a' => ['b' => ['c' => 'd']]], \YAML::loadString('a: b: c: d'));
        $this->assertCount(500, \YAML::loadString('a: ['.implode(', ', range(1, 500)).']')['a']);
    }

    public static function malformed(): array {
        return ['tab' => ["a: b\n\tc: d"], 'unknown indent' => ["a:\n    b: c\n  d: e"],
                'too deep' => ['a: '.str_repeat('[', 200).'b'.str_repeat(']', 200)],
                'too many pairs' => ['a: '.str_repeat('b: ', 200).'c']];
    }

    #[DataProvider('malformed')]
    public function testMalformedTextThrows(string $yaml): void {
        $this->expectException(\Horde_Yaml_Exception::class);
        \YAML::loadString($yaml);
    }
}
