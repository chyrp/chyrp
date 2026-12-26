<?php

namespace Chyrp\Tests\Http;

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
            $this->assertSame(200, $response->status, "$upload refused a file that isn't an image differently.");
            $this->assertSame('', $response->body, "$upload stored a file that isn't an image.");

            $this->assertSame(400, $this->admin()->post($upload, [])->status, "$upload took a request without a file.");
        }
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
