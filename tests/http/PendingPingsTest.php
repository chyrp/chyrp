<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/** Posts that aren't public send no pings; their trackback addresses wait until they are published. */
final class PendingPingsTest extends TestCase {
    private function exported(int $id): string {
        $zip = tempnam(sys_get_temp_dir(), 'chyrp');
        file_put_contents($zip, $this->admin()->post('/admin/?action=export', ['posts' => 'on', 'filter_posts' => "id:$id"])->body);
        $archive = new \ZipArchive();
        $this->assertTrue($archive->open($zip) === true, "The export isn't a zip.");
        $atom = (string) $archive->getFromName('posts.atom');
        $archive->close();
        unlink($zip);
        $this->assertStringContainsString('<entry ', $atom, 'The export is empty.');
        return $atom;
    }

    public function testDraftsKeepTheirTrackbacksUntilPublished(): void {
        $title = self::marker('pending pings');
        $now = date('Y-m-d H:i:s');
        $response = $this->admin()->post('/admin/?action=add_post', [
            'feather' => 'text', 'hash' => $this->hash(), 'title' => $title, 'body' => 'A draft.', 'status' => 'draft',
            'slug' => '', 'created_at' => $now, 'original_time' => $now, 'trackbacks' => 'http://trackback.invalid/ping',
        ]);
        $this->assertSame(302, $response->status);
        $id = $this->findId('post', $title);
        try {
            $this->assertStringContainsString('<pending_trackbacks>http://trackback.invalid/ping</pending_trackbacks>', $this->exported($id),
                                              "The draft's trackback address wasn't kept for later.");

            $response = $this->admin()->post('/admin/?action=update_post', [
                'id' => (string) $id, 'hash' => $this->hash(), 'title' => $title, 'body' => 'Now public.', 'status' => 'public',
                'slug' => '', 'created_at' => $now, 'original_time' => $now,
            ]);
            $this->assertSame(302, $response->status, 'Publishing the draft failed.');
            $this->assertStringNotContainsString('pending_trackbacks', $this->exported($id), 'Publishing the draft left its trackbacks unsent.');
        } finally {
            $this->deletePost($id);
        }
    }

    public function testPublicPostsKeepNoPendingTrackbacks(): void {
        $title = self::marker('public pings');
        $now = date('Y-m-d H:i:s');
        $this->admin()->post('/admin/?action=add_post', [
            'feather' => 'text', 'hash' => $this->hash(), 'title' => $title, 'body' => 'Public.', 'status' => 'public',
            'slug' => '', 'created_at' => $now, 'original_time' => $now, 'trackbacks' => 'http://trackback.invalid/ping',
        ]);
        $id = $this->findId('post', $title);
        try {
            $this->assertStringNotContainsString('pending_trackbacks', $this->exported($id));
        } finally {
            $this->deletePost($id);
        }
    }
}
