<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The Read More module (modules/read_more/): a post with <!--more--> is cut
 * there in lists, with a link to the post, and shown whole on its own page.
 */
final class ReadMoreTest extends UnitTestCase {
    public static function setUpBeforeClass(): void {
        parent::setUpBeforeClass();
        require_once __DIR__.'/../src/twig_stubs.php';
        require_once __DIR__.'/../src/read_more_stubs.php';
        require_once self::ROOT.'/modules/read_more/read_more.php';
        require_once self::ROOT.'/modules/smartypants/smartypants.php';
    }

    protected function tearDown(): void {
        \Route::current()->action = 'index';
        \Config::current()->enabled_modules = array();
    }

    private static function render(string $body, string $action, bool $smartypants): string {
        \Route::current()->action = $action;
        \Config::current()->enabled_modules = $smartypants ? array('smartypants') : array();
        return \ReadMore::read_more(\ReadMore::makesafe($body));
    }

    public static function modes(): array {
        return ['without SmartyPants' => [false], 'with SmartyPants' => [true]];
    }

    #[DataProvider('modes')]
    public function testListsCutThePostAtTheMarker(bool $smartypants): void {
        $html = self::render("<p>The start.</p>\n<!--more-->\n<p>The rest.</p>", 'index', $smartypants);

        $this->assertStringContainsString('The start.', $html);
        $this->assertStringNotContainsString('The rest.', $html);
        $this->assertStringContainsString('<a class="read_more" href="#">Read More &raquo;</a>', $html);
        $this->assertStringNotContainsString('Array', $html);
    }

    #[DataProvider('modes')]
    public function testTheMarkerCanSetTheLinkText(bool $smartypants): void {
        $html = self::render("<p>The start.</p>\n<!--more(Keep reading)-->\n<p>The rest.</p>", 'index', $smartypants);

        $this->assertStringContainsString('<a class="read_more" href="#">Keep reading</a>', $html);
        $this->assertStringNotContainsString('The rest.', $html);
    }

    #[DataProvider('modes')]
    public function testThePostsOwnPageShowsEverything(bool $smartypants): void {
        $html = self::render("<p>The start.</p>\n<!--more-->\n<p>The rest.</p>", 'view', $smartypants);

        $this->assertStringContainsString('The start.', $html);
        $this->assertStringContainsString('The rest.', $html);
        $this->assertStringNotContainsString('read_more', $html);
        $this->assertStringNotContainsString('e51b2b9a58824dd068d8777ec6e97e4d', $html);
    }

    #[DataProvider('modes')]
    public function testTheTextIsNotDecoded(bool $smartypants): void {
        $start = '<p>Use &lt;b&gt; &amp;amp; <img src="a.png" alt="&quot;a&quot; &gt; b" /> caf&eacute;&nbsp;“é” 🎉 ';
        $html = self::render($start.'<!--more(More &lt;i&gt;)--> hidden</p>', 'index', $smartypants);

        $this->assertSame($start.'<a class="read_more" href="#">More &lt;i&gt;</a></p>', $html);
    }

    #[DataProvider('modes')]
    public function testOpenElementsAreClosed(bool $smartypants): void {
        $html = self::render('<div title="a > b"><ul><li>One<br>two</li><li><em>Three</em> <strong>four <!--more--> five</strong></li></ul></div>', 'index', $smartypants);

        $this->assertStringEndsWith('<strong>four <a class="read_more" href="#">Read More &raquo;</a></strong></li></ul></div>', $html);
        $this->assertStringNotContainsString('five', $html);
    }

    #[DataProvider('modes')]
    public function testOnlyTheFirstMarkerCounts(bool $smartypants): void {
        $html = self::render("<p>One <!--more(First (1))--></p>\n\n<p>Two <!--more(Second)--></p>\n\n<p>f(g(h(x))))</p>", 'index', $smartypants);

        $this->assertSame('<p>One <a class="read_more" href="#">First (1)</a></p>', $html);
    }
}
