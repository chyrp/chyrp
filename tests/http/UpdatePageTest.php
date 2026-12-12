<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/** The admin's Update page on a running site (it asks GitHub for the latest release). */
final class UpdatePageTest extends TestCase
{
    /** Exactly one of the page's three states: up to date, update available, or GitHub unreachable. */
    private function assertUpdatePageState(string $body): void
    {
        $states = array_filter([
            "up to date" => str_contains($body, "Chyrp is up to date!"),
            "update available" => (bool) preg_match('~<h2>Chyrp v[\d.]+[^<]* is available</h2>~', $body),
            "GitHub unreachable" => str_contains($body, "Couldn't reach GitHub"),
        ]);
        $this->assertCount(1, $states, "The Update page should be in exactly one state.");
    }

    public function testUpdatePageLoads(): void
    {
        $response = $this->page($this->admin(), "/admin/?action=update");
        $this->assertUpdatePageState($response->body);
        $this->assertStringNotContainsString("Update Automatically", $response->body);
        $this->assertStringNotContainsString("get_update", $response->body);
    }

    /** The removed "Update Automatically" URL just shows the page; nothing is downloaded. */
    public function testOldAutomaticUpdateUrlDoesNothing(): void
    {
        $response = $this->page($this->admin(), "/admin/?action=update&get_update");
        $this->assertUpdatePageState($response->body);
        $this->assertStringNotContainsString("File downloaded", $response->body);
    }

    public function testVisitorsCantSeeIt(): void
    {
        $this->assertSame(403, $this->guest()->get("/admin/?action=update")->status);
    }

    /** Admin pages show the update notice only when a newer version is available. */
    public function testNoticeOnlyForNewerVersion(): void
    {
        $page = $this->page($this->admin(), "/admin/?action=update");
        $notice = $this->page($this->admin(), "/admin/?action=manage_posts")->body;
        $available = (bool) preg_match('~<h2>Chyrp v[\d.]+[^<]* is available</h2>~', $page->body);

        if ($available)
            $this->assertMatchesRegularExpression("~Chyrp v[\d.]+ is available, you have v[\d.]+\.~", $notice);
        elseif (str_contains($page->body, "Chyrp is up to date!"))
            $this->assertStringNotContainsString("is available, you have", $notice);
        else
            $this->markTestSkipped("GitHub couldn't be reached.");
    }
}
