<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/** public_address() and is_public_ip(): files are only copied from http(s) addresses on public IPs. */
final class PublicUrlTest extends UnitTestCase
{
    public static function urls(): array
    {
        return [
            "public IPv4" => ["http://8.8.8.8/x.png", "8.8.8.8"],
            "public IPv4 over https" => ["https://1.1.1.1/", "1.1.1.1"],
            "public IPv6" => ["https://[2606:4700:4700::1111]/", "2606:4700:4700::1111"],
            "loopback" => ["http://127.0.0.1/", false],
            "localhost" => ["http://localhost/x", false],
            "decimal loopback" => ["http://2130706433/", false],
            "short hex loopback" => ["http://0x7f.1/", false],
            "private 10/8" => ["http://10.0.0.1/", false],
            "private 172.16/12" => ["http://172.16.5.5/", false],
            "private 192.168/16" => ["http://192.168.1.1/", false],
            "cloud metadata" => ["http://169.254.169.254/latest/meta-data/", false],
            "shared address space" => ["http://100.100.100.200/", false],
            "just outside shared space" => ["http://100.128.0.1/", "100.128.0.1"],
            "benchmarking" => ["http://198.18.0.1/", false],
            "multicast" => ["http://224.0.0.1/", false],
            "unspecified" => ["http://0.0.0.0/", false],
            "IPv6 loopback" => ["http://[::1]/", false],
            "IPv4-mapped loopback" => ["http://[::ffff:127.0.0.1]/", false],
            "IPv4-compatible loopback" => ["http://[::127.0.0.1]/", false],
            "NAT64 loopback" => ["http://[64:ff9b::7f00:1]/", false],
            "6to4 loopback" => ["http://[2002:7f00:1::]/", false],
            "IPv6 unique local" => ["http://[fd00:ec2::254]/", false],
            "IPv6 link-local" => ["http://[fe80::1]/", false],
            "login in the URL" => ["http://8.8.8.8@127.0.0.1/", false],
            "backslash" => ["http://127.0.0.1\\@8.8.8.8/", false],
            "ftp" => ["ftp://8.8.8.8/x", false],
            "file" => ["file:///etc/passwd", false],
            "no host" => ["http:///x", false],
            "not a URL" => ["not a url", false],
            "not a string" => [null, false],
        ];
    }

    #[DataProvider("urls")]
    public function testOnlyPublicHttpAddressesAreAccepted(mixed $url, string|false $address): void
    {
        $this->assertSame($address, public_address($url));
    }

    public function testRangesEndWhereTheyShould(): void
    {
        $this->assertFalse(is_public_ip("100.127.255.255"));
        $this->assertTrue(is_public_ip("100.128.0.0"));
        $this->assertFalse(is_public_ip("172.31.255.255"));
        $this->assertTrue(is_public_ip("172.32.0.0"));
        $this->assertTrue(is_public_ip("223.255.255.255"));
        $this->assertFalse(is_public_ip("not an address"));
    }

    public function testCopiesWithoutAListOnlyTakeMedia(): void
    {
        foreach (["page.html", "image.svg", "feed.xml", "script.php", "archive.zip", "noextension"] as $name)
            $this->assertFalse(upload_from_url("http://8.8.8.8/$name"), "$name was fetched.");
    }
}
