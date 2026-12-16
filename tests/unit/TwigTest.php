<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The template engine (includes/lib/twig/): Chyrp's own Twig, with $var and
 * ${ expression } output. Templates are written to a temporary folder and
 * rendered through the normal loader, without a cache.
 */
final class TwigTest extends UnitTestCase {
    private static string $dir;
    private static int $count = 0;

    public static function setUpBeforeClass(): void {
        parent::setUpBeforeClass();
        self::loadTwig();

        self::$dir = sys_get_temp_dir().'/chyrp-twig-'.bin2hex(random_bytes(6));
        mkdir(self::$dir);
    }

    public static function tearDownAfterClass(): void {
        array_map('unlink', glob(self::$dir.'/*'));
        rmdir(self::$dir);
    }

    /**
     * Renders $source with $context. Each call uses a new template name: the
     * engine keeps compiled templates as classes named after the template.
     * $others are extra templates (name => source) it can extend or include.
     */
    private static function render(string $source, array $context = [], array $others = []): string {
        foreach ($others as $name => $other)
            file_put_contents(self::$dir.'/'.$name, $other);

        $name = 'test'.(++self::$count).'.twig';
        file_put_contents(self::$dir.'/'.$name, $source);

        $loader = new \Twig_Loader(self::$dir);
        return $loader->getTemplate($name)->render($context);
    }

    public function testPrintsVariablesAndAttributes(): void {
        $user = new class {
            public $name = 'Ann';
            public function greeting() { return 'Hello'; }
        };

        $this->assertSame('Hi Ann!', self::render('Hi $name!', ['name' => 'Ann']));
        $this->assertSame('Ann ANN', self::render('$user.name ${ user.name | upper }', ['user' => ['name' => 'Ann']]));
        $this->assertSame('Hello, Ann', self::render('$user.greeting, $user.name', ['user' => $user]));
    }

    public function testDollarSignsThatDontStartAVariable(): void {
        $this->assertSame('costs $ 5, $', self::render('costs $ 5, $'));
        $this->assertSame('$("#id")', self::render('$("#id")'));
    }

    public function testDoubleDollarPrintsADollarSign(): void {
        $this->assertSame('costs $5', self::render('costs $$5'));
        $this->assertSame('$("#id").hide()', self::render('$$("#id").hide()'));
        $this->assertSame('$9.99', self::render('$$price', ['price' => '9.99']));
    }

    public function testDoesNotEscapeUnlessAsked(): void {
        $context = ['html' => '<em>&</em>'];

        $this->assertSame('<em>&</em>', self::render('$html', $context));
        $this->assertSame('&lt;em&gt;&amp;&lt;/em&gt;', self::render('${ html | escape }', $context));
    }

    public function testCommentsAreDropped(): void {
        $this->assertSame('before after', self::render("before {# a\ncomment #}after"));
    }

    public function testExpressions(): void {
        $this->assertSame('7', self::render('${ 1 + 2 * 3 }'));
        $this->assertSame('yes', self::render('{% if a == "x" and not b and 2 > 1 %}yes{% endif %}', ['a' => 'x', 'b' => false]));
        $this->assertSame('ab', self::render('${ "a" ~ "b" }'));
    }

    public function testTagsAndExpressionsCanSpanLines(): void {
        $context = ['a' => true, 'b' => true, 'name' => 'ann', 'xs' => [1, 2]];

        $this->assertSame('yes', self::render("{% if a\n   and b %}yes{% endif %}", $context));
        $this->assertSame('ANN', self::render("\${ name\n  | upper\n}", $context));
        $this->assertSame('1, 2', self::render("{% for x in\n    xs %}\$x{% if not loop.last %}, {% endif %}{% endfor %}", $context));
    }

    public function testIfElseifElse(): void {
        $template = '{% if a %}A{% elseif b %}B{% else %}C{% endif %}';

        $this->assertSame('A', self::render($template, ['a' => true, 'b' => true]));
        $this->assertSame('B', self::render($template, ['a' => false, 'b' => true]));
        $this->assertSame('C', self::render($template, ['a' => false, 'b' => false]));
    }

    public function testForLoops(): void {
        $template = '{% for x in xs %}${ loop.index }:$x{% if not loop.last %}, {% endif %}{% else %}none{% endfor %}';

        $this->assertSame('1:a, 2:b, 3:c', self::render($template, ['xs' => ['a', 'b', 'c']]));
        $this->assertSame('none', self::render($template, ['xs' => []]));
        $this->assertSame('a=1;b=2;', self::render('{% for k, v in map | items %}$k=$v;{% endfor %}', ['map' => ['a' => 1, 'b' => 2]]));
    }

    public function testExtendsBlocksAndSuper(): void {
        $base = 'base'.self::$count.'.twig';
        $html = self::render(
            '{% extends "'.$base.'" %}{% block body %}child, {% super %}{% endblock %}',
            [],
            [$base => '<{% block title %}Title{% endblock %}|{% block body %}base{% endblock %}>']
        );

        $this->assertSame('<Title|child, base>', $html);
    }

    public function testInclude(): void {
        $part = 'part'.self::$count.'.twig';

        $this->assertSame('[part 1]', self::render('[{% include "'.$part.'" %}]', ['n' => 1], [$part => 'part $n']));
    }

    public static function filters(): array {
        return [
            'format' =>          ['${ "Hello, %s!" | format(name) }', 'Hello, Ann!'],
            'fallback' =>        ['${ missing | fallback("Guest") }', 'Guest'],
            'fallback unused' => ['${ name | fallback("Guest") }', 'Ann'],
            'translate' =>       ['${ "Write" | translate }', 'Write'],
            'upper, lower' =>    ['${ "Ab" | upper }${ "Ab" | lower }', 'ABab'],
            'capitalize' =>      ['${ "hello world" | capitalize }', 'Hello world'],
            'split and join' =>  ['${ "a,b,c" | split(",") | join("+") }', 'a+b+c'],
            'length' =>          ['${ list | length }', '3'],
            'first, last' =>     ['${ list | first }${ list | last }', 'xz'],
            'replace' =>         ['${ "a_b" | replace("_", " ") }', 'a b'],
            'urlencode' =>       ['${ "a b&c" | urlencode }', 'a+b%26c'],
            'default' =>         ['${ missing | default("none") }', 'none'],
            'default, empty' =>  ['[${ "" | default("none") }]', '[]'],      # only undefined values
            'fallback, empty' => ['${ "" | fallback("none") }', 'none'],    # empty ones too
            'repeat' =>          ['${ "ab" | repeat(3) }', 'ababab'],
            'selected' =>        ['<li${ "a" | selected("a") }>', '<li class="selected">'],
            'checked' =>         ['<input${ true | checked } />', '<input checked="checked" />'],
            'option_selected' => ['<option${ "x" | option_selected("x") }>', '<option selected="selected">'],
            'chained' =>         ['${ "a,b" | split(",") | first | upper }', 'A'],
        ];
    }

    #[DataProvider('filters')]
    public function testFilters(string $template, string $expected): void {
        $this->assertSame($expected, self::render($template, ['name' => 'Ann', 'list' => ['x', 'y', 'z']]));
    }

    public function testUnknownFiltersGoToModules(): void {
        # "shout" is a module filter in tests/src/twig_stubs.php.
        $this->assertSame('HEY!', self::render('${ "hey" | shout }'));
    }

    public function testUnknownFiltersWithoutAModuleReturnTheTextUnchanged(): void {
        # So a typo like "translare" goes unnoticed at run time;
        # TemplatesTest checks Chyrp's own templates for unknown filters.
        $this->assertSame('hey', self::render('${ "hey" | no_such_filter }'));
    }

    public static function syntaxErrors(): array {
        return [
            'empty if' =>           ['{% if %}x{% endif %}', 'unexpected token', 1],
            'unclosed output' =>    ['${ name', 'unexpected token', 1],
            'unknown directive' =>  ["a\nb\n{% endif %}", 'unknown directive', 3],
            'after a comment' =>    ["{# one\ntwo #}\n{% for x in %}", 'unexpected token', 3],
            'unclosed comment' =>   ["a\n{# never closed", 'unclosed comment', 2],
            'unclosed if' =>        ["a\n{% if name %}\nb", 'unclosed if', 2],
            'unclosed else' =>      ["{% if name %}\na\n{% else %}\nb", 'unclosed if', 1],
            'unclosed elseif' =>    ["{% if name %}\na\n{% elseif x %}\nb", 'unclosed if', 1],
            'unclosed outer if' =>  ["{% if name %}\n{% if x %}a{% endif %}\nb", 'unclosed if', 1],
            'unclosed inner if' =>  ["{% if name %}\n{% if x %}a\n{% endif %}", 'unclosed if', 1],
            'after a long tag' =>   ["{% if a\nand b\n%}\n{% endif %}{% endif %}", 'unknown directive', 4],
        ];
    }

    #[DataProvider('syntaxErrors')]
    public function testSyntaxErrorsNameTheTemplateAndLine(string $source, string $error, int $line): void {
        $name = 'test'.(self::$count + 1).'.twig';

        try {
            self::render($source);
            $this->fail('No syntax error');
        } catch (\Twig_SyntaxError $e) {
            $this->assertSame("$error in $name on line $line", $e->getMessage());
            $this->assertSame($line, $e->lineno);
        }
    }

    #[DataProvider('conditionalExpressions')]
    public function testConditionalExpressions(string $source, string $expected): void {
        $context = ['yes' => true, 'no' => false, 'name' => 'Ann', 'user' => ['name' => 'Ben'], 'none_set' => ''];
        $this->assertSame($expected, self::render($source, $context));
    }

    public static function conditionalExpressions(): array {
        return [
            'true' => ['${ yes ? "a" : "b" }', 'a'],
            'false' => ['${ no ? "a" : "b" }', 'b'],
            'without spaces' => ['${ no?1:2 }', '2'],
            'variables and attributes' => ['${ none_set ? name : user.name }', 'Ben'],
            'comparison' => ['${ name == "Ann" and yes ? "a" : "b" }', 'a'],
            'nested at the end' => ['${ no ? "a" : no ? "b" : "c" }', 'c'],
            'nested in the middle' => ['${ yes ? no ? "a" : "b" : "c" }', 'b'],
            'nested in parentheses' => ['${ (yes ? no : yes) ? "a" : (yes ? "b" : "c") }', 'b'],
            'filter on a value' => ['${ yes ? name | upper : "b" }', 'ANN'],
            'filter on the result' => ['${ (no ? name : user.name) | upper }', 'BEN'],
            'in a filter argument' => ['${ "%s" | format(yes ? "a" : "b") }', 'a'],
            'joined with text' => ['${ "<" ~ (no ? "a" : "b") ~ ">" }', '<b>'],
            'in a condition' => ['{% if no ? no : yes %}a{% else %}b{% endif %}', 'a'],
            'over two lines' => ["\${ no\n ? 'a'\n : 'b' }", 'b'],
            'punctuation after a short variable' => ['$name? $user.name: x', 'Ann? Ben: x'],
        ];
    }

    public function testAnUnfinishedConditionalExpressionIsASyntaxError(): void {
        $this->expectException(\Twig_SyntaxError::class);
        self::render('${ yes ? "a" }', ['yes' => true]);
    }

    public function testMissingTemplate(): void {
        $this->expectException(\Twig_TemplateNotFound::class);
        (new \Twig_Loader(self::$dir, self::$dir))->getTemplate('no-such-template.twig');
    }

    public function testTheGravatarFilterFollowsTheGravatarSettings(): void {
        \Config::current()->enable_gravatar = true;
        \Config::current()->gravatar_default = 'identicon';
        $this->assertSame('https://www.gravatar.com/avatar/'.md5('myemailaddress@example.com').'?s=24&amp;d=identicon&amp;r=g', twig_get_gravatar('myemailaddress@example.com', 24));

        \Config::current()->gravatar_default = '';
        $this->assertSame('https://www.gravatar.com/avatar/'.md5('myemailaddress@example.com').'?s=24&amp;r=g', twig_get_gravatar('myemailaddress@example.com', 24));

        \Config::current()->enable_gravatar = false;
        $this->assertSame('', twig_get_gravatar('myemailaddress@example.com', 24));
        $this->assertSame('', twig_get_gravatar('myemailaddress@example.com', 24, true));
    }
}
