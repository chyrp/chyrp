<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/** An export in which nothing matches the filter is still a zip file with a valid file for each type (#644). */
final class EmptyExportTest extends TestCase {
    public function testNothingMatchesTheFilter(): void {
        $fields = [];
        foreach (['posts', 'pages', 'groups', 'users'] as $type)
            $fields += [$type => 'on', "filter_$type" => 'chyrp-test-'.bin2hex(random_bytes(8))];

        $zip = tempnam(sys_get_temp_dir(), 'chyrp');
        file_put_contents($zip, $this->admin()->post('/admin/?action=export', $fields)->body);
        $archive = new \ZipArchive();
        $opened = $archive->open($zip);
        $files = [];
        for ($i = 0; $opened === true and $i < $archive->numFiles; $i++)
            $files[$archive->getNameIndex($i)] = $archive->getFromIndex($i);
        unlink($zip);

        $this->assertTrue($opened, "The export isn't a zip file.");
        $this->assertSame(['posts.atom', 'pages.atom', 'groups.yaml', 'users.yaml'], array_keys($files));
        foreach (['posts.atom', 'pages.atom'] as $name) {
            $feed = simplexml_load_string($files[$name]);
            $this->assertNotFalse($feed, "$name isn't valid XML.");
            $this->assertCount(0, $feed->entry);
        }
    }
}
