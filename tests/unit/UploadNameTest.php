<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/** is_upload_name(): only plain file names directly inside the uploads directory. */
final class UploadNameTest extends UnitTestCase
{
    public static function names(): array
    {
        return [
            'plain name' =>              ['photo.jpg', true],
            'dots inside a name' =>      ['my..notes.txt', true],
            'spaces and unicode' =>      ['Café menu 2026.pdf', true],
            'parent directory' =>        ['../includes/config.yaml.php', false],
            'subdirectory' =>            ['seed/photo.jpg', false],
            'absolute path' =>           ['/etc/passwd', false],
            'backslash' =>               ['..\\includes\\config.yaml.php', false],
            'null byte' =>               ["photo.jpg\0.php", false],
            'dot' =>                     ['.', false],
            'dot dot' =>                 ['..', false],
            'dotfile' =>                 ['.htaccess', false],
            'empty' =>                   ['', false],
            'array' =>                   [['photo.jpg'], false],
            'null' =>                    [null, false],
        ];
    }

    #[DataProvider('names')]
    public function testOnlyPlainFileNamesAreAccepted(mixed $name, bool $accepted): void
    {
        $this->assertSame($accepted, is_upload_name($name));
    }
}
