<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * WordPressImport turns WordPress link, quote, video and image posts into
 * Link, Quote, Video and Photo posts while those feathers are on, and leaves
 * a post as Text when its feather is off or it lacks what the feather needs
 * (#842). Each test runs in its own process with the Attachments stand-ins
 * (attachment_stubs.php).
 */
#[RunTestsInSeparateProcesses]
final class WordPressImportTest extends UnitTestCase {
    protected function setUp(): void {
        define('MAIN_DIR', sys_get_temp_dir().'/chyrp-wordpress-'.bin2hex(random_bytes(6)));
        mkdir(MAIN_DIR.'/uploads', 0777, true);

        $level = error_reporting(E_ALL & ~E_DEPRECATED);
        self::load('class/Model.php');
        require_once __DIR__.'/../src/attachment_stubs.php';
        self::load('class/Feathers.php');
        self::load('class/Feather.php');
        require_once self::ROOT.'/feathers/video/video.php';
        self::load('class/WordPressImport.php');
        error_reporting($level);

        \Config::current()->set('enabled_feathers', ['text', 'link', 'quote', 'video', 'photo']);
        \Feathers::$instances['video'] = (new \ReflectionClass(\Video::class))->newInstanceWithoutConstructor();
    }

    protected function tearDown(): void {
        exec('rm -rf '.escapeshellarg(MAIN_DIR));
    }

    private static function text(string $title, string $body): array {
        return ['content' => ['title' => $title, 'body' => $body, 'imported_from' => 'wordpress'], 'feather' => 'text'];
    }

    private static function image(string $name, int $width, int $height): string {
        file_put_contents(MAIN_DIR.'/uploads/'.$name, "\x89PNG\r\n\x1a\n".pack('N', 13).'IHDR'.pack('NN', $width, $height)."\x08\x02\x00\x00\x00".pack('N', 0));
        return 'https://example.test/blog/uploads/'.$name;
    }

    public function testLinkPostsBecomeLinkPosts(): void {
        $result = \WordPressImport::post(self::text(' A link ', '<a href="https://example.org/?a=1&amp;b=2">Example</a>'."\n\n".'Worth reading.'), 'link');

        $this->assertSame('link', $result['feather']);
        $this->assertSame(['name' => 'A link', 'source' => 'https://example.org/?a=1&amp;b=2', 'description' => 'Worth reading.',
                           'imported_from' => 'wordpress'], $result['content']);

        $untitled = \WordPressImport::post(self::text('', '<p><a href="https://example.org/">Example site</a></p>'), 'link');
        $this->assertSame('Example site', $untitled['content']['name']);
        $this->assertSame('', $untitled['content']['description']);
    }

    public function testLinkPostsNeedAWebAddress(): void {
        foreach (['javascript:marker', 'data:text/html,marker', '/relative', ''] as $address) {
            $text = self::text('A link', "<p>See <a href=\"$address\">this</a></p> More.");
            $this->assertSame($text, \WordPressImport::post($text, 'link'), $address);
        }

        $text = self::text('A link', 'No link at all.');
        $this->assertSame($text, \WordPressImport::post($text, 'link'));
    }

    public function testQuotePostsBecomeQuotePosts(): void {
        $result = \WordPressImport::post(self::text('', '<blockquote class="wp-block-quote"><p>Simplicity is prerequisite.</p></blockquote>'."\n".'— Edsger Dijkstra'), 'quote');

        $this->assertSame('quote', $result['feather']);
        $this->assertSame('<p>Simplicity is prerequisite.</p>', $result['content']['quote']);
        $this->assertSame('— Edsger Dijkstra', $result['content']['source']);

        foreach (['Just words.', '<blockquote> </blockquote> Nothing quoted.'] as $body) {
            $text = self::text('', $body);
            $this->assertSame($text, \WordPressImport::post($text, 'quote'), $body);
        }
    }

    public function testVideoPostsBecomeVideoPosts(): void {
        foreach (['https://www.youtube.com/watch?v=aqz-KE-bpKQ A short film.',
                  '[embed]https://www.youtube.com/watch?v=aqz-KE-bpKQ[/embed] A short film.',
                  '<a href="https://www.youtube.com/watch?v=aqz-KE-bpKQ">https://www.youtube.com/watch?v=aqz-KE-bpKQ</a> A short film.'] as $body) {
            $result = \WordPressImport::post(self::text(' Big Buck Bunny ', $body), 'video');

            $this->assertSame('video', $result['feather'], $body);
            $this->assertSame('Big Buck Bunny', $result['content']['title']);
            $this->assertSame('https://www.youtube.com/watch?v=aqz-KE-bpKQ', $result['content']['video']);
            $this->assertStringContainsString('<iframe src="https://www.youtube-nocookie.com/embed/aqz-KE-bpKQ"', $result['content']['embed']);
            $this->assertSame('A short film.', $result['content']['caption'], $body);
        }
    }

    public function testVideoPostsNeedAPlayer(): void {
        $result = \WordPressImport::post(self::text('Film', 'See https://example.org/notes first, then https://vimeo.com/76979871 here.'), 'video');
        $this->assertSame('https://vimeo.com/76979871', $result['content']['video'], 'The first address with a player is taken.');
        $this->assertSame('See https://example.org/notes first, then  here.', $result['content']['caption']);

        $text = self::text('Film', 'https://example.org/film.mp4');
        $this->assertSame($text, \WordPressImport::post($text, 'video'));
    }

    public function testImagePostsBecomePhotoPostsWithACopyOfTheLargestUpload(): void {
        $small = self::image('harbour-300x200.png', 300, 200);
        $large = self::image('harbour.png', 1200, 800);
        $body = "[caption id=\"attachment_7\" width=\"300\"]<a href=\"$large\"><img src=\"$small\" alt=\"\" /></a> The harbour at dusk[/caption]\n\nTaken in May.";

        $result = \WordPressImport::post(self::text('Harbour', $body), 'image');

        $this->assertSame('photo', $result['feather']);
        $this->assertSame('Harbour', $result['content']['title']);
        $this->assertSame('harbour-2.png', $result['content']['filename'], 'The post gets a copy of its own.');
        $this->assertSame([1200, 800], array_slice(getimagesize(MAIN_DIR.'/uploads/harbour-2.png'), 0, 2));
        $this->assertFileExists(MAIN_DIR.'/uploads/harbour.png');
        $this->assertSame("<p>The harbour at dusk</p>\n\nTaken in May.", $result['content']['caption']);
    }

    public function testImagePostsNeedAnImportedUpload(): void {
        self::image('notes.txt', 10, 10);
        foreach (['<img src="https://elsewhere.example/photo.png" />',
                  '<img src="https://example.test/blog/uploads/missing.png" />',
                  '<img src="https://example.test/blog/uploads/notes.txt" />',
                  '<img src="https://example.test/blog/uploads/../secret.png" />',
                  'No image.'] as $body) {
            $text = self::text('Photo', $body);
            $this->assertSame($text, \WordPressImport::post($text, 'image'), $body);
        }
    }

    public function testFeathersThatAreOffAndOtherFormatsStayText(): void {
        \Config::current()->set('enabled_feathers', ['text']);
        foreach (['link' => '<a href="https://example.org/">Example</a>',
                  'quote' => '<blockquote>Quoted</blockquote>',
                  'video' => 'https://www.youtube.com/watch?v=aqz-KE-bpKQ',
                  'image' => '<img src="'.self::image('a.png', 10, 10).'" />',
                  'aside' => 'An aside.',
                  'gallery' => 'A gallery.'] as $format => $body) {
            $text = self::text('Post', $body);
            $this->assertSame($text, \WordPressImport::post($text, $format), $format);
        }
    }

    public function testAPostAModuleChangedIsLeftAlone(): void {
        $changed = ['content' => ['name' => 'Mine', 'source' => 'https://example.org/'], 'feather' => 'link'];
        $this->assertSame($changed, \WordPressImport::post($changed, 'link'));
    }
}
