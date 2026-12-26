<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/** The admin theme's script is a plain file, and the texts it showed are in its templates (#865; needs admin credentials). */
final class AdminThemeScriptTest extends TestCase {
    private const SCRIPT = '~<script src="[^"]*/admin/themes/default/javascript\.js\?v=\d+"~';

    public function testAdminPagesLinkThePlainFile(): void {
        $body = $this->page($this->admin(), '/admin/?action=write_post')->body;
        $this->assertMatchesRegularExpression(self::SCRIPT, $body);
        $this->assertStringNotContainsString('/admin/themes/default/javascript.php', $body);
        $this->assertLessThan(strpos($body, '/admin/themes/default/javascript.js'), strpos($body, '/includes/admin.js?v='));

        $script = $this->admin()->get('/admin/themes/default/javascript.js');
        $this->assertSame(200, $script->status);
        $this->assertStringContainsString('$.post(Chyrp.data.chyrp_url + "/includes/ajax.php",', $script->body);
        $this->assertStringNotContainsString('<?php', $script->body);
        foreach (['enable', 'disable'] as $action)
            $this->assertStringContainsString('alert($("ul.extend").attr("data-'.$action.'-error"));', $script->body, 'The menu\'s Extend tab has the class extend too.');

        $this->assertSame(404, $this->admin()->get('/admin/themes/default/javascript.php')->status);
    }

    public function testExtendDrawsItsLinesWithTodaysJquery(): void {
        $script = $this->admin()->get('/admin/themes/default/javascript.js');
        $this->assertSame(200, $script->status);
        $this->assertStringContainsString('draw_conflicts: function(){', $script->body);
        $this->assertStringContainsString('draw_dependencies: function() {', $script->body);
        $this->assertStringNotContainsString('boxModel', $script->body, 'jQuery 3 has no $.support.boxModel, so the lines were never drawn (#879).');
        $this->assertSame(2, substr_count($script->body, 'pointerEvents: "none"'), 'The side menu stays clickable under both canvases.');
    }

    public function testExtendPagesCarryTheTextsTheScriptShows(): void {
        foreach (['modules', 'feathers'] as $action) {
            $page = \Dom\HTMLDocument::createFromString($this->page($this->admin(), "/admin/?action=$action")->body, LIBXML_NOERROR);

            $hints = $page->querySelectorAll('.enable h2 > .sub, .disable h2 > .sub');
            $this->assertCount(2, $hints, "$action: a drag hint beside each heading.");
            foreach ($hints as $hint) {
                $this->assertSame('(drag)', $hint->textContent);
                $this->assertTrue($hint->hasAttribute('hidden'), "$action: the script shows the hint.");
            }

            $lists = $page->querySelectorAll('ul.extend');
            $this->assertCount(2, $lists);
            foreach ($lists as $list) {
                $this->assertSame('There was an error enabling the extension.', $list->getAttribute('data-enable-error'));
                $this->assertSame('There was an error disabling the extension.', $list->getAttribute('data-disable-error'));
            }
        }

        $page = \Dom\HTMLDocument::createFromString($this->page($this->admin(), '/admin/?action=feathers')->body, LIBXML_NOERROR);
        $tip = $page->querySelector('.tip_here > small');
        $this->assertNotNull($tip, 'The feathers page has the tip.');
        $this->assertTrue($tip->hasAttribute('hidden'));
        $this->assertSame('(tip: drag the tabs on the write page to reorder them)', $tip->textContent);
        $this->assertSame(self::baseUrl().'/admin/?action=write', $tip->querySelector('a')->getAttribute('href'));
    }
}
