<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;

/** tools/style.php, run on files in a throwaway git repository. */
final class StyleToolTest extends UnitTestCase {
    private string $dir;

    protected function setUp(): void {
        $this->dir = sys_get_temp_dir().'/chyrp-style-'.bin2hex(random_bytes(6));
        mkdir($this->dir.'/tools', 0777, true);
        copy(self::ROOT.'/tools/style.php', $this->dir.'/tools/style.php');
        $this->git('init -q');
    }

    protected function tearDown(): void {
        exec('rm -rf '.escapeshellarg($this->dir));
    }

    private function git(string $args): void {
        exec('cd '.escapeshellarg($this->dir).' && git -c user.name=t -c user.email=t@example.test '.$args.' 2>&1', $out, $status);
        $this->assertSame(0, $status, implode("\n", $out));
    }

    private function write(string $file, string $source): void {
        file_put_contents($this->dir.'/'.$file, $source);
        $this->git('add -A');
    }

    /** @return array{int, string} The exit status and the output. */
    private function style(string $args): array {
        exec('cd '.escapeshellarg($this->dir).' && '.escapeshellarg(PHP_BINARY).' tools/style.php '.$args.' 2>&1', $out, $status);
        return [$status, implode("\n", $out)];
    }

    public function testEachRuleIsReported(): void {
        $this->write('sample.php', "<?php\nfunction sampleThing(\$fooBar)\n{\n    // note\n\t\$a = array(\n        \"x\",\n    );\n".
                                   "    if (\$fooBar) {\n        return \$a;\n    }\n    return f( \$a ,1);\n}\n");
        [$status, $output] = $this->style('sample.php');

        $this->assertSame(1, $status);
        foreach (['quotes', 'tabs', 'braces', 'comments', 'spaces', 'arrays', 'names', 'shortcuts'] as $rule)
            $this->assertStringContainsString("($rule)", $output, "The $rule rule wasn't reported.");
    }

    public function testFixKeepsEveryStringValue(): void {
        $strings = ['"plain"', '"with \"quotes\""', '"costs \$5"', '"back\\\\slash"', '"trailing\\\\"', '"regex \d+"',
                    '"new\nline"', '"it\'s"', '""', '"tab\there"', '"\x41"'];
        $this->write('strings.php', "<?php\nreturn array(".implode(",\n             ", $strings).");\n");
        $before = include $this->dir.'/strings.php';

        [$status, $output] = $this->style('--fix strings.php');
        $this->assertSame(0, $status, $output);
        $this->assertSame($before, include $this->dir.'/strings.php');

        $fixed = file_get_contents($this->dir.'/strings.php');
        foreach (["'plain'", "'with \"quotes\"'", "'costs \$5'", "'back\\\\slash'", "''", '"new\nline"', '"it\'s"', '"\x41"'] as $literal)
            $this->assertStringContainsString($literal, $fixed);
    }

    public function testFixLeavesNamesAndShortcutsToFixByHand(): void {
        $this->write('hand.php', "<?php\nfunction run(\$fooBar) {\n    if (\$fooBar) {\n        return 1;\n    }\n\n    return 2;\n}\n");
        [$status, $output] = $this->style('--fix hand.php');

        $this->assertSame(1, $status);
        $this->assertStringContainsString('(names)', $output);
        $this->assertStringContainsString('(shortcuts)', $output);
        $this->assertStringContainsString('left to fix by hand', $output);
    }

    public function testArraysAreLinedUpWithoutTouchingHeredocs(): void {
        $source = "<?php\nreturn array(\n    'a' => 1,\n    'b' => <<<'MD'\n  indented body\nMD\n,\n    'c' => array(\n        'd',\n    ),\n);\n";
        $this->write('arrays.php', $source);
        $before = include $this->dir.'/arrays.php';

        $this->style('--fix arrays.php');
        $fixed = file_get_contents($this->dir.'/arrays.php');

        $this->assertSame($before, include $this->dir.'/arrays.php');
        $this->assertStringContainsString("return array('a' => 1,\n             'b' => <<<'MD'\n  indented body\nMD", $fixed);
        $this->assertStringContainsString("'c' => array('d'))", $fixed);
        [$status] = $this->style('arrays.php');
        $this->assertSame(0, $status, 'The fixed arrays still have problems.');
    }

    public function testDiffChecksAndFixesOnlyAddedLines(): void {
        $this->write('legacy.php', "<?php\nfunction legacy()\n{\n    return \"old\";\n}\n");
        $this->git('commit -qm base');
        file_put_contents($this->dir.'/legacy.php', "\nfunction fresh()\n{\n    return \"new\";\n}\n", FILE_APPEND);

        [$status, $output] = $this->style('--diff=HEAD');
        $this->assertSame(1, $status);
        $this->assertStringNotContainsString('legacy.php:3:', $output);
        $this->assertStringNotContainsString('legacy.php:4:', $output);
        $this->assertStringContainsString('legacy.php:8: put the opening brace on the same line (braces)', $output);
        $this->assertStringContainsString('legacy.php:9: use single quotes (quotes)', $output);

        $this->style('--diff=HEAD --fix');
        $fixed = file_get_contents($this->dir.'/legacy.php');
        $this->assertStringContainsString("function legacy()\n{\n    return \"old\";", $fixed, 'Older lines were changed.');
        $this->assertStringContainsString("function fresh() {\n    return 'new';", $fixed);
    }
}
