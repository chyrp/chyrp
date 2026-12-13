<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** upload() and unique_filename() with and without extensions, in a throwaway uploads directory. */
#[RunTestsInSeparateProcesses]
#[IgnoreDeprecations]
final class UploadFilenameTest extends UnitTestCase {
    private static string $dir;

    protected function setUp(): void {
        self::$dir = sys_get_temp_dir().'/chyrp-uploads-'.bin2hex(random_bytes(6));
        mkdir(self::$dir.'/uploads', 0777, true);
        define('MAIN_DIR', self::$dir);
        require_once __DIR__.'/../src/read_more_stubs.php';
        \Config::current()->uploads_path = '/uploads/';
    }

    protected function tearDown(): void {
        exec('rm -rf '.escapeshellarg(self::$dir));
    }

    private static function put(string $name): string {
        $source = self::$dir.'/source';
        file_put_contents($source, 'data');
        return upload(['name' => $name, 'tmp_name' => $source], null, '', true);
    }

    public function testUploadKeepsNamesWithoutAnExtension(): void {
        $this->assertSame('notes', self::put('notes'));
        $this->assertSame('notes-2', self::put('notes'));
        $this->assertFileExists(self::$dir.'/uploads/notes-2');
    }

    public function testUploadKeepsExtensions(): void {
        $this->assertSame('archive.tar.gz', self::put('archive.tar.gz'));
        $this->assertSame('archive-2.tar.gz', self::put('archive.tar.gz'));
        $this->assertSame('photo.jpg', self::put('photo.jpg'));
        $this->assertSame('photo-2.jpg', self::put('photo.jpg'));
    }

    public function testUniqueFilename(): void {
        foreach (['notes', 'photo.jpg', 'archive.tar.gz'] as $name)
            touch(self::$dir.'/uploads/'.$name);

        $this->assertSame('notes-2', unique_filename('notes'));
        $this->assertSame('photo-2.jpg', unique_filename('photo.jpg'));
        $this->assertSame('archive-2.tar.gz', unique_filename('archive.tar.gz'));
        $this->assertSame('fresh.txt', unique_filename('fresh.txt'));
    }
}
