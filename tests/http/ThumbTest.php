<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/** Thumbnails (includes/thumb.php): only images in the uploads folder, cached as images. */
final class ThumbTest extends TestCase {
    public static function outsideUploads(): array {
        return [
            'configuration' => ['../includes/config.yaml.php'],
            'a script' => ['../index.php'],
            'an absolute path' => ['/etc/passwd'],
            'an image outside uploads' => ['../themes/stardust/images/dots-grey.gif'],
            'an FTP URL' => ['ftp://127.0.0.1/x.php'],
            'a phar path' => ['phar://../uploads/x.png/y.php'],
            'a NUL byte' => ["../uploads/x\0.png"],
            'a network path' => ['//127.0.0.1/share/x.gif'],
        ];
    }

    #[DataProvider('outsideUploads')]
    public function testOnlyImagesInUploadsAreServed(string $file): void {
        $response = $this->guest()->get('/includes/thumb.php?file='.urlencode($file).'&max_width=20');

        $this->assertSame(200, $response->status);
        $this->assertSame('image/png', $response->header('content-type'));
        $this->assertStringStartsWith("\x89PNG", $response->body, "$file wasn't answered with the error image.");
    }

    public function testThumbnailsOfUploadsAreServed(): void {
        $token = 'chyrp-test-'.bin2hex(random_bytes(4));
        $image = imagecreatetruecolor(2, 2);
        ob_start();
        imagepng($image);
        $png = ob_get_clean();
        $result = $this->uploadMediaOverXmlRpc("$token.png", $png);
        $this->assertCount(0, $result->xpath('//fault'), 'The image was refused: '.$result->asXML());

        $response = $this->guest()->get('/includes/thumb.php?file='.urlencode("../uploads/$token.png").'&max_width=1&max_height=1');
        $this->assertSame(200, $response->status);
        $this->assertSame('image/png', $response->header('content-type'));
        $this->assertSame([1, 1], array_slice(getimagesizefromstring($response->body), 0, 2));
    }

    public static function missingWidths(): array {
        return [['250px', 250], ['0', 100], ['-5', 100], ['abc', 100], ['', 100], ['20', 20], ['5000', 1000], ['99999999999999999999', 1000]];
    }

    #[DataProvider('missingWidths')]
    public function testTheErrorImageHasASensibleWidth(string $width, int $expected): void {
        $response = $this->guest()->get('/includes/thumb.php?file=../uploads/missing.png&max_width='.urlencode($width));
        $this->assertSame('image/png', $response->header('content-type'));
        $this->assertSame([$expected, 18], array_slice(getimagesizefromstring($response->body), 0, 2));
    }

    public static function sizes(): array {
        return ['width' => ['max_width=20', [20, 10]],
                'height' => ['max_height=10', [20, 10]],
                'both' => ['max_width=20&max_height=5', [10, 5]],
                'a unit' => ['max_width=20px', [20, 10]],
                'one side larger' => ['max_width=10000&max_height=10', [20, 10]],
                'a very small side' => ['max_width=1', [1, 1]],
                'square' => ['square=1&max_width=10', [10, 10]],
                'square by height' => ['square=1&max_height=10', [10, 10]],
                'square, one side larger' => ['square=1&max_width=10000&max_height=10', [40, 10]],
                'square, other side larger' => ['square=1&max_width=10&max_height=10000', [10, 40]],
                'square, enlarged' => ['square=1&max_width=30', [30, 30]],
                'quality' => ['max_width=20&quality=99999', [20, 10]],
                'large enough' => ['max_width=40', null],
                'no size' => ['quality=80', null],
                'negative' => ['max_width=-5', null]];
    }

    #[DataProvider('sizes')]
    public function testThumbnailSizes(string $query, ?array $expected): void {
        $name = 'chyrp-test-'.bin2hex(random_bytes(4)).'.png';
        $image = imagecreatetruecolor(40, 20);
        ob_start();
        imagepng($image);
        $result = $this->uploadMediaOverXmlRpc($name, ob_get_clean());
        $this->assertCount(0, $result->xpath('//fault'), 'The image was refused: '.$result->asXML());

        $response = $this->guest()->get('/includes/thumb.php?file='.urlencode("../uploads/$name").'&'.$query);
        if ($expected === null) {
            $this->assertSame(302, $response->status);
            $this->assertStringEndsWith("/uploads/$name", $response->header('location'));
        } else {
            $this->assertSame('image/png', $response->header('content-type'));
            $this->assertSame($expected, array_slice(getimagesizefromstring($response->body), 0, 2));
        }
    }

    public function testTheNewestSizesOfEachImageAreStored(): void {
        $name = 'chyrp-test-'.bin2hex(random_bytes(4)).'.jpg';
        $image = imagecreatetruecolor(80, 40);
        ob_start();
        imagejpeg($image);
        $result = $this->uploadMediaOverXmlRpc($name, ob_get_clean());
        $this->assertCount(0, $result->xpath('//fault'), 'The image was refused: '.$result->asXML());

        $guest = $this->guest();
        $served = fn(string $query): string => (string) $guest->get('/includes/thumb.php?file='.urlencode("../uploads/$name").'&'.$query)->header('content-disposition');
        sleep(1);
        $served('max_width=20&quality=100');
        $stored = $served('max_width=20&quality=100');
        $this->assertStringContainsString('filename=thumb_', $stored);
        $this->assertSame($stored, $served('max_width=20&quality=101'));
        $this->assertSame($stored, $served('max_width=20&quality=99999'));

        $this->assertStringContainsString("filename=$name", $served('max_width=20&quality=100&no_cache=true'));
        $this->assertSame($stored, $served('max_width=20&quality=100'), 'A request with no_cache removed the stored thumbnail.');

        sleep(1);
        for ($width = 21; $width <= 75; $width++)
            $served("max_width=$width");

        $this->assertStringContainsString('filename=thumb_', $served('max_width=75'));
        $this->assertStringContainsString("filename=$name", $served('max_width=20&quality=100'), 'The oldest size is still stored.');
        $this->assertSame($stored, $served('max_width=20&quality=100'), "A size isn't stored again.");

        $files = glob(dirname(__DIR__, 2).'/includes/caches/thumb_'.md5($name).'_*');
        array_map('unlink', $files);
        $this->assertLessThanOrEqual(50, count($files));
    }
}
