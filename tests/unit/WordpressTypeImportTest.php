<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The WordPress Post Types Importer turns a WordPress video-format post into
 * a Video post through the enabled Video feather. Each test runs in its own
 * process with the Attachments stand-ins (attachment_stubs.php).
 */
#[RunTestsInSeparateProcesses]
final class WordpressTypeImportTest extends UnitTestCase {
    protected function setUp(): void {
        $level = error_reporting(E_ALL & ~E_DEPRECATED);
        self::load('class/Model.php');
        require_once __DIR__.'/../src/attachment_stubs.php';
        self::load('class/Feathers.php');
        self::load('interface/Feather.php');
        require_once self::ROOT.'/feathers/video/video.php';
        require_once self::ROOT.'/modules/wordpresstypeimport/wordpresstypeimport.php';
        error_reporting($level);

        \Config::current()->set('enabled_feathers', ['text', 'video']);
        \Feathers::$instances['video'] = (new \ReflectionClass(\Video::class))->newInstanceWithoutConstructor();
    }

    public function testVideoPostsImportAsVideoPosts(): void {
        $content = ['content' => ['title' => ' Big Buck Bunny ',
                                  'body' => 'https://www.youtube.com/watch?v=aqz-KE-bpKQ A short film.',
                                  'imported_from' => 'wordpress'],
                    'feather' => 'text'];

        $import = (new \ReflectionClass(\WordpressTypeImport::class))->newInstanceWithoutConstructor();
        $result = $import->import_wordpress_post_video($content, new \SimpleXMLElement('<item/>'));

        $this->assertSame('video', $result['feather']);
        $this->assertSame('Big Buck Bunny', $result['content']['title']);
        $this->assertSame('https://www.youtube.com/watch?v=aqz-KE-bpKQ', $result['content']['video']);
        $this->assertStringContainsString('<iframe src="https://www.youtube-nocookie.com/embed/aqz-KE-bpKQ"', $result['content']['embed']);
        $this->assertSame('A short film.', $result['content']['caption']);
    }
}
