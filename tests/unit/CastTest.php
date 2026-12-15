<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;

/** Chyrp's PHP uses only the cast names PHP 8.5 doesn't deprecate. */
#[\PHPUnit\Framework\Attributes\IgnoreDeprecations]
final class CastTest extends UnitTestCase {
    private const CASTS = [T_INT_CAST, T_DOUBLE_CAST, T_STRING_CAST, T_BOOL_CAST];
    private const CANONICAL = ['int', 'float', 'string', 'bool'];

    /** @return string[] "file:line (cast)" of each non-canonical cast in $source. */
    private static function nonCanonicalCasts(string $source, string $file): array {
        $found = [];

        foreach (token_get_all($source) as $token) {
            if (!is_array($token) or !in_array($token[0], self::CASTS))
                continue;

            $name = strtolower(preg_replace('/[\s()]+/', '', $token[1]));
            if (!in_array($name, self::CANONICAL))
                $found[] = $file.':'.$token[2].' ('.$name.')';
        }

        return $found;
    }

    public function testTheCheckFindsNonCanonicalCasts(): void {
        $this->assertSame(
            ['x.php:2 (double)', 'x.php:3 (boolean)', 'x.php:4 (integer)', 'x.php:5 (binary)'],
            self::nonCanonicalCasts("<?php\n\$a = (double) \$x;\n\$b = ( Boolean )\$x;\n\$c = (integer)\$x;\n\$d = (binary)\$x;", 'x.php')
        );
        $this->assertSame([], self::nonCanonicalCasts('<?php $a = (float) $x; $b = (bool) $x; $c = (int) $x; $d = (string) $x;', 'x.php'));
    }

    public function testCastsAreCanonical(): void {
        $root = realpath(self::ROOT);
        $skip = '#(^|/)(\.git|\.claude|node_modules|vendor|dist)/|^/includes/lib/packages/#';
        $found = [];

        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            $path = substr($file->getPathname(), strlen($root));
            if ($file->getExtension() === 'php' and !preg_match($skip, $path))
                $found = array_merge($found, self::nonCanonicalCasts(file_get_contents($file->getPathname()), ltrim($path, '/')));
        }

        $this->assertSame([], $found, 'Non-canonical casts are deprecated on PHP 8.5.');
    }

    public function testXmlRpcDecodesDoublesAndBooleans(): void {
        $level = error_reporting(E_ALL & ~E_DEPRECATED);
        self::load('lib/ixr.php');
        error_reporting($level);

        $message = new \IXR_Message(
            '<?xml version="1.0"?><methodCall><methodName>test</methodName><params>'.
            '<param><value><double>1.5</double></value></param>'.
            '<param><value><double>-2</double></value></param>'.
            '<param><value><boolean>1</boolean></value></param>'.
            '<param><value><boolean>0</boolean></value></param>'.
            '</params></methodCall>'
        );

        $this->assertTrue($message->parse());
        $this->assertSame([1.5, -2.0, true, false], $message->params);
    }
}
