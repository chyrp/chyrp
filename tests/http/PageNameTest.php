<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/** Only plain names find a theme's or an extension's own pages; a name with a slash in it finds nothing. */
final class PageNameTest extends TestCase {
    public function testEncodedSlashesFindNoFiles(): void {
        foreach (array('%2e%2e%2flayouts%2fdefault', 'x%2f%2e%2e%2f404', '%2e%2e%5clayouts%5cdefault', '%2e%2fsearch', 'a%2fb',
                       '%252e%252e%252flayouts%252fdefault') as $name) {
            $response = $this->guest()->get('/'.$name.'/');
            $this->assertSame(404, $response->status, "/$name/ shows a page.");
        }
    }

    public function testPlainNamesStillWork(): void {
        $this->page($this->guest(), '/archive/');
        $this->page($this->guest(), '/nothing-here/', 404);
    }
}
