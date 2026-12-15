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

    public function testTrailingSlashIsAccepted(): void {
        $root = sys_get_temp_dir().'/chyrp-delete-'.bin2hex(random_bytes(6));
        mkdir($root.'/sub', 0777, true);
        file_put_contents($root.'/sub/c.txt', 'x');

        try {
            $this->assertTrue(delete_dir($root.'/'));
            $this->assertFileDoesNotExist($root);
        } finally {
            exec('rm -rf '.escapeshellarg($root));
        }
    }

    public function testMissingFolderIsReportedWithoutWarning(): void {
        $warnings = array();
        set_error_handler(function ($errno, $errstr) use (&$warnings) {
            $warnings[] = $errstr;
            return true;
        });

        try {
            $this->assertFalse(delete_dir(sys_get_temp_dir().'/chyrp-missing-'.bin2hex(random_bytes(6))));
        } finally {
            restore_error_handler();
        }

        $this->assertSame(array(), $warnings);
    }
}
