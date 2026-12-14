<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/** Only users who may write posts or pages, or edit comments, get a preview. */
final class PreviewTest extends TestCase {
    public function testVisitorsCantPreview(): void {
        $response = $this->guest()->post('/includes/ajax.php', [
            'action' => 'preview', 'feather' => 'text', 'field' => 'body', 'content' => 'Preview text',
        ]);
        $this->assertSame(403, $response->status, 'A visitor who may not write posts or pages got a preview.');
        $this->assertStringNotContainsString('preview-content', $response->body);
    }

    public function testCommentEditorsCanPreview(): void {
        $enabled_here = false;
        if (!str_contains($this->page($this->admin(), '/admin/?action=modules')->body, 'action=disable&amp;module=comments&amp;')) {
            $this->assertSame(302, $this->admin()->get('/admin/?action=enable&module=comments&hash='.$this->hash())->status,
                              "The Comments module couldn't be enabled.");
            $enabled_here = true;
        }

        $token = bin2hex(random_bytes(4));
        $group = $this->createGroup("Chyrp test comment editors $token", ['view_site', 'edit_own_comment']);
        $password = bin2hex(random_bytes(8));
        $user = $this->createUser("chyrp-test-$token", "Chyrp test comment editors $token", true, $password);
        try {
            $response = $this->login("chyrp-test-$token", $password)->post('/includes/ajax.php', [
                'action' => 'preview', 'feather' => 'text', 'field' => 'body', 'content' => 'Comment preview',
            ]);
            $this->assertSame(200, $response->status, 'Someone who may edit their comments got no preview.');
            $this->assertStringContainsString('Comment preview', $response->body);
        } finally {
            $this->deleteUser($user);
            $this->deleteGroup($group);
            if ($enabled_here)
                $this->assertSame(302, $this->admin()->get('/admin/?action=disable&module=comments&hash='.$this->hash())->status,
                                  "The Comments module couldn't be disabled again.");
        }
    }

    public function testWritersCanPreview(): void {
        $response = $this->admin()->post('/includes/ajax.php', [
            'action' => 'preview', 'feather' => 'text', 'field' => 'body', 'content' => 'Preview text',
        ]);
        $this->assertSame(200, $response->status);
        $this->assertStringContainsString('preview-content', $response->body);
        $this->assertStringContainsString('Preview text', $response->body);
    }
}
