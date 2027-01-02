<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\Response;
use Chyrp\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The editor's image upload and list of uploaded images: the admin actions upload_image and
 * uploaded_images, and includes/uploader.php and includes/uploaded.php, which answer the same until 2.24.
 */
final class EditorUploadTest extends TestCase {
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    /** @return array<string, array{string, string}> */
    public static function addresses(): array {
        return ['admin actions' => ['/admin/?action=upload_image', '/admin/?action=uploaded_images'],
                'old files'     => ['/includes/uploader.php', '/includes/uploaded.php']];
    }

    private static function image(string $name, string $type = 'image/png'): \CURLStringFile {
        return new \CURLStringFile(base64_decode(self::PNG), $name, $type);
    }

    #[DataProvider('addresses')]
    public function testAnImageIsUploadedAndListed(string $upload, string $list): void {
        $token = 'chyrp-test-'.bin2hex(random_bytes(4));
        $response = $this->admin()->post($upload, ['file' => self::image("$token.png")]);
        $this->assertSame(200, $response->status);

        $link = json_decode($response->body, true)['filelink'] ?? null;
        $this->assertIsString($link, 'The answer has no file link: '.substr($response->body, 0, 200));
        $this->deleteUploadAfterwards(basename($link));
        $this->assertSame(self::baseUrl()."/uploads/$token.png", $link);
        $this->assertSame(base64_decode(self::PNG), $this->guest()->get($link)->body);

        $images = json_decode($this->page($this->admin(), $list)->body, true);
        $this->assertIsArray($images);
        $this->assertContains(['thumb' => $link, 'image' => $link], $images);
    }

    public function testBothAddressesAnswerTheSame(): void {
        [[$new_upload, $new_list], [$old_upload, $old_list]] = array_values(self::addresses());
        $this->assertSame($this->page($this->admin(), $old_list)->body, $this->page($this->admin(), $new_list)->body);

        foreach ([$new_upload, $old_upload] as $upload) {
            $response = $this->admin()->post($upload, ['file' => self::image('chyrp-test.txt', 'text/plain')]);
            $this->assertRefused('Only PNG, JPEG, GIF and WebP images are accepted.', $response);

            $this->assertSame(400, $this->admin()->post($upload, [])->status, "$upload took a request without a file.");
        }
    }

    private function assertRefused(string $message, Response $response): void {
        $this->assertCleanResponse($response, 400);
        $this->assertStringStartsWith('application/json', (string) $response->header('content-type'));
        $this->assertSame(['error' => $message], json_decode($response->body, true));
    }

    private static function picture(string $function): string {
        ob_start();
        $function(imagecreatetruecolor(2, 2));
        return ob_get_clean();
    }

    public function testEveryImageTypeIsStored(): void {
        foreach (['png' => 'imagepng', 'jpg' => 'imagejpeg', 'jpeg' => 'imagejpeg', 'gif' => 'imagegif', 'webp' => 'imagewebp', 'WEBP' => 'imagewebp'] as $extension => $function) {
            $name = 'chyrp-test-'.bin2hex(random_bytes(4)).'.'.$extension;
            $content = self::picture($function);
            $response = $this->admin()->post('/admin/?action=upload_image', ['file' => new \CURLStringFile($content, $name, "image/$extension")]);
            $this->assertCleanResponse($response);
            $link = self::baseUrl()."/uploads/$name";
            $this->assertSame(['filelink' => $link], json_decode($response->body, true));
            $this->deleteUploadAfterwards($name);
            $this->assertSame($content, $this->guest()->get($link)->body);
            $this->assertContains(['thumb' => $link, 'image' => $link],
                                  json_decode($this->page($this->admin(), '/admin/?action=uploaded_images')->body, true), "The list leaves out $extension.");
        }
    }

    public function testOnlyImagesAreStored(): void {
        $token = 'chyrp-test-'.bin2hex(random_bytes(4));
        $webp = self::picture('imagewebp');
        $refused = [
            'text named .webp'           => ["$token-1.webp", 'RIFF text WEBP', 'image/webp'],
            'a PNG named .webp'          => ["$token-2.webp", base64_decode(self::PNG), 'image/webp'],
            'text named .png'            => ["$token-3.png", '<script>go()</script>', 'image/png'],
            'a WebP named .html'         => ["$token-4.html", $webp, 'image/webp'],
            'a WebP named .php'          => ["$token-5.php", $webp, 'image/webp'],
            'a WebP without a file type' => ["$token-6", $webp, 'image/webp'],
            'an SVG image'               => ["$token-7.svg", '<svg xmlns="http://www.w3.org/2000/svg" width="1" height="1"/>', 'image/svg+xml'],
            'a BMP image'                => ["$token-8.bmp", self::picture('imagebmp'), 'image/bmp'],
        ];
        foreach ($refused as $what => [$name, $content, $type]) {
            $response = $this->admin()->post('/admin/?action=upload_image', ['file' => new \CURLStringFile($content, $name, $type)]);
            $this->assertSame(400, $response->status, "The editor stored $what.");
            $this->assertRefused('Only PNG, JPEG, GIF and WebP images are accepted.', $response);
            $this->page($this->guest(), "/uploads/$name", 404);
        }
    }

    public function testTooLargeAnImageIsRefusedWithTheLimit(): void {
        $toggle = fn(string $action) => $this->assertSame(302, $this->admin()->get("/admin/?action=$action&feather=photo&hash=".$this->hash())->status);
        $off = str_contains($this->page($this->admin(), '/admin/?action=feathers')->body, 'action=enable&amp;feather=photo&amp;');
        if ($off)
            $toggle('enable');

        $write = $this->admin()->get('/admin/?action=write_post&feather=photo')->body;
        if ($off)
            $toggle('disable');

        $this->assertSame(1, preg_match('~Max\. file size: (\w+)~', $write, $limit), 'The Photo field has no size limit.');

        $large = base64_decode(self::PNG).str_repeat('x', ini_parse_quantity($limit[1]));
        $response = $this->admin()->post('/admin/?action=upload_image', ['file' => new \CURLStringFile($large, 'chyrp-test-large.png', 'image/png')]);
        $this->assertRefused("A file is larger than $limit[1], the most this server accepts.", $response);
    }

    #[DataProvider('addresses')]
    public function testGuestsAndUsersWhoMayNotWritePostsAreRefused(string $upload, string $list): void {
        $token = bin2hex(random_bytes(4));
        $login = "chyrptest$token";
        $password = bin2hex(random_bytes(8));
        $id = $this->createUser($login, 'Friend', true, $password);
        try {
            foreach (['A guest' => $this->guest(), 'A user without Add Posts' => $this->login($login, $password)] as $who => $client) {
                $this->assertSame(403, $client->post($upload, ['file' => self::image("chyrp-test-$token.png")])->status, "$who could upload.");
                $this->assertSame(403, $client->get($list)->status, "$who could list the uploads.");
            }
            $this->page($this->guest(), "/uploads/chyrp-test-$token.png", 404);
        } finally {
            $this->deleteUser($id);
        }
    }

    #[DataProvider('addresses')]
    public function testAnUploadFromAnotherSiteIsRefused(string $upload, string $list): void {
        $token = 'chyrp-test-'.bin2hex(random_bytes(4));
        $this->admin();
        $admin = $this->login(getenv('CHYRP_TEST_LOGIN'), getenv('CHYRP_TEST_PASSWORD'));
        $admin->sendHeader('Origin: https://evil.example');
        $this->assertSame(403, $admin->post($upload, ['file' => self::image("$token.png")])->status, 'An upload from another site was accepted.');
        $this->page($this->guest(), "/uploads/$token.png", 404);

        $admin->sendHeader('Origin: '.self::baseUrl());
        $response = $admin->post($upload, ['file' => self::image("$token.png")]);
        $link = json_decode($response->body, true)['filelink'] ?? null;
        $this->assertIsString($link, 'An upload from this site was refused: '.substr($response->body, 0, 200));
        $this->deleteUploadAfterwards(basename($link));
    }
}
