<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;

/** delete_dir() removes a folder with everything in it, without following links. */
final class DeleteDirTest extends UnitTestCase {
    public function testFolderIsDeletedAndLinkTargetsAreKept(): void {
        $root = sys_get_temp_dir().'/chyrp-delete-'.bin2hex(random_bytes(6));
        mkdir($root.'/doomed/sub', 0777, true);
        mkdir($root.'/kept');
        foreach (['doomed/a.php', 'doomed/0', 'doomed/.htaccess', 'doomed/sub/b.txt', 'kept/important'] as $file)
            file_put_contents($root.'/'.$file, 'x');
        symlink($root.'/kept', $root.'/doomed/link');

        try {
            $this->assertTrue(delete_dir($root.'/doomed'));
            $this->assertFileDoesNotExist($root.'/doomed');
            $this->assertFileExists($root.'/kept/important', 'A linked folder was emptied.');
        } finally {
            exec('rm -rf '.escapeshellarg($root));
        }
    }
}
