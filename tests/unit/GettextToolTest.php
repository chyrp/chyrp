<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;

/** tools/gettext.php reads single- and double-quoted strings as the same messages. */
final class GettextToolTest extends UnitTestCase {
    public function testQuoteStyleDoesNotSplitMessages(): void {
        $dir = sys_get_temp_dir().'/chyrp-gettext-'.bin2hex(random_bytes(6));
        mkdir($dir);
        file_put_contents($dir.'/sample.php', "<?php\n__('Error');\n__(\"Error\");\n__('Say \"hi\"');\n__('A \\\\ backslash');\n__(\"It's\");\n");

        exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(self::ROOT.'/tools/gettext.php').' '.escapeshellarg($dir).' 2>&1', $out, $status);
        exec('rm -rf '.escapeshellarg($dir));
        $pot = implode("\n", $out);

        $this->assertSame(0, $status, $pot);
        $this->assertSame(1, substr_count($pot, "msgid \"Error\"\n"), 'Error is listed more than once, or not at all.');
        $this->assertStringContainsString('msgid "Say \"hi\""', $pot);
        $this->assertStringContainsString('msgid "A \\\\ backslash"', $pot);
        $this->assertStringContainsString('msgid "It\'s"', $pot);
        $this->assertStringNotContainsString("msgid '", $pot);
    }

    public function testSingleQuotedDomainsAreFound(): void {
        $dir = sys_get_temp_dir().'/chyrp-gettext-'.bin2hex(random_bytes(6));
        mkdir($dir);
        file_put_contents($dir.'/sample.php', "<?php\n__('Single', 'sample');\n__(\"Double\", \"sample\");\n_f('Formatted %s', array(1), 'sample');\n__('Other', 'elsewhere');\n");

        exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(self::ROOT.'/tools/gettext.php').' '.escapeshellarg($dir).' --domain=sample 2>&1', $out, $status);
        exec('rm -rf '.escapeshellarg($dir));
        $pot = implode("\n", $out);

        $this->assertSame(0, $status, $pot);
        foreach (['Single', 'Double', 'Formatted %s'] as $message)
            $this->assertStringContainsString("msgid \"$message\"", $pot);
        $this->assertStringNotContainsString('msgid "Other"', $pot);
    }
}
