<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/** The admin's Update page and update notice, with the Test Update module (tests/modules/test_update) answering instead of GitHub. */
final class UpdatePageTest extends TestCase {
    private const NOTICE = '~Chyrp v99\.0\.0 is available, you have v[\d.]+\.~';

    private \Closure $restore;

    protected function setUp(): void {
        $this->restore = $this->setModule('test_update', true);
    }

    protected function tearDown(): void {
        ($this->restore)();
    }

    private function answer(string $answer, bool $keep = false): void {
        $response = $this->admin()->get("/?action=test_update&answer=$answer&hash=".$this->hash().($keep ? '&keep=1' : ''));
        $this->assertSame(200, $response->status, "Test Update didn't take the answer $answer.");
    }

    /** The Update page's state: up to date, update available, or GitHub unreachable. */
    private function updatePage(): string {
        $body = $this->page($this->admin(), '/admin/?action=update')->body;
        $states = array_keys(array_filter([
            'current' => str_contains($body, 'Chyrp is up to date!'),
            'newer' => (bool) preg_match('~<h2>Chyrp v99\.0\.0 is available</h2>~', $body),
            'unreachable' => str_contains($body, "Couldn't reach GitHub"),
        ]));
        $this->assertCount(1, $states, 'The Update page should be in exactly one state.');
        return $states[0];
    }

    private function notice(): string {
        return $this->page($this->admin(), '/admin/?action=manage_posts')->body;
    }

    public function testUpToDate(): void {
        $this->answer('current');
        $this->assertSame('current', $this->updatePage());
        $this->assertStringNotContainsString('is available, you have', $this->notice());
    }

    public function testNewerRelease(): void {
        $this->answer('newer');
        $this->assertSame('newer', $this->updatePage());
        $this->assertMatchesRegularExpression(self::NOTICE, $this->notice());
    }

    public function testUnreachable(): void {
        $this->answer('unreachable');
        $this->assertSame('unreachable', $this->updatePage());
        $this->assertStringNotContainsString('is available, you have', $this->notice());
    }

    /** The daily check finds a newer release without the Update page being opened. */
    public function testDailyCheckShowsTheNotice(): void {
        $this->answer('newer');
        $this->assertMatchesRegularExpression(self::NOTICE, $this->notice());
        $this->assertMatchesRegularExpression(self::NOTICE, $this->notice());

        $this->answer('current');
        $this->assertStringNotContainsString('is available, you have', $this->notice());
    }

    /** When GitHub can't be reached later, the notice keeps the last answer. */
    public function testUnreachableKeepsTheLastAnswer(): void {
        $this->answer('newer');
        $this->assertSame('newer', $this->updatePage());

        $this->answer('unreachable', true);
        $this->assertSame('unreachable', $this->updatePage());
        $this->assertMatchesRegularExpression(self::NOTICE, $this->notice());
    }

    public function testUpdatePageLoads(): void {
        $this->answer('newer');
        $response = $this->page($this->admin(), '/admin/?action=update');
        $this->assertStringContainsString('href="https://github.com/chyrp/chyrp/releases/tag/v99.0.0"', $response->body);
        $this->assertStringNotContainsString('Update Automatically', $response->body);
        $this->assertStringNotContainsString('get_update', $response->body);
    }

    /** The removed "Update Automatically" URL just shows the page; nothing is downloaded. */
    public function testOldAutomaticUpdateUrlDoesNothing(): void {
        $this->answer('newer');
        $response = $this->page($this->admin(), '/admin/?action=update&get_update');
        $this->assertMatchesRegularExpression('~<h2>Chyrp v99\.0\.0 is available</h2>~', $response->body);
        $this->assertStringNotContainsString('File downloaded', $response->body);
    }

    /** Turning the module off leaves no made-up version behind. */
    public function testNoAnswerStaysBehind(): void {
        $this->answer('newer');
        $this->assertMatchesRegularExpression(self::NOTICE, $this->notice());

        $this->setModule('test_update', false);
        $this->assertStringNotContainsString('is available, you have', $this->notice());
        $this->setModule('test_update', true);
    }

    public function testVisitorsCantSeeIt(): void {
        $this->assertSame(403, $this->guest()->get('/admin/?action=update')->status);
    }

    public function testAnswerNeedsTheKey(): void {
        $this->assertSame(403, $this->admin()->get('/?action=test_update&answer=newer')->status);
        $this->assertSame(403, $this->guest()->get('/?action=test_update&answer=newer&hash='.$this->hash())->status);
    }
}
