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

    public function testAllPagesOfAListHaveTheSameFeed(): void {
        foreach (['/tag/news/' => '/tag/news', '/tag/news/page/3/' => '/tag/news', '/tag/news/page/3' => '/tag/news',
                  '/tag/page/' => '/tag/page', '/tag/page/page/2/' => '/tag/page', '/page/2/' => '',
                  '/2026/12/17/post/page/2/comments_page/3/' => '/2026/12/17/post',
                  '/homepage/2/' => '/homepage/2', '/page/about/' => '/page/about'] as $request => $list)
            $this->assertSame(self::SITE.$list.'/feed/Title', \Theme::page_feed(self::SITE, $request, null, 'Title', true), $request);

        $this->assertSame(self::SITE.'/forum/topics/open/feed/Title', \Theme::page_feed(self::SITE, 'topics/open/page/2/', 'forum', 'Title', true));
        $this->assertSame(self::SITE.'/forum/feed/Title', \Theme::page_feed(self::SITE, 'page/2/', 'forum', 'Title', true));
        $this->assertSame(self::SITE.'/feed/Title', \Theme::page_feed(self::SITE, '/?page=2', null, 'Title', true));

        foreach (['/?page=2' => '/?feed', '/?page=2&action=index' => '/?action=index&amp;feed',
                  '/?action=tag&page=3&name=php' => '/?action=tag&amp;name=php&amp;feed',
                  '/?action=view&url=post&page=2&comments_page=3' => '/?action=view&amp;url=post&amp;feed',
                  '/?action=page&url=about' => '/?action=page&amp;url=about&amp;feed',
                  '/?action=search&query=page%3D2&homepage=2' => '/?action=search&amp;query=page%3D2&amp;homepage=2&amp;feed',
                  '/tag/php/page/2/' => '/tag/php/?feed'] as $request => $list)
            $this->assertSame(self::SITE.$list.'&amp;title=Title', \Theme::page_feed(self::SITE, $request, null, 'Title', false), $request);
    }

    public function testQueryStringsWithCleanUrls(): void {
        foreach (['/?action=tag&name=php' => '/?action=tag&amp;name=php',
                  '/?action=tag&name=php&page=2' => '/?action=tag&amp;name=php',
                  '/?action=archive&year=2026&month=12' => '/?action=archive&amp;year=2026&amp;month=12',
                  '/?action=search&query=a%2Fb%26c%3Dd' => '/?action=search&amp;query=a%2Fb%26c%3Dd',
                  '/?action=search&query=a/page/2/' => '/?action=search&amp;query=a/page/2/',
                  '/?action=index' => '/?action=index',
                  '/?utm_source=x' => '/?utm_source=x',
                  '/index.php?action=tag&name=php' => '/index.php?action=tag&amp;name=php'] as $request => $address)
            $this->assertSame(self::SITE.$address.'&amp;feed&amp;title=A+title',
                              \Theme::page_feed(self::SITE, $request, null, 'A title', true), $request);

        $this->assertSame(self::SITE.'/forum/?action=topics&amp;feed&amp;title=Topics',
                          \Theme::page_feed(self::SITE, '?action=topics', 'forum', 'Topics', true));
    }

    public function testMainControllerWithDirtyUrls(): void {
        $this->assertSame(self::SITE.'/?action=archive&amp;year=2026&amp;feed&amp;title=Archive',
                          \Theme::page_feed(self::SITE, '/?action=archive&year=2026', null, 'Archive', false));
        $this->assertSame(self::SITE.'/?action=index&amp;feed&amp;title=My+Site',
                          \Theme::page_feed(self::SITE, '/?action=index', null, 'My Site', false));
        $this->assertSame(self::SITE.'/archive/2026/12/?feed&amp;title=December+2026',
                          \Theme::page_feed(self::SITE, '/archive/2026/12/', null, 'December 2026', false));
        $this->assertSame(self::SITE.'/chyrp/?action=search&amp;feed&amp;title=Search',
                          \Theme::page_feed(self::SITE.'/chyrp', '/?action=search', null, 'Search', false));
    }
}
