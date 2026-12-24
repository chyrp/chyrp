<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/** Quoted text that starts like an anchor or an alias is read as written. */
final class YamlQuotedAnchorTest extends UnitTestCase {
    public static function setUpBeforeClass(): void {
        self::load('lib/YAML.php');
    }

    public static function quoted(): array {
        return ['entity' => ['title: "&lt;i&gt; x"', ['title' => '&lt;i&gt; x']],
                'single quotes' => ["title: '&amp; co'", ['title' => '&amp; co']],
                'asterisk' => ['title: "*bold* text"', ['title' => '*bold* text']],
                'list item' => ['- "&lt;b&gt; y"', ['&lt;b&gt; y']],
                'inline list' => ['a: ["&lt;i&gt; x", "*y z"]', ['a' => ['&lt;i&gt; x', '*y z']]]];
    }

    #[DataProvider('quoted')]
    public function testQuotedTextIsKept(string $yaml, array $expected): void {
        $this->assertSame($expected, \YAML::loadString($yaml));
    }

    public function testDumpedTextIsKept(): void {
        $data = ['description' => '&lt;i&gt; x', 'other' => '*y z'];
        $this->assertSame($data, \YAML::loadString(\YAML::dump($data)));
    }

    public function testUnquotedAnchorsAndAliasesStillWork(): void {
        $this->assertSame(['a' => 'one', 'b' => 'one'], \YAML::loadString("a: &x one\nb: *x"));
    }
}
