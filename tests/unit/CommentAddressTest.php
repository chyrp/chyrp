<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;

/** Comment::address() and the author_ip column: a commenter's IPv4 or IPv6 address is stored as text that fits the column. */
final class CommentAddressTest extends UnitTestCase {
    public static function setUpBeforeClass(): void {
        parent::setUpBeforeClass();
        require_once INCLUDES_DIR.'/class/Model.php';
        require_once realpath(self::ROOT.'/modules/comments/model.Comment.php');
    }

    private static function column(): string {
        $source = file_get_contents(self::ROOT.'/modules/comments/comments.php');
        preg_match('/^\s*author_ip\s+(.+?),?$/m', $source, $match);

        return $match[1] ?? '';
    }

    public function testHighIpv4AddressesAreKept(): void {
        foreach (['128.0.0.0', '192.168.97.5', '255.255.255.255'] as $ip)
            $this->assertSame($ip, \Comment::address($ip));
    }

    public function testLowIpv4AndIpv6AddressesAreKept(): void {
        foreach (['127.0.0.1', '10.0.0.1', '2001:db8::1', '::1', '::ffff:192.0.2.128',
                  'ffff:ffff:ffff:ffff:ffff:ffff:255.255.255.255'] as $ip)
            $this->assertSame($ip, \Comment::address($ip));
    }

    public function testAnythingElseIsStoredEmpty(): void {
        foreach (['', ' ', 'unknown', '256.0.0.1', '1.2.3', '3232260357', '192.168.0.1, 10.0.0.1', "1.2.3.4'; --", 'fe80::1%eth0'] as $ip)
            $this->assertSame('', \Comment::address($ip), "$ip was kept.");

        $this->assertSame('', \Comment::address(null));
    }

    public function testTheColumnStoresTheAddressAsText(): void {
        $this->assertMatchesRegularExpression('/^VARCHAR\((\d+)\) DEFAULT \'\'$/', self::column());
        preg_match('/\d+/', self::column(), $length);

        $this->assertGreaterThanOrEqual(strlen('ffff:ffff:ffff:ffff:ffff:ffff:255.255.255.255'), (int) $length[0]);
    }
}
