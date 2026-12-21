<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;

/** Session::cookie_domain(): the cookie's domain leaves out the port, IP addresses and single-label hosts, and is never anything but a valid domain. */
final class SessionDomainTest extends UnitTestCase {
    public static function setUpBeforeClass(): void {
        parent::setUpBeforeClass();
        require_once __DIR__.'/../src/session_stubs.php';
        require_once INCLUDES_DIR.'/class/Session.php';
    }

    public static function hosts(): array {
        return array('host name'                => array('example.com', 'example.com'),
                     'subdomain'                => array('blog.example.com', 'blog.example.com'),
                     'www host'                 => array('www.example.com', '.example.com'),
                     'host name with port'      => array('example.com:8080', 'example.com'),
                     'www host with port'       => array('www.example.com:8080', '.example.com'),
                     '.localhost name with port' => array('blog.localhost:8211', 'blog.localhost'),
                     'IPv4'                     => array('127.0.0.1', ''),
                     'IPv4 with port'           => array('127.0.0.1:8080', ''),
                     'IPv6 in brackets'         => array('[::1]', ''),
                     'IPv6 with port'           => array('[::1]:8080', ''),
                     'IPv6 without brackets'    => array('::1', ''),
                     'localhost'                => array('localhost', ''),
                     'localhost with port'      => array('localhost:8080', ''),
                     'www and one more label'   => array('www.localhost', ''),
                     'www and a top level'      => array('www.com', ''),
                     'upper case'               => array('WWW.Example.COM:80', '.example.com'),
                     'trailing dot'             => array('example.com.', 'example.com'),
                     'trailing dot with port'   => array('example.com.:8080', 'example.com'),
                     'unclosed bracket'         => array('[::1', ''),
                     'www with trailing dot'    => array('www.example.com.', '.example.com'),
                     'www twice'                => array('www.www.example.com', '.www.example.com'),
                     'empty'                    => array('', ''),
                     'only a port'              => array(':8080', ''),
                     'empty port'               => array('example.com:', ''),
                     'port that is no number'   => array('example.com:http', ''),
                     'several colons'           => array('example.com:80:80', ''),
                     'spaces'                   => array(' example.com ', ''),
                     'space inside'             => array('example .com', ''),
                     'control characters'       => array("example.com\r\nSet-Cookie: a=b", ''),
                     'semicolon'                => array('example.com;domain=com', ''),
                     'comma'                    => array('a.com,b.com', ''),
                     'user information'         => array('user@example.com', ''),
                     'slash'                    => array('example.com/path', ''),
                     'empty label'              => array('example..com', ''),
                     'leading dot'              => array('.example.com', ''),
                     'two trailing dots'        => array('example.com..', ''),
                     'label starting with dash' => array('-a.example.com', ''),
                     'underscore'               => array('a_b.example.com', ''),
                     'number as top level'      => array('1.2.3', ''),
                     'IPv4 as a number'         => array('2130706433', ''),
                     'non-ASCII'                => array("b\u{fc}cher.example", ''),
                     'label of 64 characters'   => array(str_repeat('a', 64).'.example.com', ''),
                     'name of 254 characters'   => array(str_repeat('a.', 126).'com', ''));
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('hosts')]
    public function testDomainOfAHost(string $host, string $expected): void {
        $this->assertSame($expected, \Session::cookie_domain($host));
    }

    public function testDomainOfNoHost(): void {
        $this->assertSame('', \Session::cookie_domain(null));
        $this->assertSame('', \Session::cookie_domain(array('example.com')));
    }
}
