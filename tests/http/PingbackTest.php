<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/** Pingbacks are only accepted for public posts, and say nothing about others. */
final class PingbackTest extends TestCase {
    private function ping(string $target): int {
        $xml = '<?xml version="1.0"?><methodCall><methodName>pingback.ping</methodName><params>'.
               '<param><value><string>http://source.invalid/page</string></value></param>'.
               '<param><value><string>'.htmlspecialchars($target).'</string></value></param>'.
               '</params></methodCall>';

        $response = $this->guest()->postRaw('/includes/xmlrpc.php', $xml, 'text/xml');
        $this->assertSame(200, $response->status);
        $this->assertSame(1, preg_match('~<name>faultCode</name>\s*<value><int>(\d+)</int>~', $response->body, $fault),
                          'The pingback was accepted: '.substr($response->body, 0, 300));
        return (int) $fault[1];
    }

    public function testOnlyPublicPostsTakePingbacks(): void {
        foreach (['draft' => 33, 'public' => 16] as $status => $fault) {
            $title = self::marker("pingback $status");
            $id = $this->createPost($title, 'A post to ping.', $status);
            try {
                $this->assertSame($fault, $this->ping(self::baseUrl().'/?action=view&url='.sanitize_test_slug($title)),
                                  "A pingback to a $status post got the wrong answer.");
            } finally {
                $this->deletePost($id);
            }
        }
    }
}

function sanitize_test_slug(string $title): string {
    return trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($title)), '-');
}
