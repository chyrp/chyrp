<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\Response;
use Chyrp\Tests\TestCase;

/**
 * /?action=random goes to a random post of a feather, text by default, that the visitor can view, on every
 * database; a feather without such posts is a 404 (#894). Quote is enabled for the test if it isn't.
 */
final class RandomPostTest extends TestCase {
    private bool $quote_was_enabled = false;

    protected function setUp(): void {
        $this->quote_was_enabled = $this->quoteEnabled();
        if (!$this->quote_was_enabled)
            $this->assertSame(302, $this->admin()->get('/admin/?action=enable&feather=quote&hash='.$this->hash())->status,
                              "The Quote feather couldn't be enabled.");
    }

    protected function tearDown(): void {
        if ($this->quoteEnabled() != $this->quote_was_enabled)
            $this->admin()->get('/admin/?action='.($this->quote_was_enabled ? 'enable' : 'disable').'&feather=quote&hash='.$this->hash());
    }

    private function quoteEnabled(): bool {
        return str_contains($this->page($this->admin(), '/admin/?action=feathers')->body, 'action=disable&amp;feather=quote&amp;');
    }

    private function random(string $query): Response {
        return $this->guest()->get('/?action=random'.$query);
    }

    private function permalink(int $id): string {
        $response = $this->guest()->get("/?action=id&id=$id");
        $this->assertSame(302, $response->status, "The permalink of post $id didn't redirect.");
        return (string) $response->header('location');
    }

    private function assertNotFound(string $query): void {
        $response = $this->random($query);
        $this->assertSame(404, $response->status, "/?action=random$query isn't a 404.");
        $this->assertSame([], $response->phpErrors(), "PHP errors for /?action=random$query");
    }

    private function quote(string $status): int {
        $title = self::marker("random $status");
        return $this->createPost($title, '', $status, ['feather' => 'quote', 'quote' => $title, 'source' => 'Someone']);
    }

    public function testATextPostByDefault(): void {
        $ids = [$this->createPost(self::marker('random public'), 'A public post.'),
                $this->createPost(self::marker('random draft'), 'A draft.', 'draft'),
                $this->createPost(self::marker('random private'), 'A private post.', 'private')];
        try {
            foreach (['', '&feather=', '&feather=text', '&feather[]=quote', '&feather='.rawurlencode('te xt!')] as $query)
                for ($try = 0; $try < 5; $try++) {
                    $response = $this->random($query);
                    $this->assertSame(302, $response->status, "/?action=random$query didn't redirect.");
                    $location = (string) $response->header('location');
                    $this->assertStringStartsWith(self::baseUrl().'/', $location);
                    $this->assertNotSame('', trim(substr($location, strlen(self::baseUrl())), '/'), "/?action=random$query went to the home page.");
                    $this->assertStringNotContainsString('//', substr($location, strlen(self::baseUrl())), "/?action=random$query went to a doubled slash.");

                    $post = $this->guest()->get($location);
                    $this->assertSame(200, $post->status, "/?action=random$query went to $location, which the guest can't view.");
                    $this->assertSame([], $post->phpErrors(), "PHP errors on $location");
                }
        } finally {
            foreach ($ids as $id)
                $this->deletePost($id);
        }
    }

    public function testAFeatherWithoutVisiblePostsIsNotFound(): void {
        $this->assertNotFound('&feather=nosuch');

        $ids = [$this->quote('draft'), $this->quote('private')];
        try {
            $this->assertNotFound('&feather=quote');

            $ids[] = $public = $this->quote('public');
            $permalink = $this->permalink($public);
            for ($try = 0; $try < 3; $try++) {
                $response = $this->random('&feather=quote');
                $this->assertSame(302, $response->status, "/?action=random&feather=quote didn't redirect.");
                $this->assertSame($permalink, $response->header('location'), "/?action=random&feather=quote didn't go to the only public quote.");
            }

            $this->assertSame(302, $this->admin()->get('/admin/?action=disable&feather=quote&hash='.$this->hash())->status);
            $this->assertNotFound('&feather=quote');
        } finally {
            if (!$this->quoteEnabled())
                $this->admin()->get('/admin/?action=enable&feather=quote&hash='.$this->hash());
            foreach ($ids as $id)
                $this->deletePost($id);
        }
    }
}
