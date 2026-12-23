<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The video feather embeds YouTube and Vimeo through their iframe players,
 * also for posts saved with the old Flash embed, and shows other links and
 * old Flash embeds as a link. Each test runs in its own
 * process with the Attachments stand-ins (attachment_stubs.php).
 */
#[RunTestsInSeparateProcesses]
final class VideoEmbedTest extends UnitTestCase {
    protected function setUp(): void {
        $level = error_reporting(E_ALL & ~E_DEPRECATED);
        self::load('class/Model.php');
        require_once __DIR__.'/../src/attachment_stubs.php';
        self::load('class/Feathers.php');
        self::load('class/Feather.php');
        require_once self::ROOT.'/feathers/video/video.php';
        error_reporting($level);
    }

    private static function video(): \Video {
        return (new \ReflectionClass(\Video::class))->newInstanceWithoutConstructor();
    }

    public static function players(): array {
        return ['YouTube'          => ['https://www.youtube.com/watch?v=aqz-KE-bpKQ', 'https://www.youtube-nocookie.com/embed/aqz-KE-bpKQ'],
                'YouTube, http'    => ['http://www.youtube.com/watch?v=aqz-KE-bpKQ', 'https://www.youtube-nocookie.com/embed/aqz-KE-bpKQ'],
                'YouTube, params'  => ['https://www.youtube.com/watch?feature=share&v=aqz-KE-bpKQ&t=42', 'https://www.youtube-nocookie.com/embed/aqz-KE-bpKQ'],
                'youtu.be'         => ['https://youtu.be/aqz-KE-bpKQ', 'https://www.youtube-nocookie.com/embed/aqz-KE-bpKQ'],
                'youtu.be, http'   => ['http://youtu.be/aqz-KE-bpKQ?si=abc', 'https://www.youtube-nocookie.com/embed/aqz-KE-bpKQ'],
                'YouTube Shorts'   => ['https://www.youtube.com/shorts/aqz-KE-bpKQ', 'https://www.youtube-nocookie.com/embed/aqz-KE-bpKQ'],
                'Vimeo'            => ['https://vimeo.com/76979871', 'https://player.vimeo.com/video/76979871'],
                'Vimeo, http'      => ['http://www.vimeo.com/76979871', 'https://player.vimeo.com/video/76979871'],
                'Vimeo, unlisted'  => ['https://vimeo.com/76979871/8a3f9c2b1d', 'https://player.vimeo.com/video/76979871?h=8a3f9c2b1d']];
    }

    #[DataProvider('players')]
    public function testSupportedServicesEmbedAnIframe(string $url, string $player): void {
        $embed = self::video()->embed_tag($url);
        $this->assertStringContainsString('<iframe src="'.$player.'"', $embed);
        $this->assertStringContainsString('aspect-ratio: 16 / 9', $embed);
        $this->assertStringNotContainsString('.swf', $embed);
        $this->assertStringNotContainsString('/v/', $embed);
    }

    public function testExistingPostsGetThePlayerWithoutEditing(): void {
        $post = new \stdClass;
        $post->video = 'https://www.youtube.com/watch?v=eRsGyueVLvQ';
        $post->embed = '<object width="480" height="385"><param name="movie" value="http://www.youtube.com/v/eRsGyueVLvQ"></param>'.
                       '<embed src="http://www.youtube.com/v/eRsGyueVLvQ" type="application/x-shockwave-flash" width="480" height="385"></embed></object>';

        $embed = self::video()->embed_tag_for($post, 440);
        $this->assertStringContainsString('<iframe src="https://www.youtube-nocookie.com/embed/eRsGyueVLvQ"', $embed);
        $this->assertStringNotContainsString('width="440"', $embed);
    }

    public function testFeedsGetThePlayer(): void {
        $post = new \stdClass;
        $post->video = 'https://vimeo.com/76979871';
        $post->embed = 'https://vimeo.com/76979871';
        $post->caption = 'A caption.';

        $this->assertStringStartsWith('<iframe src="https://player.vimeo.com/video/76979871"', self::video()->feed_content($post));
    }

    public function testTheBookmarkletRecognisesHttpsLinks(): void {
        $_GET['url'] = 'https://youtu.be/aqz-KE-bpKQ';
        $this->assertTrue(self::video()->isVideo());
    }

    public function testOtherAddressesAreLeftAsTheyWere(): void {
        $this->assertSame('https://example.test/clip', self::video()->embed_tag('https://example.test/clip'));
    }

    public function testOldFlashEmbedsBecomeALinkToTheVideo(): void {
        $post = new \stdClass;
        $post->video = 'http://www.dailymotion.com/video/x7tgad0';
        $post->embed = '<object type="application/x-shockwave-flash" data="http://www.dailymotion.com/swf/x7tgad0" width="420" height="339">'.
                       '<param name="movie" value="http://www.dailymotion.com/swf/x7tgad0" /></object>';

        $this->assertSame('<a href="http://www.dailymotion.com/video/x7tgad0">http://www.dailymotion.com/video/x7tgad0</a>',
                          self::video()->embed_tag_for($post));
    }

    public function testOtherLinksAreKeptAndShownAsALink(): void {
        $url = 'https://www.dailymotion.com/video/x7tgad0?a="<b>"';
        $this->assertSame($url, self::video()->embed_tag($url));

        $post = new \stdClass;
        $post->video = $url;
        $post->embed = $url;
        $this->assertSame('<a href="https://www.dailymotion.com/video/x7tgad0?a=&quot;&lt;b&gt;&quot;">'.
                          'https://www.dailymotion.com/video/x7tgad0?a="&lt;b&gt;"</a>', self::video()->embed_tag_for($post));
    }

    public function testPastedEmbedCodeIsShownAsBefore(): void {
        $code = '<iframe src="https://www.dailymotion.com/embed/video/x7tgad0" width="480" height="270" allowfullscreen></iframe>';
        $this->assertSame($code, self::video()->embed_tag($code));

        $post = new \stdClass;
        $post->video = $code;
        $post->embed = $code;
        $this->assertSame('<iframe src="https://www.dailymotion.com/embed/video/x7tgad0" width="440" height="247" allowfullscreen></iframe>',
                          self::video()->embed_tag_for($post, 440));
    }

    public function testTheBookmarkletIgnoresOtherLinks(): void {
        $_GET['url'] = 'https://www.dailymotion.com/video/x7tgad0';
        $this->assertFalse(self::video()->isVideo());
    }

    public function testAutoEmbedIsGone(): void {
        $this->assertDirectoryDoesNotExist(self::ROOT.'/feathers/video/lib');
        $this->assertFalse(class_exists('AutoEmbed', false));
    }

    public function testLookAlikeHostsAreNotEmbedded(): void {
        foreach (['https://youtube.com.example.test/watch?v=aqz-KE-bpKQ', 'https://example.test/?u=https://youtu.be/aqz-KE-bpKQ',
                  'https://vimeo.com.example.test/76979871', 'https://www.youtube.com/watch?xv=aqz-KE-bpKQ'] as $url)
            $this->assertStringNotContainsString('<iframe src="https://', self::video()->embed_tag($url), $url);
    }

    public static function sizes(): array {
        return ['width and height' => ['<iframe width="560" height="315" src="https://example.com/v">', 'width="500" height="281"'],
                'only a width'     => ['<iframe width="560" src="https://example.com/v">', '<iframe width="500" src="https://example.com/v">'],
                'only a height'    => ['<iframe height="315" src="https://example.com/v">', '<iframe height="315" src="https://example.com/v">'],
                'zero width'       => ['<iframe width="0" height="315" src="https://example.com/v">', 'width="0" height="315"'],
                'style'            => ['<video style="width: 640px; height: 360px" src="https://example.com/v.mp4">', 'width: 500px; height: 281px'],
                'repeated'         => ['<object width="400" height="300"><embed width="400" height="300"></object>',
                                       '<object width="500" height="375"><embed width="500" height="375"></object>']];
    }

    #[DataProvider('sizes')]
    public function testOtherEmbedCodeIsScaledWithoutWarnings(string $code, string $expected): void {
        $post = new \stdClass;
        $post->embed = $code;

        $warnings = [];
        set_error_handler(function (int $level, string $message) use (&$warnings) {
            $warnings[] = $message;
            return true;
        });
        try {
            $embed = self::video()->embed_tag_for($post);
        } finally {
            restore_error_handler();
        }

        $this->assertSame([], $warnings);
        $this->assertStringContainsString($expected, $embed);
    }
}
