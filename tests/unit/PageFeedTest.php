<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;

/** Theme::page_feed(): the address of a page's own feed, as $theme.feeds prints it. */
final class PageFeedTest extends UnitTestCase {
    private const SITE = 'https://blog.example.test';

    public static function setUpBeforeClass(): void {
        parent::setUpBeforeClass();
        self::load('class/Theme.php');
    }

    public function testControllerWithABaseKeepsItsBase(): void {
        $this->assertSame(self::SITE.'/forum/topics/feed/Topics',
                          \Theme::page_feed(self::SITE, 'topics/', 'forum', 'Topics', true));
        $this->assertSame(self::SITE.'/forum/topics/open/feed/Open+topics',
                          \Theme::page_feed(self::SITE, 'topics/open/', '/forum/', 'Open topics', true));
        $this->assertSame(self::SITE.'/forum/feed/Forum',
                          \Theme::page_feed(self::SITE, '', 'forum', 'Forum', true));
        $this->assertSame(self::SITE.'/chyrp/forum/topics/feed/Topics',
                          \Theme::page_feed(self::SITE.'/chyrp', 'topics/', 'forum', 'Topics', true));
    }

    public function testControllerWithABaseAndDirtyUrls(): void {
        $this->assertSame(self::SITE.'/forum/?action=topics&amp;feed&amp;title=Topics',
                          \Theme::page_feed(self::SITE, '?action=topics', 'forum', 'Topics', false));
    }

    public function testMainControllerWithCleanUrls(): void {
        $this->assertSame(self::SITE.'/archive/2026/12/feed/December+2026',
                          \Theme::page_feed(self::SITE, '/archive/2026/12/', null, 'December 2026', true));
        $this->assertSame(self::SITE.'/feed/My+Site',
                          \Theme::page_feed(self::SITE, '/', null, 'My Site', true));
        $this->assertSame(self::SITE.'/chyrp/tag/php/feed/php',
                          \Theme::page_feed(self::SITE.'/chyrp', '/tag/php/', null, 'php', true));
    }

    public function testMainControllerWithDirtyUrls(): void {
        $this->assertSame(self::SITE.'/?action=archive&amp;year=2026&amp;feed&amp;title=Archive',
                          \Theme::page_feed(self::SITE, '/?action=archive&year=2026', null, 'Archive', false));
        $this->assertSame(self::SITE.'/?page=2/?feed&amp;title=My+Site',
                          \Theme::page_feed(self::SITE, '/?page=2', null, 'My Site', false, true));
        $this->assertSame(self::SITE.'/chyrp/?action=search&amp;feed&amp;title=Search',
                          \Theme::page_feed(self::SITE.'/chyrp', '/?action=search', null, 'Search', false));
    }
}
