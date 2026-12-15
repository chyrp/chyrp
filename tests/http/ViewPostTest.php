<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/**
 * AJAX view_post redraws a post after an inline edit as the page it's on shows
 * it: on the post's own page (route action "view") Stardust's title isn't a link.
 */
final class ViewPostTest extends TestCase {
    private function view(int $id, ?string $route_action = null): string {
        $fields = ['action' => 'view_post', 'context' => 'all', 'id' => (string) $id, 'reason' => 'cancelled'];
        if ($route_action !== null)
            $fields['route_action'] = $route_action;

        $response = $this->guest()->post('/includes/ajax.php', $fields);
        $this->assertSame(200, $response->status);
        return $response->body;
    }

    public function testTheTitleIsPlainOnThePostsOwnPage(): void {
        $title = self::marker('view post title');
        $id = $this->createPost($title, 'A post redrawn after an inline edit.');

        $this->assertStringNotContainsString('rel="bookmark"', $this->view($id, 'view'),
                                             'The title links to the page it is on.');
        $this->assertStringContainsString($title, $this->view($id, 'view'));
    }

    public function testTheTitleIsALinkElsewhere(): void {
        $title = self::marker('view post link');
        $id = $this->createPost($title, 'A post redrawn on the front page.');

        $this->assertStringContainsString('rel="bookmark"', $this->view($id));
        $this->assertStringContainsString('rel="bookmark"', $this->view($id, 'index'));
    }

    public function testAnInvalidRouteActionIsIgnored(): void {
        $title = self::marker('view post invalid');
        $id = $this->createPost($title, 'A post redrawn with a bad route action.');

        $body = $this->view($id, 'view"><b>x</b>');
        $this->assertStringContainsString('rel="bookmark"', $body);
        $this->assertStringNotContainsString('<b>x</b>', $body);
    }
}
