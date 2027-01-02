<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Every template that comes with Chyrp (admin, modules, themes) compiles to
 * valid PHP and uses only filters that exist. Twig passes filters it doesn't
 * know to modules and otherwise prints the text unchanged, so a typo such as
 * "translare" would never show up at run time.
 */
final class TemplatesTest extends UnitTestCase {
    /**
     * @var string[] Filters that modules and feathers can provide: their
     * methods, the names they add aliases for, and Trigger's own entries.
     */
    private static array $module_filters;

    public static function setUpBeforeClass(): void {
        parent::setUpBeforeClass();
        self::loadTwig();
        twig_load_compiler();

        $names = [];
        foreach (['modules', 'feathers', 'includes'] as $dir) {
            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::ROOT."/$dir"));
            foreach ($files as $file) {
                if ($file->getExtension() !== 'php')
                    continue;
                $code = file_get_contents($file);
                foreach (['/function\s+&?\s*(\w+)\s*\(/',             # methods
                          '/addAlias\(\s*["\'](\w+)["\']/',           # $this->addAlias("markup_text", ...)
                          '/priorities\[\s*["\'](\w+)["\']\s*\]/'] as $pattern)  # Trigger's built-in entries
                    if (preg_match_all($pattern, $code, $m))
                        $names = array_merge($names, $m[1]);
            }
        }
        self::$module_filters = array_unique($names);
    }

    public static function templates(): array {
        $root = realpath(self::ROOT);
        $templates = [];
        foreach (['admin', 'modules', 'feathers', 'themes'] as $dir) {
            if (!is_dir("$root/$dir"))
                continue;
            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator("$root/$dir"));
            foreach ($files as $file)
                if ($file->getExtension() === 'twig') {
                    $name = substr($file->getPathname(), strlen($root) + 1);
                    $templates[$name] = [$name];
                }
        }
        ksort($templates);
        return $templates;
    }

    #[DataProvider('templates')]
    public function testCompilesWithKnownFilters(string $name): void {
        $node = twig_parse(file_get_contents(self::ROOT.'/'.$name), $name);
        $compiler = new \Twig_StringCompiler();
        $node->compile($compiler);
        $code = $compiler->getCode();

        # The compiled template must be valid PHP (throws ParseError otherwise).
        token_get_all($code, TOKEN_PARSE);

        preg_match_all('/twig_missing_filter\("(\w+)"/', $code, $m);
        $unknown = array_values(array_diff(array_unique($m[1]), self::$module_filters));
        $this->assertSame([], $unknown, "$name uses filters that neither Twig nor any module provides.");
    }

    public function testPermissionNamesAreEscaped(): void {
        $template = file_get_contents(self::ROOT.'/admin/themes/default/partials/permission_fields.twig');
        $this->assertSame(2, substr_count($template, '${ permission.name | translate(permission.domain) | escape }'));
        $this->assertSame(2, substr_count($template, 'permission.name'));
    }
}
