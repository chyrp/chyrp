<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/**
 * The bookmarklet's window opens on the feather that suits the page it was used on.
 * File and Photo are enabled for the test if they aren't, and the feathers' order is put back.
 */
final class BookmarkletTest extends TestCase {
    /** @var string[] */
    private array $before = [];

    protected function setUp(): void {
        $this->before = $this->feathers();
        foreach (['file', 'photo'] as $feather)
            if (!in_array($feather, $this->before))
                $this->toggle('enable', $feather);
    }

    protected function tearDown(): void {
        $now = $this->feathers();
        foreach (array_diff($this->before, $now) as $feather)
            $this->toggle('enable', $feather);

        foreach (array_diff($now, $this->before) as $feather)
            $this->toggle('disable', $feather);

        $this->reorder($this->before);
        $this->assertSame($this->before, $this->feathers(), "The feathers weren't put back.");
    }

    /** @return string[] */
    private function feathers(): array {
        $body = $this->page($this->admin(), '/admin/?action=bookmarklet')->body;
        preg_match_all('~<form [^>]*id="(\w+)_form"~', $body, $matches);
        return $matches[1];
    }

    private function toggle(string $action, string $feather): void {
        $response = $this->admin()->get("/admin/?action=$action&feather=$feather&hash=".$this->hash(null, '/admin/?action=bookmarklet'));
        $this->assertSame(302, $response->status, "Couldn't $action $feather.");
    }

    private function reorder(array $feathers): void {
        $list = [];
        foreach ($feathers as $index => $feather)
            $list["list[$index]"] = "feathers[$feather]";

        $this->assertSame(200, $this->admin()->post('/includes/ajax.php', ['action' => 'reorder_feathers'] + $list)->status);
    }

    /** @return array{string, string} The feather the window opens on, and the address in its "From URL?" field. */
    private function open(string $url): array {
        $body = $this->page($this->admin(), '/admin/?action=bookmarklet&title=Title&selection=Text&url='.urlencode($url))->body;
        $window = new \DOMDocument();
        @$window->loadHTML('<?xml encoding="utf-8">'.$body);
        $xpath = new \DOMXPath($window);
        $shown = $xpath->query('//form[contains(@id, "_form")][not(contains(@style, "none"))]');
        $this->assertCount(1, $shown, 'The window should show one form.');

        return [substr($shown[0]->getAttribute('id'), 0, -5), $xpath->evaluate('string(.//input[@name="from_url"]/@value)', $shown[0])];
    }

    public function testOrdinaryPagesOpenOnTheFirstFeather(): void {
        foreach (['https://example.org/', 'https://example.org/about.html', 'https://example.org/?file=report.pdf', ''] as $url)
            $this->assertSame($this->feathers()[0], $this->open($url)[0], "Opened on \"$url\".");

        $feathers = $this->feathers();
        $this->toggle('disable', $feathers[0]);
        $this->assertSame($feathers[1], $this->open('https://example.org/')[0], 'The first feather was disabled.');
    }

    public function testFilesOpenOnFile(): void {
        foreach (['https://example.org/report.pdf', 'https://example.org/Report.PDF?download=1', 'https://example.org/a.tar.gz#top'] as $url)
            $this->assertSame(['file', $url], $this->open($url));
    }

    public function testImagesOpenOnPhotoWhenItIsEnabled(): void {
        $images = ['https://example.org/cat.jpg', 'https://example.org/Cat.JPEG?size=large'];
        $others = array_values(array_diff($this->feathers(), ['file', 'photo']));

        foreach ([['file', 'photo'], ['photo', 'file']] as $last) {
            $this->reorder([...$others, ...$last]);
            foreach ($images as $url)
                $this->assertSame(['photo', $url], $this->open($url), 'With '.implode(' before ', $last).'.');
        }

        $this->toggle('disable', 'photo');
        foreach ($images as $url)
            $this->assertSame(['file', $url], $this->open($url), 'Photo was disabled.');
    }

    public function testFileGetsThePagesTitleAndALinkToIt(): void {
        $body = $this->page($this->admin(), '/admin/?action=bookmarklet&title=Report&url='.urlencode('https://example.org/report.pdf'))->body;
        $window = new \DOMDocument();
        @$window->loadHTML('<?xml encoding="utf-8">'.$body);
        $xpath = new \DOMXPath($window);

        $this->assertSame('Report', $xpath->evaluate('string(//form[@id="file_form"]//input[@name="title"]/@value)'));
        $this->assertSame('(via <a href="https://example.org/report.pdf">Report</a>)',
                          $xpath->evaluate('string(//form[@id="file_form"]//textarea[@name="caption"])'));
    }

    public function testTitlesStayText(): void {
        foreach (['A <b>bold</b> "title"', 'A &lt;b&gt;bold&lt;/b&gt; title', 'Q&A'] as $title)
            foreach (['https://example.org/a%22b?c=d&e=f' => true, 'javascript:void(0)' => false] as $url => $linked) {
                $body = $this->page($this->admin(), '/admin/?action=bookmarklet&title='.urlencode($title).'&url='.urlencode($url))->body;
                $window = new \DOMDocument();
                @$window->loadHTML('<?xml encoding="utf-8">'.$body);
                $xpath = new \DOMXPath($window);
                $this->assertSame($title, $xpath->evaluate('string(//form[@id="file_form"]//input[@name="title"]/@value)'));

                foreach (['file', 'photo'] as $feather) {
                    $caption = new \DOMDocument();
                    @$caption->loadHTML('<?xml encoding="utf-8"><div>'.$xpath->evaluate("string(//form[@id='{$feather}_form']//textarea[@name='caption'])").'</div>');
                    $this->assertSame("(via $title)", $caption->textContent, $feather);
                    $this->assertSame(0, $caption->getElementsByTagName('b')->length, $feather);
                    $this->assertSame($linked ? 1 : 0, $caption->getElementsByTagName('a')->length, $feather);
                    if ($linked)
                        $this->assertSame($url, $caption->getElementsByTagName('a')->item(0)->getAttribute('href'), $feather);
                }
            }
    }

    public function testAddressesStayText(): void {
        $address = 'https://example.org/a"b\'c<d>/e';
        $this->assertSame(['file', "$address.pdf"], $this->open("$address.pdf"));
        $this->assertSame(['photo', "$address.jpg"], $this->open("$address.jpg"));
    }
}
