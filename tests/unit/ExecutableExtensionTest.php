<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/** is_executable_extension(): extensions upload() refuses, whatever the caller allows. */
final class ExecutableExtensionTest extends UnitTestCase
{
    public static function extensions(): array
    {
        return [
            'php' => ['php', true],
            'upper case' => ['PHP', true],
            'php versions' => ['php7', true],
            'phtml' => ['phtml', true],
            'phar' => ['phar', true],
            'cgi' => ['cgi', true],
            'htaccess' => ['htaccess', true],
            'user.ini' => ['ini', true],
            'IIS config' => ['config', true],
            'IIS certificate handler' => ['cer', true],
            'server-side includes' => ['shtm', true],
            'trailing space' => ['php ', true],
            'jpg' => ['jpg', false],
            'pdf' => ['pdf', false],
            'tar.gz' => ['tar.gz', false],
            'php inside a word' => ['phpx', false],
            'empty' => ['', false],
            'not a string' => [null, false],
        ];
    }

    #[DataProvider('extensions')]
    public function testExecutableExtensionsAreRecognised(mixed $extension, bool $executable): void
    {
        $this->assertSame($executable, is_executable_extension($extension));
    }
}
