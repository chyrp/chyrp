<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;

/** store_file() writes a file in one step: other requests see the whole file or none. */
final class StoreFileTest extends UnitTestCase {
    private string $folder;

    protected function setUp(): void {
        parent::setUp();
        $this->folder = sys_get_temp_dir().'/chyrp-store-'.bin2hex(random_bytes(4));
        mkdir($this->folder);
    }

    protected function tearDown(): void {
        array_map('unlink', glob($this->folder.'/*'));
        rmdir($this->folder);
        parent::tearDown();
    }

    private function files(): array {
        return array_map('basename', glob($this->folder.'/*'));
    }

    public function testTheFileAppearsWhenItIsComplete(): void {
        $path = $this->folder.'/thumb_a.png';
        $stored = store_file($path, function(string $file) use ($path) {
            file_put_contents($file, 'half');
            $this->assertFileDoesNotExist($path);
            $this->assertStringStartsNotWith('thumb_', basename($file));
            return (bool) file_put_contents($file, ' and half', FILE_APPEND);
        });

        $this->assertTrue($stored);
        $this->assertSame('half and half', file_get_contents($path));
        $this->assertSame(['thumb_a.png'], $this->files());
    }

    public function testAnOlderFileStaysUntilTheNewOneIsComplete(): void {
        $path = $this->folder.'/thumb_a.png';
        file_put_contents($path, 'old');
        $this->assertTrue(store_file($path, function(string $file) use ($path) {
            $this->assertSame('old', file_get_contents($path));
            return (bool) file_put_contents($file, 'new');
        }));
        $this->assertSame('new', file_get_contents($path));
        $this->assertSame(['thumb_a.png'], $this->files());
    }

    public function testNothingIsLeftBehindIfItCannotBeWritten(): void {
        $path = $this->folder.'/thumb_a.png';
        $this->assertFalse(store_file($path, function(string $file) {
            file_put_contents($file, 'half');
            return false;
        }));
        $this->assertSame([], $this->files());
        $this->assertFalse(store_file($this->folder.'/missing/thumb_a.png', fn(string $file) => (bool) file_put_contents($file, 'x')));
    }
}
