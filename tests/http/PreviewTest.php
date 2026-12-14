<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/** Only users who may write posts or pages get a preview. */
final class PreviewTest extends TestCase {
    public function testVisitorsCantPreview(): void {
        $response = $this->guest()->post('/includes/ajax.php', [
            'action' => 'preview', 'feather' => 'text', 'field' => 'body', 'content' => 'Preview text',
        ]);
        $this->assertSame(403, $response->status, 'A visitor who may not write posts or pages got a preview.');
        $this->assertStringNotContainsString('preview-content', $response->body);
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
