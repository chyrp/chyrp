<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/**
 * Stardust's script is a plain file served through gz.php, and the texts it shows are in the page as attributes.
 * A theme's X.js.php is left out when X.js is beside it.
 * The Comments module is enabled for the test if it isn't.
 */
final class StardustScriptTest extends TestCase {
    /** @var \Closure[] Functions that change back what the test changed. */
    private array $restore = [];

    protected function setUp(): void {
        $this->restore[] = $this->setModule('comments', true);
        $this->restore[] = $this->changeGuests(['add_comment']);
    }

    protected function tearDown(): void {
        foreach (array_reverse($this->restore) as $restore)
            $restore();
    }

    public function testTheScriptIsAPlainFile(): void {
        $page = $this->page($this->guest(), '/')->body;
        $this->assertSame(1, preg_match('~<script src="([^"]*/includes/lib/gz\.php\?file=/themes/stardust/javascripts/theme\.js[^"]*)"~', $page, $m),
                          "The page doesn't link Stardust's script through gz.php.");
        $this->assertStringNotContainsString('theme.js.php', $page);

        $script = $this->guest()->get(html_entity_decode(preg_replace('~^https?://[^/]+~', '', $m[1])));
        $this->assertSame(200, $script->status);
        $this->assertStringContainsString('data-hide', $script->body);
        $this->assertStringNotContainsString('<?php', $script->body);
    }

    public function testTheHideButtonsLabelIsSetAsText(): void {
        $script = $this->page($this->guest(), '/themes/stardust/javascripts/theme.js')->body;
        $this->assertStringContainsString('.text($("body").attr("data-hide"))', $script);
        $this->assertSame(1, substr_count($script, 'data-hide'), 'The label is used in another place too.');
    }

    public function testAnOldPhpScriptBesideItIsLeftOut(): void {
        $folder = __DIR__.'/../../themes/stardust/javascripts';
        file_put_contents("$folder/theme.js.php", '<?php /* old */');
        file_put_contents("$folder/chyrp-test.js.php", '<?php /* alone */');
        try {
            $page = $this->page($this->guest(), '/')->body;
            $this->assertStringNotContainsString('theme.js.php', $page);
            $this->assertStringContainsString('/themes/stardust/javascripts/theme.js', $page);
            $this->assertStringContainsString('/themes/stardust/javascripts/chyrp-test.js.php', $page);
        } finally {
            unlink("$folder/theme.js.php");
            unlink("$folder/chyrp-test.js.php");
        }
    }

    public function testTheTextsAreInThePage(): void {
        $page = $this->page($this->guest(), '/')->body;
        $this->assertMatchesRegularExpression('~<body data-hide="\(click to hide\)">~', $page);
        $this->assertMatchesRegularExpression('~<input type="search" id="search"[^>]* placeholder="Search\.\.\."~', $page);

        $id = $this->createPost(self::marker('stardust script'), 'A post with a comment form.');
        $response = $this->guest()->get("/?action=id&id=$id");
        $this->assertSame(302, $response->status);
        $post = $this->guest()->follow($response);
        $this->assertCleanResponse($post);
        $post = $post->body;
        $this->assertMatchesRegularExpression('~<form id="add_comment"[^>]* data-replying="Replying to" data-cancel="Cancel">~', $post);
    }
}
