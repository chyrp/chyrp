<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\Response;
use Chyrp\Tests\TestCase;

/** Modules' notices on admin pages, from the admin_notices filter (#692). */
final class AdminNoticesTest extends TestCase {
    private const PAGE = '/admin/?action=manage_pages';

    private ?\Closure $restore = null;

    protected function setUp(): void {
        if (!str_contains($this->page($this->admin(), '/admin/?action=modules')->body, 'module=test_notices&amp;'))
            $this->markTestSkipped('Needs the module in tests/modules/test_notices, which tests/site.sh copies to the test site.');

        $this->restore = $this->setModule('test_notices', true);
        $this->page($this->admin(), '/admin/?action=modules');
    }

    protected function tearDown(): void {
        if ($this->restore)
            ($this->restore)();
    }

    /** Were modules asked for notices for this page? */
    private function collected(Response $response): bool {
        return $response->header('x-test-notices') !== null;
    }

    public function testNoticesAreOnThePageBeingDrawnOnly(): void {
        $page = $this->page($this->admin(), self::PAGE);
        $this->assertTrue($this->collected($page));
        $this->assertMatchesRegularExpression('~<div class="column" id="content">(\s*<p class=.message.>Chyrp v.*?</p>)?\s*'.
                                              '<p class="message">The first notice has <a href="\?action=modules">a link</a>\.</p>\s*'.
                                              '<p class="message">The second notice\.</p>\s*(?!<p class="message)~', $page->body);

        foreach (['/admin/?action=write_page', '/'] as $address) {
            $next = $this->page($this->admin(), $address);
            $this->assertSame(str_starts_with($address, '/admin/'), $this->collected($next), $address);
            $this->assertStringNotContainsString('notice has', $next->body, $address);
            $this->assertStringNotContainsString('second notice', $next->body, $address);
        }
    }

    public function testNothingIsCollectedWithoutTheLayout(): void {
        $this->assertFalse($this->collected($this->page($this->admin(), '/admin/?action=bookmarklet')));

        $answer = $this->admin()->post(self::PAGE, ['ajax' => 'true']);
        $this->assertCleanResponse($answer);
        $this->assertFalse($this->collected($answer));
        $this->assertStringNotContainsString('notice has', $answer->body);
    }

    public function testTheFilterIsNoPage(): void {
        foreach (['notices', 'Notices'] as $action)
            $this->assertFalse($this->collected($this->page($this->admin(), "/admin/?action=$action", 404)), $action);
    }
}
