<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/** Every text is read back as it was dumped, wherever it is in the data, and files written before read as they did. */
final class YamlTextTest extends UnitTestCase {
    public static function setUpBeforeClass(): void {
        self::load('lib/YAML.php');
    }

    public static function texts(): array {
        $texts = ['frac{1}{2}', '\\frac{1}{2}', '{"a":"b"}', '{a: b}', 'a {b}', '{', '}', '{}', '[]', '[text]', '[a, b]', '"quoted"', "'quoted'", '"q\\"', "'\\'", '\\',
                  'C:\\notes\\', 'true', 'No', 'off', 'null', '~', '+', '-', '.nan', '007', '1.50', '1e5', '-0', '- a', '-', '--- a', '# a', 'a # b', 'a #b', '*ref', '&ref b', '* a', '> a', '|',
                  '>-', '| a', '!!str "a"', '!!str a', 'a: b', 'a:', ': a', 'a: b: c', 'a" : "b', ' a', 'a ', "a\n", "\na", "a\n\n", "a\r\nb", "a\rb", "a\tb", "\ta", "  a\n    b\n  c", "a\n0\nb",
                  'a ?> b', '<?php a', '?>', str_repeat('long words ', 12), str_repeat('two  spaces ', 12), str_repeat('x', 300), str_repeat('{a} ', 30), "caf\u{e9} \u{1f389} \u{2028}", "a\0b",
                  '', '0', '5', '2013', '9223372036854775807', '9223372036854775808', '+5', '-1', '0x1A', '2.20'];
        return array_combine(array_map(fn($text) => substr(json_encode($text), 0, 60), $texts), array_map(fn($text) => [$text], $texts));
    }

    #[DataProvider('texts')]
    public function testTextsSurvive(string $text): void {
        foreach ([['a' => $text], ['a' => $text, 'b' => 'c'], [$text], [$text, 'c', $text], ['a' => ['b' => ['c' => $text, 'd' => [$text, 'e']]], 'f' => $text],
                  ["it's: a" => $text, '"b"' => $text]] as $data)
            $this->assertSame($data, \YAML::loadString(\YAML::dump($data)));
    }

    public function testOrdinaryValuesLookAsBefore(): void {
        $data = ['name' => 'My Site', 'url' => 'https://example.test/', 'posts' => 5, 'on' => true, 'list' => ['a', 'b'], 'none' => null, 'text' => "a\nb", 'c' => 'it\'s "d"'];
        $this->assertSame("---\nname: My Site\nurl: https://example.test/\nposts: 5\non: true\nlist:\n  - a\n  - b\nnone: ~\ntext: |-\n  a\n  b\nc: it's \"d\"\n", \YAML::dump($data));
    }

    public function testEmptyTextsAndDigitsHaveATypeAndFilesWithoutItReadAsBefore(): void {
        $this->assertSame("---\nnone: !!str \"\"\nposts: !!str \"5\"\nlist:\n  - !!str \"\"\n  - !!str \"0\"\n  - 0\n",
                          \YAML::dump(['none' => '', 'posts' => '5', 'list' => ['', '0', 0]]));
        $this->assertSame(['none' => null, 'posts' => 5, 'zero' => 0], \YAML::loadString("---\nnone:\nposts: 5\nzero: 0\n"));
    }

    public function testPhpTagsAreEncoded(): void {
        $dump = \YAML::dump(['a' => 'b ?> c', 'd' => '<?php e']);
        $this->assertStringNotContainsString('?>', $dump);
        $this->assertStringNotContainsString('<?', $dump);
    }

    public function testTextsThatEndInABraceDoNotStopThePage(): void {
        $this->assertSame(['a' => 'frac{1}{2}', 'b' => '{"c":"d"}', 'e' => 'f'], \YAML::loadString("a: frac{1}{2}\nb: {\"c\":\"d\"}\ne: f"));
        $this->assertSame(['a' => ['b' => 'c', 'd' => 1]], \YAML::loadString('a: {b: c, d: 1}'));
    }

    public function testTagsStoredBeforeAndAfterAreFound(): void {
        require_once self::ROOT.'/includes/class/Modules.php';
        require_once self::ROOT.'/modules/tags/tags.php';
        $found = function (string $slug, string $stored): bool {
            foreach (\Tags::yaml_matches($slug) as $like)
                if (preg_match('/^'.str_replace('%', '.*', preg_quote($like, '/')).'$/s', $stored))
                    return true;
            return false;
        };

        foreach (['true', 'no', '007', '1.5', 'plain', 'two-words', '2013', str_repeat('long-slug-', 8).'end'] as $slug)
            $this->assertTrue($found($slug, \YAML::dump(['First' => 'first', 'Tag' => $slug, 'Last' => 'last'])), $slug);

        foreach (['true', 'no', '007', '1.5', 'plain', '2013'] as $slug)
            $this->assertTrue($found($slug, "---\nFirst: first\nTag: $slug\nLast: last\n"), "$slug, stored by 2.12");

        # "/tag/plain%20" asks for "plain" and an empty name.
        foreach (["---\nTag: plain\n", \YAML::dump(['Tag' => '2013'])] as $stored)
            $this->assertTrue($found('', $stored), "An empty name doesn't match $stored");

        $this->assertFalse($found('true', "---\nTag: true-story\n"));
        $this->assertFalse($found('true', \YAML::dump(['Tag' => 'untrue'])));
    }
}
