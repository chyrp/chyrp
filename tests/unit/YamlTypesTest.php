<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/** With the option "types", every value is read back with its type; without it, values are written as before. */
final class YamlTypesTest extends UnitTestCase {
    public static function setUpBeforeClass(): void {
        self::load('lib/YAML.php');
        require_once self::ROOT.'/includes/helpers/text.php';
    }

    public static function values(): array {
        return ['empty text' => ['', "a: !!str \"\"\n", "a:\n"],
                'text 0' => ['0', "a: !!str \"0\"\n", "a: 0\n"],
                'text 5' => ['5', "a: !!str \"5\"\n", "a: 5\n"],
                'text 007' => ['007', "a: !!str \"007\"\n", "a: !!str \"007\"\n"],
                'version' => ['2.10', "a: !!str \"2.10\"\n", "a: !!str \"2.10\"\n"],
                'colon' => ['a: b', "a: |-\n  a: b\n", "a: |-\n  a: b\n"],
                'text' => ['text', "a: text\n", "a: text\n"],
                'number 0' => [0, "a: 0\n", "a: 0\n"],
                'number 5' => [5, "a: 5\n", "a: 5\n"],
                'float' => [1.5, "a: 1.5\n", "a: 1.5\n"],
                'whole float' => [2.0, "a: 2.0\n", "a: 2\n"],
                'false' => [false, "a: false\n", "a: false\n"],
                'true' => [true, "a: true\n", "a: true\n"],
                'null' => [null, "a: ~\n", "a: ~\n"],
                'empty array' => [[], "a: []\n", "a: []\n"]];
    }

    #[DataProvider('values')]
    public function testValuesKeepTheirTypes(mixed $value, string $typed, string $before): void {
        $this->assertSame("---\n$typed", \YAML::dump(['a' => $value], ['types' => true]));
        $this->assertSame("---\n$before", \YAML::dump(['a' => $value]));

        foreach ([['a' => $value], [$value], ['b', $value], ['a' => ['b' => ['c' => $value, 'd' => ['e', $value]]], 'f' => $value]] as $data)
            $this->assertSame($data, \YAML::loadString(\YAML::dump($data, ['types' => true])));
    }

    public function testANestedArray(): void {
        $data = ['list' => ['', '0', 0, false, '2.10', 'a: b', ['x' => '', 'y' => '1', 'z' => [1, '1']], null],
                 'map' => ['empty' => '', 'zero' => '0', 'number' => 0, 'none' => null, 7 => 'seven']];
        $this->assertSame($data, \YAML::loadString(\YAML::dump($data, ['types' => true])));
    }

    public function testWhatTheOldWriterProducedReadsAsBefore(): void {
        $this->assertSame(['a' => null, 'b' => 0, 'c' => 5, 'd' => '2.10', 'e' => 2, 'f' => 'a: b', 'g' => ['x']],
                          \YAML::loadString("---\na:\nb: 0\nc: 5\nd: !!str \"2.10\"\ne: 2\nf: !!str \"a: b\"\ng:\n  - x\n  -\n"));
    }

    public function testFormNumbers(): void {
        $this->assertSame([5, 0, null, '-5', '2.5', 'abc', ' 5', 7], array_map('form_number', ['5', '0', '', '-5', '2.5', 'abc', ' 5', 7]));
    }
}
