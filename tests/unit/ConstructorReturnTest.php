<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;

/** No constructor in Chyrp's own PHP returns a value, which PHP 8.6 deprecates. */
final class ConstructorReturnTest extends UnitTestCase {
    /** @return string[] "file:line" of each return with a value inside a constructor in $source. */
    private static function returnsInConstructors(string $source, string $file): array {
        $tokens = token_get_all($source);
        $found = [];

        for ($i = 0, $count = count($tokens); $i < $count; $i++) {
            if (!is_array($tokens[$i]) or $tokens[$i][0] !== T_FUNCTION)
                continue;

            $j = $i + 1;
            while (is_array($tokens[$j]) and in_array($tokens[$j][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT]))
                $j++;
            if (!is_array($tokens[$j]) or strtolower($tokens[$j][1]) !== '__construct')
                continue;

            while ($j < $count and $tokens[$j] !== '{' and $tokens[$j] !== ';')
                $j++;
            if ($j >= $count or $tokens[$j] === ';')
                continue;

            $closures = [];
            $closure_next = false;
            for ($depth = 0; $j < $count; $j++) {
                if ($tokens[$j] === '{' or (is_array($tokens[$j]) and in_array($tokens[$j][0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES]))) {
                    $depth++;
                    if ($closure_next and $tokens[$j] === '{') {
                        $closures[] = $depth;
                        $closure_next = false;
                    }
                } elseif ($tokens[$j] === '}') {
                    if (end($closures) === $depth)
                        array_pop($closures);
                    if (--$depth === 0)
                        break;
                } elseif (is_array($tokens[$j]) and $tokens[$j][0] === T_FUNCTION)
                    $closure_next = true;
                elseif (is_array($tokens[$j]) and $tokens[$j][0] === T_RETURN and empty($closures)) {
                    $k = $j + 1;
                    while (is_array($tokens[$k]) and $tokens[$k][0] === T_WHITESPACE)
                        $k++;
                    if ($tokens[$k] !== ';')
                        $found[] = $file.':'.$tokens[$j][2];
                }
            }
        }

        return $found;
    }

    public function testTheCheckFindsReturnedValues(): void {
        $this->assertSame(['x.php:3'], self::returnsInConstructors("<?php class A {\n    function __construct() {\n        return false;\n    }\n}", 'x.php'));
        $this->assertSame([], self::returnsInConstructors("<?php class A {\n    function __construct() {\n        if (1) { return; }\n        usort(\$a, function (\$x, \$y) { return \$x - \$y; });\n    }\n    function f() { return 1; }\n}", 'x.php'));
    }

    public function testConstructorsReturnNothing(): void {
        $root = realpath(self::ROOT);
        $skip = '#^/(\.git|\.claude|includes/lib|node_modules|vendor|tests|tools|dist)/#';
        $found = [];

        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            $path = substr($file->getPathname(), strlen($root));
            if ($file->getExtension() === 'php' and !preg_match($skip, $path))
                $found = array_merge($found, self::returnsInConstructors(file_get_contents($file->getPathname()), ltrim($path, '/')));
        }

        $this->assertSame([], $found, 'Constructors return values.');
    }
}
