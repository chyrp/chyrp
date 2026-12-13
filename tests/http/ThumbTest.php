<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/** Thumbnails (includes/thumb.php): only images in the uploads folder, cached as images. */
final class ThumbTest extends TestCase
{
    public static function outsideUploads(): array
    {
        return [
            "configuration" => ["../includes/config.yaml.php"],
            "a script" => ["../index.php"],
            "an absolute path" => ["/etc/passwd"],
            "an image outside uploads" => ["../themes/stardust/images/dots-grey.gif"],
            "an FTP URL" => ["ftp://127.0.0.1/x.php"],
            "a phar path" => ["phar://../uploads/x.png/y.php"],
            "a NUL byte" => ["../uploads/x\0.png"],
            "a network path" => ["//127.0.0.1/share/x.gif"],
        ];
    }

    #[DataProvider("outsideUploads")]
    public function testOnlyImagesInUploadsAreServed(string $file): void
    {
        $response = $this->guest()->get("/includes/thumb.php?file=".urlencode($file)."&max_width=20");

        $this->assertSame(200, $response->status);
        $this->assertSame("image/png", $response->header("content-type"));
        $this->assertStringStartsWith("\x89PNG", $response->body, "$file wasn't answered with the error image.");
    }

    public function testThumbnailsOfUploadsAreServed(): void
    {
        $token = "chyrp-test-".bin2hex(random_bytes(4));
        $image = imagecreatetruecolor(2, 2);
        ob_start();
        imagepng($image);
        $png = ob_get_clean();
        $result = $this->uploadMediaOverXmlRpc("$token.png", $png);
        $this->assertCount(0, $result->xpath("//fault"), "The image was refused: ".$result->asXML());

        $response = $this->guest()->get("/includes/thumb.php?file=".urlencode("../uploads/$token.png")."&max_width=1&max_height=1");
        $this->assertSame(200, $response->status);
        $this->assertSame("image/png", $response->header("content-type"));
        $this->assertSame([1, 1], array_slice(getimagesizefromstring($response->body), 0, 2));
    }
}
