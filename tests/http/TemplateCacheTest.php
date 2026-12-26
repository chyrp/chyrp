<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/** Visits at the same moment all get their page right after the compiled templates are deleted (#572). */
final class TemplateCacheTest extends TestCase {
    private const VISITS = 6;

    public function testSimultaneousVisitsAfterClearingTheCache(): void {
        $themes = $this->page($this->admin(), '/admin/?action=themes')->body;
        $this->assertSame(1, preg_match('/class="theme current[^"]*"[^>]*>\s*<a href="[^"]*action=change_theme&amp;theme=([a-z0-9_-]+)&amp;hash=([0-9a-f]+)/', $themes, $current),
                          'The current theme is missing from the themes page.');

        for ($round = 1; $round <= 10; $round++) {
            $this->assertSame(302, $this->admin()->get("/admin/?action=change_theme&theme=$current[1]&hash=$current[2]")->status);

            foreach ($this->visits('/') as $visit) {
                $this->assertSame(200, $visit['status'], "A visit failed in round $round.");
                $this->assertStringContainsString('</html>', $visit['body'], "A visit got half a page in round $round.");
                $this->assertStringNotContainsString('__TwigTemplate_', $visit['body']);
            }
        }
    }

    public function testPreviewedThemeIsntCached(): void {
        $preview = fn() => $this->admin()->get('/admin/?action=preview_theme&theme=stardust&hash='.$this->hash())->status;
        $cached = fn() => count((array) glob(dirname(__DIR__, 2).'/includes/caches/twig_*.cache'));

        $this->assertSame(302, $preview());
        try {
            $before = $cached();
            $this->page($this->admin(), '/');
            $this->assertSame($before, $cached(), 'A preview kept compiled templates.');
        } finally {
            $this->assertSame(302, $preview());
        }

        $before = $cached();
        $this->page($this->admin(), '/');
        $this->assertGreaterThan($before, $cached(), 'The templates of the current theme were not kept.');
    }

    private function visits(string $path): array {
        $multi = curl_multi_init();
        $handles = array();
        for ($i = 0; $i < self::VISITS; $i++) {
            $handles[$i] = curl_init($this->guest()->url($path));
            curl_setopt_array($handles[$i], array(CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30));
            curl_multi_add_handle($multi, $handles[$i]);
        }

        do {
            curl_multi_exec($multi, $running);
            curl_multi_select($multi);
        } while ($running);

        return array_map(fn($handle) => array('status' => curl_getinfo($handle, CURLINFO_RESPONSE_CODE),
                                              'body' => (string) curl_multi_getcontent($handle)), $handles);
    }
}
