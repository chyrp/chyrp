<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/** The installer and the upgrader write the same rewrite rules and recognise those of earlier versions (#744). */
final class HtaccessRulesTest extends UnitTestCase {
    private const BLOCK = "<IfModule mod_rewrite.c>\nRewriteEngine On\nRewriteBase /blog/\nRewriteCond %%{REQUEST_FILENAME} !-f\n".
                          "RewriteCond %%{REQUEST_FILENAME} !-d\n%s</IfModule>";

    protected function setUp(): void {
        self::load('helpers/schema.php');
    }

    public static function texts(): array {
        return ['installer before 2.20'  => [sprintf(self::BLOCK, "RewriteRule ^.+$ index.php [L]\n"), true],
                'upgrader before 2.20'   => [sprintf(self::BLOCK, "RewriteRule ^.+$ index.php [L]\nRewriteRule ^.+\\.twig$ index.php [L]\n"), true],
                'images rule'            => [sprintf(self::BLOCK, "RewriteRule !\\.(gif|jpg|png|css) index.php [L]\n"), true],
                'indented'               => [str_replace("\nRewrite", "\n    Rewrite", sprintf(self::BLOCK, "RewriteRule ^.+$ index.php [L]\n")), true],
                'Windows line endings'   => [str_replace("\n", "\r\n", sprintf(self::BLOCK, "RewriteRule ^.+$ index.php [L]\n")), true],
                'among other rules'      => ["Options -Indexes\n\n".sprintf(self::BLOCK, "RewriteRule ^.+$ index.php [L]\n")."\n# end\n", true],
                'other base'             => [str_replace('/blog/', '/', sprintf(self::BLOCK, "RewriteRule ^.+$ index.php [L]\n")), false],
                'other rule'             => [sprintf(self::BLOCK, "RewriteRule ^(.*)$ other.php [L]\n"), false],
                'empty'                  => ['', false]];
    }

    #[DataProvider('texts')]
    public function testRecognisedRules(string $text, bool $expected): void {
        $this->assertSame($expected, htaccess_has_rules($text, '/blog/'));
    }

    public function testWrittenRulesAreRecognised(): void {
        foreach (['/', '/blog/', '/my.blog/'] as $base)
            $this->assertTrue(htaccess_has_rules(htaccess_rules($base), $base), $base);

        $this->assertFalse(htaccess_has_rules(htaccess_rules('/myxblog/'), '/my.blog/'));
        $this->assertStringContainsString("RewriteRule ^.+\\.twig$ index.php [L]\n", htaccess_rules('/'));
    }
}
