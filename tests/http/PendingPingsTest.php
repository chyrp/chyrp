<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/**
 * Posts that aren't public send no pings; their trackback addresses wait, shown in the edit form's Trackbacks field,
 * until the post goes public. Outbound pings can't be watched here (Chyrp won't ping private addresses), so these
 * tests follow the pending addresses.
 */
final class PendingPingsTest extends TestCase {
    private const TRACKBACK = 'http://trackback.invalid/ping';

    private function addPost(string $title, string $status, string $created_at): int {
        $response = $this->admin()->post('/admin/?action=add_post', [
            'feather' => 'text', 'hash' => $this->hash(), 'title' => $title, 'body' => 'A post.', 'status' => $status,
            'slug' => '', 'created_at' => $created_at, 'original_time' => date('Y-m-d H:i:s'), 'trackbacks' => self::TRACKBACK,
        ]);
        $this->assertSame(302, $response->status, "Adding the $status post failed.");
        return $this->findId('post', $title);
    }

    private function pending(int $id): string {
        return (string) $this->page($this->admin(), "/admin/?action=edit_post&id=$id")->inputValue('trackbacks');
    }

    private function postStatus(int $id): string {
        preg_match('~<select[^>]*name="status".*?<option value="([^"]+)" selected~s',
                   $this->page($this->admin(), "/admin/?action=edit_post&id=$id")->body, $match);
        return $match[1] ?? '';
    }

    public function testDraftsKeepTheirTrackbacksUntilPublished(): void {
        $title = self::marker('pending pings');
        $now = date('Y-m-d H:i:s');
        $id = $this->addPost($title, 'draft', $now);
        try {
            $this->assertSame(self::TRACKBACK, $this->pending($id), "The draft's trackback address wasn't kept for later.");

            $response = $this->admin()->post('/admin/?action=update_post', [
                'id' => (string) $id, 'hash' => $this->hash(), 'title' => $title, 'body' => 'Now public.', 'status' => 'public',
                'slug' => '', 'created_at' => $now, 'original_time' => $now, 'trackbacks' => $this->pending($id),
            ]);
            $this->assertSame(302, $response->status, 'Publishing the draft failed.');
            $this->assertSame('', $this->pending($id), 'Publishing the draft left its trackbacks unsent.');
        } finally {
            $this->deletePost($id);
        }
    }

    public function testPublicPostsKeepNoPendingTrackbacks(): void {
        $id = $this->addPost(self::marker('public pings'), 'public', date('Y-m-d H:i:s'));
        try {
            $this->assertSame('', $this->pending($id));
        } finally {
            $this->deletePost($id);
        }
    }

    public function testScheduledPostsSendTheirTrackbacksWhenTheyGoLive(): void {
        $id = $this->addPost(self::marker('scheduled pings'), 'scheduled', date('Y-m-d H:i:s', time() - 3600));
        try {
            $this->assertSame(self::TRACKBACK, $this->pending($id), "The scheduled post's trackbacks weren't kept.");

            $this->guest()->get('/');
            $this->assertSame('public', $this->postStatus($id), "The scheduled post didn't go live.");
            $this->assertSame('', $this->pending($id), 'Going live left its trackbacks unsent.');
        } finally {
            $this->deletePost($id);
        }
    }
}
