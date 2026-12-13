<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/** is_public_url(): http(s) addresses on public IPs only, for copying files from a URL. */
final class PublicUrlTest extends UnitTestCase
{
    public static function urls(): array
    {
        return [
            "public IPv4" => ["http://8.8.8.8/x.png", true],
            "public IPv4 over https" => ["https://1.1.1.1/", true],
            "loopback" => ["http://127.0.0.1/", false],
            "localhost" => ["http://localhost/x", false],
            "private 10/8" => ["http://10.0.0.1/", false],
            "private 172.16/12" => ["http://172.16.5.5/", false],
            "private 192.168/16" => ["http://192.168.1.1/", false],
            "cloud metadata" => ["http://169.254.169.254/latest/meta-data/", false],
            "shared address space" => ["http://100.100.100.200/", false],
            "just outside shared space" => ["http://100.128.0.1/", true],
            "unspecified" => ["http://0.0.0.0/", false],
            "IPv6 loopback" => ["http://[::1]/", false],
            "IPv4-mapped loopback" => ["http://[::ffff:127.0.0.1]/", false],
            "ftp" => ["ftp://8.8.8.8/x", false],
            "file" => ["file:///etc/passwd", false],
            "no host" => ["http:///x", false],
            "not a URL" => ["not a url", false],
            "not a string" => [null, false],
        ];
    }

    #[DataProvider("urls")]
    public function testOnlyPublicHttpAddressesAreAccepted(mixed $url, bool $public): void
    {
        $this->assertSame($public, is_public_url($url));
    }
}
