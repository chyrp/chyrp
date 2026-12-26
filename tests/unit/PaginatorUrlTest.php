<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** Paginator: with clean URLs the page number goes into the path, before the query string. */
#[RunTestsInSeparateProcesses]
final class PaginatorUrlTest extends UnitTestCase {
    protected function setUp(): void {
        require_once __DIR__.'/../src/route_stubs.php';
        self::load('class/Paginator.php');

        if (!defined('ADMIN'))
            define('ADMIN', false);
    }

    public static function addresses(): array {
        return array(array(true, '/', '/page/3/'),
                     array(true, '/tag/php/', '/tag/php/page/3/'),
                     array(true, '/tag/php', '/tag/php/page/3/'),
                     array(true, '/tag/php/page/2', '/tag/php/page/3/'),
                     array(true, '/tag/php/page/2/', '/tag/php/page/3/'),
                     array(true, '/tag/php/?a=1&b=2', '/tag/php/page/3/?a=1&amp;b=2'),
                     array(true, '/tag/php/page/2?a=1', '/tag/php/page/3/?a=1'),
                     array(true, '/category/news/page/2/', '/category/news/page/3/'),
                     array(true, '/search/word/', '/search/word/page/3/'),
                     array(true, '/author/admin/page/2', '/author/admin/page/3/'),
                     array(true, '/?fbclid=abc', '/page/3/?fbclid=abc'),
                     array(true, '/?action=tag&name=php', '/?action=tag&amp;name=php&amp;page=3'),
                     array(true, '/?action=tag&name=php&page=2', '/?action=tag&amp;name=php&amp;page=3'),
                     array(false, '/', '/?page=3'),
                     array(false, '/?action=tag&name=php', '/?action=tag&amp;name=php&amp;page=3'),
                     array(false, '/?page=2&action=tag', '/?page=3&amp;action=tag'),
                     array(false, '/?comments_page=4', '/?comments_page=4&amp;page=3'),
                     array(false, "/?page=1'&action=tag", '/?page=3&amp;action=tag'),
                     array(false, '/?page=abc', '/?page=3'),
                     array(false, '/?page=', '/?page=3'));
    }

    #[DataProvider('addresses')]
    public function testNextAndPreviousPage(bool $clean, string $address, string $expected): void {
        \Config::current()->clean_urls = $clean;
        $_SERVER = array('HTTP_HOST' => 'localhost', 'SERVER_PORT' => 80, 'REQUEST_URI' => $address) + $_SERVER;

        $paginator = new \Paginator(range(1, 50), 5, 'page', false, 2);
        $this->assertSame('http://localhost'.$expected, $paginator->next_page_url());

        $paginator = new \Paginator(range(1, 50), 5, 'page', false, 4);
        $this->assertSame('http://localhost'.$expected, $paginator->prev_page_url());
        $this->assertSame('http://localhost'.$expected, $paginator->next_page_url(3));
    }
}
