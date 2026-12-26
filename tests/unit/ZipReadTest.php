<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\CraftedZip;
use Chyrp\Tests\UnitTestCase;

/**
 * Zip::read() returns only the named files at the top of a zip file, in
 * memory, and refuses archives it can't read safely with a plain message
 * (#845). It works without PHP's zip extension.
 */
final class ZipReadTest extends UnitTestCase {
    private const NAMES = ['groups.yaml', 'users.yaml', 'posts.atom', 'pages.atom'];

    public static function setUpBeforeClass(): void {
        parent::setUpBeforeClass();
        self::load('class/Zip.php');
    }

    private static function refusal(string $zip, int $limit = 1048576): string {
        try {
            \Zip::read($zip, self::NAMES, $limit);
        } catch (\RuntimeException $e) {
            return $e->getMessage();
        }
        self::fail('The zip file was read.');
    }

    public function testItReadsWhatTheWriterWrites(): void {
        $posts = '<feed>'.str_repeat('<entry>post</entry>', 500).'</feed>';
        $writer = new \Zip();
        $writer->add('posts.atom', $posts);
        $writer->add('groups.yaml', "groups: {}\n");
        $writer->add('notes.txt', 'Not asked for.');

        $files = \Zip::read($writer->contents(), self::NAMES, 1048576);

        $this->assertSame(['posts.atom', 'groups.yaml'], array_keys($files));
        $this->assertSame($posts, $files['posts.atom']);
        $this->assertSame("groups: {}\n", $files['groups.yaml']);
    }

    public function testOnlyTheNamedFilesAtTheTopAreRead(): void {
        $zip = CraftedZip::build([['name' => '../posts.atom', 'content' => 'up'],
                          ['name' => '/users.yaml', 'content' => 'root'],
                          ['name' => 'export/groups.yaml', 'content' => 'folder'],
                          ['name' => 'POSTS.ATOM', 'content' => 'case'],
                          ['name' => '..\\users.yaml', 'content' => 'backslash'],
                          ['name' => 'pages.atom', 'content' => 'the page']]);

        $this->assertSame(['pages.atom' => 'the page'], \Zip::read($zip, self::NAMES, 1048576));
    }

    public function testSymbolicLinksAreSkipped(): void {
        $zip = CraftedZip::build([['name' => 'posts.atom', 'content' => '/etc/passwd', 'attributes' => 0120777 << 16]]);

        $this->assertSame([], \Zip::read($zip, self::NAMES, 1048576));
    }

    public function testAnEntryLargerThanTheLimitIsRefusedBeforeItIsRead(): void {
        $zip = CraftedZip::build([['name' => 'posts.atom', 'content' => 'small', 'length' => 0xFFFFFFF0]]);

        $this->assertSame('posts.atom in the .zip file is too large to import.', self::refusal($zip));
    }

    public function testAnEntryThatInflatesBeyondItsSizeIsRefused(): void {
        $zip = CraftedZip::build([['name' => 'posts.atom', 'content' => str_repeat("\0", 4 * 1048576), 'deflate' => true, 'length' => 1000]]);

        $this->assertStringContainsString('damaged', self::refusal($zip, 64 * 1048576));
    }

    public function testEncryptedEntriesAreRefused(): void {
        $zip = CraftedZip::build([['name' => 'notes.txt', 'content' => 'secret', 'flags' => 1]]);

        $this->assertStringContainsString('encrypted', self::refusal($zip));
    }

    public function testZip64IsRefused(): void {
        $zip = CraftedZip::build([['name' => 'posts.atom', 'content' => 'x']], ['total' => 0xFFFF]);

        $this->assertStringContainsString('Zip64', self::refusal($zip));
    }

    public function testTooManyEntriesAreRefused(): void {
        $entries = [];
        for ($i = 0; $i <= \Zip::MAX_ENTRIES; $i++)
            $entries[] = ['name' => "file-$i.txt", 'content' => ''];

        $this->assertSame('The .zip file holds more than '.\Zip::MAX_ENTRIES.' files.', self::refusal(CraftedZip::build($entries)));
    }

    public function testDamagedFilesAreRefused(): void {
        $writer = new \Zip();
        $writer->add('posts.atom', 'content');
        $good = $writer->contents();

        foreach (['not a zip'   => 'Just some text.',
                  'empty'       => '',
                  'cut short'   => substr($good, 0, -10),
                  'wrong CRC'   => CraftedZip::build([['name' => 'posts.atom', 'content' => 'x', 'crc' => 1]]),
                  'twice'       => CraftedZip::build([['name' => 'posts.atom', 'content' => 'a'], ['name' => 'posts.atom', 'content' => 'b']]),
                  'wrong size'  => CraftedZip::build([['name' => 'posts.atom', 'content' => 'abc', 'length' => 2]])] as $case => $zip)
            $this->assertStringContainsString('damaged', self::refusal($zip), $case);
    }

    public function testItNeedsNoZipExtension(): void {
        $this->assertStringNotContainsString('ZipArchive', file_get_contents(self::ROOT.'/includes/class/Zip.php'));

        $zip = CraftedZip::build([['name' => 'posts.atom', 'content' => 'stored']]);
        $code = 'function __($s) { return $s; } function _f($s, $a) { return vsprintf($s, $a); }'
               .'require '.var_export(realpath(self::ROOT.'/includes/class/Zip.php'), true).';'
               .'echo json_encode(array(class_exists("ZipArchive", false), Zip::read(base64_decode('.var_export(base64_encode($zip), true).'), array("posts.atom"), 1024)));';
        [$archive, $files] = json_decode((string) shell_exec(escapeshellarg(PHP_BINARY).' -n -r '.escapeshellarg($code)), true);

        $this->assertSame(['posts.atom' => 'stored'], $files);
        if ($archive)
            $this->markTestSkipped('This PHP has the zip extension built in; Zip.php was only checked not to use it.');
    }
}
