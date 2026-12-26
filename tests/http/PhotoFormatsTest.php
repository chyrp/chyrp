<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\Response;
use Chyrp\Tests\TestCase;

/** The Photo feather takes the same formats when adding and editing, and says how large a file may be (#721). */
final class PhotoFormatsTest extends TestCase {
    /** An animated WebP image of 600 by 1 pixels, which GD can't read. */
    private const ANIMATED = "RIFF\x2e\0\0\0WEBPVP8X\x0a\0\0\0\x02\0\0\0\x57\x02\0\0\0\0ANIM\x06\0\0\0\0\0\0\0\0\0ANMF\0\0\0\0";

    private \Closure $restore;

    protected function setUp(): void {
        $off = str_contains($this->page($this->admin(), '/admin/?action=feathers')->body, 'action=enable&amp;feather=photo&amp;');
        $toggle = fn(string $action) => $this->assertSame(302, $this->admin()->get("/admin/?action=$action&feather=photo&hash=".$this->hash())->status);
        $this->restore = $off ? fn() => $toggle('disable') : function () {};
        if ($off)
            $toggle('enable');
    }

    protected function tearDown(): void {
        ($this->restore)();
    }

    private static function webp(int $width): string {
        ob_start();
        imagewebp(imagecreatetruecolor($width, 2));
        return ob_get_clean();
    }

    private function send(string $action, string $title, string $name, string $content, array $fields = []): Response {
        $now = date('Y-m-d H:i:s');
        return $this->admin()->post("/admin/?action=$action", $fields + [
            'feather' => 'photo', 'hash' => $this->hash(), 'title' => $title, 'caption' => '',
            'photo' => new \CURLStringFile($content, $name), 'status' => 'public', 'slug' => '',
            'created_at' => $now, 'original_time' => $now, 'trackbacks' => '',
        ]);
    }

    public function testWebPIsAcceptedAndResized(): void {
        $token = 'chyrp-test-'.bin2hex(random_bytes(4));
        $title = self::marker('webp');
        $this->assertSame(302, $this->send('add_post', $title, "$token.webp", self::webp(600))->status, "A WebP photo wasn't saved.");
        $id = $this->findId('post', $title);
        try {
            $this->assertSame(302, $this->send('update_post', $title, "$token-2.webp", self::webp(600), ['id' => (string) $id])->status,
                              "A WebP photo didn't replace the old one.");

            $response = $this->guest()->get('/includes/thumb.php?file='.urlencode("../uploads/$token-2.webp").'&max_width=300&quality=100');
            $this->assertSame('image/webp', $response->header('content-type'));
            $this->assertSame([300, 1, IMAGETYPE_WEBP], array_slice(getimagesizefromstring($response->body), 0, 3));
        } finally {
            $this->deletePost($id);
        }
    }

    public function testWebPThatCannotBeResizedIsShownAsItIs(): void {
        $name = 'chyrp-test-'.bin2hex(random_bytes(4)).'.webp';
        $this->assertSame([600, 1, IMAGETYPE_WEBP], array_slice(getimagesizefromstring(self::ANIMATED), 0, 3));
        $this->uploadMediaOverXmlRpc($name, self::ANIMATED);

        $response = $this->guest()->get('/includes/thumb.php?file='.urlencode("../uploads/$name").'&max_width=300');
        $this->assertSame(302, $response->status);
        $this->assertStringEndsWith("/uploads/$name", $response->header('location'));
    }

    public function testOtherFormatsAndTooLargeFilesAreRefused(): void {
        $write = $this->page($this->admin(), '/admin/?action=write_post&feather=photo')->body;
        $this->assertSame(1, preg_match('~Max\. file size: (\w+)~', $write, $limit), 'The Photo field has no size limit.');
        $large = str_repeat('x', ini_parse_quantity($limit[1]) + 1);

        $title = self::marker('photo formats');
        $token = 'chyrp-test-'.bin2hex(random_bytes(4));
        $this->assertSame(302, $this->send('add_post', $title, "$token.webp", self::webp(2))->status);
        $id = $this->findId('post', $title);
        try {
            foreach (['add_post' => [], 'update_post' => ['id' => (string) $id]] as $action => $fields) {
                $response = $this->send($action, $title, "$token.tiff", 'x', $fields);
                $this->assertSame(400, $response->status, "$action took a TIFF file.");
                $this->assertStringContainsString('<code>*.webp</code>', $response->body);

                $response = $this->send($action, $title, "$token-large.png", $large, $fields);
                $this->assertSame(400, $response->status, "$action took a file that's too large.");
                $this->assertStringContainsString("A file is larger than $limit[1], the most this server accepts.", $response->body);
            }
            $this->assertStringStartsWith('RIFF', $this->page($this->guest(), "/uploads/$token.webp")->body);
        } finally {
            $this->deletePost($id);
        }
    }
}
