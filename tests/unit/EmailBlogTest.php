<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** Posts sent by email are cleaned and wait as drafts, and take nothing from the request that fetched them. */
#[RunTestsInSeparateProcesses]
final class EmailBlogTest extends UnitTestCase {
    protected function setUp(): void {
        if (extension_loaded('imap'))
            $this->markTestSkipped('The stand-ins for IMAP need a PHP without it.');

        require_once __DIR__.'/../src/aggregator_stubs.php';
        require_once __DIR__.'/../src/imap_stubs.php';
        self::load('class/Modules.php');
        self::load('helpers/text.php');
        self::load('helpers/time.php');
        self::load('../modules/emailblog/emailblog.php');

        foreach (['server' => 'mail.example.test', 'address' => 'blog', 'pass' => 'marker', 'subjpass' => '/BlogPost /', 'mail_checked' => 0, 'minutes' => 60] as $name => $value)
            \Config::current()->{"emailblog_$name"} = $value;
    }

    private static function fetch(): array {
        \Post::$added = [];
        \Config::current()->emailblog_mail_checked = 0;
        (new \ReflectionClass(\EmailBlog::class))->newInstanceWithoutConstructor()->getMail();

        return \Post::$added;
    }

    public function testPostsAreCleanedAndHeldUnlessTheOwnerSaysOtherwise(): void {
        foreach ([[null, 'draft'], [true, 'draft'], [false, 'public']] as [$setting, $status]) {
            \Config::current()->emailblog_drafts = $setting;
            $added = self::fetch();
            $this->assertCount(1, $added);
            $this->assertSame([['title' => 'Hello', 'body' => '<p>Text <b>bold</b></p>'], 'hello', 'hello', 'text', 7, false, $status], $added[0]);
        }
    }

    public function testMailIsNotFetchedWhileAFormIsSent(): void {
        $_POST = ['trackbacks' => 'http://example.test/'];
        $this->assertSame([], self::fetch());
        $_POST = [];
        $this->assertCount(1, self::fetch());
    }
}
