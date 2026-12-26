<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/** Update notices and the Update page (includes/class/Update.php), without the network. */
final class UpdateTest extends UnitTestCase {
    public static function setUpBeforeClass(): void {
        parent::setUpBeforeClass();
        self::load('class/Update.php');
    }

    /** A release as GitHub's API returns it (only the fields Chyrp uses). */
    private static function release(string $tag, array $overrides = []): array {
        return array_merge([
            'tag_name' => $tag,
            'html_url' => "https://github.com/chyrp/chyrp/releases/tag/$tag",
            'body' => "Chyrp **$tag** fixes things.\n\n### Fixes\n\n- One fix\n\n".
                      "<details><summary>All changes</summary>\n\n- abc123 a commit\n\n</details>\n",
            # In the order tools/publish.sh uploads them, as GitHub lists them.
            'assets' => [
                ['name' => 'chyrp-'.ltrim($tag, 'v').'.zip', 'browser_download_url' => 'https://example.test/chyrp.zip'],
                ['name' => 'chyrp-'.ltrim($tag, 'v').'.zip.sha256', 'browser_download_url' => 'https://example.test/chyrp.zip.sha256'],
                ['name' => 'chyrp-'.ltrim($tag, 'v').'.tar.gz', 'browser_download_url' => 'https://example.test/chyrp.tar.gz'],
                ['name' => 'chyrp-'.ltrim($tag, 'v').'.tar.gz.sha256', 'browser_download_url' => 'https://example.test/chyrp.tar.gz.sha256'],
            ],
        ], $overrides);
    }

    public static function tags(): array {
        return [['v2.7.0', '2.7.0'], ['V2.7.0', '2.7.0'], ['2.7.0', '2.7.0'], ['v2.7.0-rc1', '2.7.0-rc1']];
    }

    #[DataProvider('tags')]
    public function testVersionFromTag(string $tag, string $version): void {
        $this->assertSame($version, \Update::version(['tag_name' => $tag]));
    }

    public function testNoticeForNewerVersion(): void {
        $notice = \Update::notice('2.7.0', '2.6.0');
        $this->assertIsString($notice);
        $this->assertStringContainsString('Chyrp v2.7.0 is available, you have v2.6.0.', $notice);
        $this->assertStringContainsString("href='?action=update'", $notice);
    }

    public static function notNewer(): array {
        return ['same version' => ['2.6.0', '2.6.0'], 'older' => ['2.5.2', '2.6.0'],
                'pre-release of the installed version' => ['2.6.0-rc1', '2.6.0'],
                'nothing known yet' => [null, '2.6.0'], 'empty' => ['', '2.6.0']];
    }

    #[DataProvider('notNewer')]
    public function testNoNoticeUnlessNewer(?string $available, string $current): void {
        $this->assertFalse(\Update::notice($available, $current));
    }

    public function testNoticeEscapesTheVersion(): void {
        $notice = \Update::notice('9.0.0<script>', '2.6.0');
        $this->assertStringNotContainsString('<script>', $notice);
        $this->assertStringContainsString('&lt;script&gt;', $notice);
    }

    public function testUpdatePageForNewerRelease(): void {
        $html = \Update::release_html(self::release('v2.7.0'), '2.6.0');

        $this->assertStringContainsString('<h2>Chyrp v2.7.0 is available</h2>', $html);
        $this->assertStringContainsString('You have v2.6.0.', $html);
        $this->assertStringContainsString('<strong>v2.7.0</strong>', $html, 'Release notes are rendered as Markdown.');
        $this->assertStringContainsString('<li>One fix</li>', $html);
        $this->assertStringContainsString('href="https://example.test/chyrp.zip"', $html, 'Download points at the .zip asset.');
        $this->assertStringContainsString('href="https://github.com/chyrp/chyrp/releases/tag/v2.7.0"', $html);
        $this->assertStringContainsString('upgrade.php', $html, 'The upgrade steps are shown.');
    }

    public function testUpdatePageLeavesOutTheCommitList(): void {
        $html = \Update::release_html(self::release('v2.7.0'), '2.6.0');
        $this->assertStringNotContainsString('details', $html);
        $this->assertStringNotContainsString('abc123', $html);
    }

    public function testUpdatePageEscapesHtmlInReleaseNotes(): void {
        $html = \Update::release_html(self::release('v2.7.0', [
            'body' => 'Notes <script>alert(1)</script> and <img src=x onerror=alert(2)>',
        ]), '2.6.0');

        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringContainsString('&lt;script', $html);
    }

    /** The address of the page's "Download vX" button. */
    private static function downloadLink(string $html): ?string {
        return preg_match('~<a href="([^"]+)" class="button yay">Download v[^<]+</a>~', $html, $m) ? $m[1] : null;
    }

    public function testDownloadPointsAtTheZip(): void {
        $html = \Update::release_html(self::release('v2.7.0'), '2.6.0');
        $this->assertSame('https://example.test/chyrp.zip', self::downloadLink($html));
    }

    public function testDownloadFallsBackToReleasePageWithoutZip(): void {
        $html = \Update::release_html(self::release('v2.7.0', ['assets' => []]), '2.6.0');
        $this->assertSame('https://github.com/chyrp/chyrp/releases/tag/v2.7.0', self::downloadLink($html));
    }

    public function testUpdatePageWhenUpToDate(): void {
        foreach (['v2.6.0', 'v2.5.2'] as $tag) {
            $html = \Update::release_html(self::release($tag), '2.6.0');
            $this->assertStringContainsString('Chyrp is up to date!', $html, $tag);
            $this->assertStringNotContainsString('Download', $html, $tag);
        }
    }

    /** Chyrp must never download or unpack its own code again (removed in 2.6.1). */
    public function testNoSelfUpdate(): void {
        foreach (array_merge(['includes/class/Update.php', 'upgrade.php', 'includes/controller/Admin.php'],
                             array_map(fn($path) => substr($path, strlen(self::ROOT) + 1), glob(self::ROOT.'/includes/controller/admin/*.php'))) as $file) {
            $source = file_get_contents(self::ROOT.'/'.$file);
            foreach (['ZipArchive', 'extractTo', 'zip_open', 'get_update', 'download_new_version', 'chyrp.net/update', 'chyrp.net/api'] as $needle)
                $this->assertStringNotContainsString($needle, $source, "$file contains $needle");
        }
    }
}
