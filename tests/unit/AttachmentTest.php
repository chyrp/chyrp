<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The Attachments module: the model on an in-memory SQLite database, the
 * settings, and the rules that keep stored paths, thumbnails and deletion
 * inside the uploads directory. Each test runs in its own process with its
 * own stand-ins (attachment_stubs.php), set up in setUp() so that they never
 * load into the process that runs the other tests.
 */
#[RunTestsInSeparateProcesses]
#[RequiresPhpExtension('pdo_sqlite')]
final class AttachmentTest extends UnitTestCase {
    private static string $dir;

    protected function setUp(): void {
        self::$dir = sys_get_temp_dir().'/chyrp-attachments-'.bin2hex(random_bytes(4));
        mkdir(self::$dir.'/uploads/attachments', 0777, true);
        define('MAIN_DIR', self::$dir);

        $level = error_reporting(E_ALL & ~E_DEPRECATED);
        self::load('class/Model.php');
        require_once __DIR__.'/../src/attachment_stubs.php';
        self::load('class/SQL.php');
        require_once self::ROOT.'/modules/attachments/attachments.php';
        error_reporting($level);

        \SQL::current()->connect();
        \SQL::current()->query('CREATE TABLE permissions (id VARCHAR(100), name VARCHAR(100), group_id INTEGER)');
        foreach ([[1, 'change_settings'], [2, 'view_site']] as [$group, $permission])
            \SQL::current()->insert('permissions', ['id' => $permission, 'name' => $permission, 'group_id' => $group]);
        \Attachments::__install();
        (new \Attachments)->__init();
    }

    protected function tearDown(): void {
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::$dir, \FilesystemIterator::SKIP_DOTS),
                                                \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($files as $file)
            if ($file->isDir() && !$file->isLink())
                rmdir($file->getPathname());
            else
                unlink($file->getPathname());
        rmdir(self::$dir);
    }

    private static function upload(string $path, string $content = 'data'): string {
        $file = self::$dir.'/uploads/'.$path;
        file_put_contents($file, $content);
        return $file;
    }

    private static function row(string $path, string $entity_type = 'attachmentowner', int $entity_id = 1): int {
        $sql = \SQL::current();
        $sql->insert('attachments', ['filename' => basename($path), 'path' => $path,
                                     'entity_type' => $entity_type, 'entity_id' => $entity_id]);
        return (int) $sql->latest('attachments');
    }

    public function testInstallSetsTheDefaultSettings(): void {
        $config = \Config::current();
        $this->assertSame(['jpg', 'jpeg', 'png', 'gif', 'webp', 'pdf', 'txt', 'zip'], $config->attachment_extensions);
        $this->assertSame(10, $config->attachment_max_size);
        $this->assertSame(10 * 1048576, \Attachment::max_size());
    }

    public function testInitFillsInSettingsThatAreMissing(): void {
        $config = \Config::current();
        unset($config->attachment_extensions, $config->attachment_max_size);
        (new \Attachments)->__init();
        $this->assertSame(\Attachments::$defaults['attachment_extensions'], $config->attachment_extensions);

        $config->attachment_max_size = 3;
        (new \Attachments)->__init();
        $this->assertSame(3, $config->attachment_max_size);
    }

    public function testAddFindUpdateAndDelete(): void {
        $file = self::upload('attachments/notes.txt');
        $attachment = \Attachment::add('notes.txt', 'attachments/notes.txt', 'attachmentowner', 7);

        $this->assertFalse($attachment->no_results);
        $this->assertSame('attachments/notes.txt', $attachment->path);
        $this->assertSame('txt', $attachment->info['extension']);
        $this->assertSame('add_attachment', \Trigger::current()->calls[0][0]);
        $this->assertTrue(\Attachment::exists($attachment->id));

        $found = \Attachment::find(['where' => ['entity_type' => 'attachmentowner', 'entity_id' => 7]]);
        $this->assertCount(1, $found);
        $this->assertEquals($attachment->id, $found[0]->id);

        $attachment->update('Meeting notes.txt');
        $this->assertSame('Meeting notes.txt', (new \Attachment($attachment->id))->filename);

        \Attachment::delete($attachment->id);
        $this->assertFalse(\Attachment::exists($attachment->id));
        $this->assertFileDoesNotExist($file);
    }

    public function testDeleteCanKeepTheFile(): void {
        $file = self::upload('attachments/keep.txt');
        $id = self::row('attachments/keep.txt');

        \Attachment::delete($id, false);
        $this->assertFalse(\Attachment::exists($id));
        $this->assertFileExists($file);
    }

    public function testInstallLeavesAnExistingTableAlone(): void {
        $id = self::row('attachments/old.zip', 'version', 5);
        \Attachments::__install();
        $this->assertSame('attachments/old.zip', (new \Attachment($id))->path);
        $this->assertSame(1, \SQL::current()->count('attachments'));
    }

    public static function paths(): array {
        return [
            'file in uploads' =>        ['photo.jpg', true],
            'file in a folder' =>       ['attachments/photo.jpg', true],
            'parent directory' =>       ['../includes/config.yaml.php', false],
            'parent inside the path' => ['attachments/../../index.php', false],
            'absolute path' =>          ['/etc/passwd', false],
            'backslash' =>              ['attachments\\..\\..\\index.php', false],
            'null byte' =>              ["attachments/photo.jpg\0.php", false],
            'empty part' =>             ['attachments//photo.jpg', false],
            'trailing slash' =>         ['attachments/', false],
            'dotfile' =>                ['attachments/.htaccess', false],
            'stream wrapper' =>         ['phar://attachments/x.zip', false],
            'empty' =>                  ['', false],
            'not a string' =>           [['photo.jpg'], false],
        ];
    }

    #[DataProvider('paths')]
    public function testOnlyPathsInsideUploadsAreValid(mixed $path, bool $valid): void {
        $this->assertSame($valid, \Attachment::valid_path($path));
    }

    public function testFilesMustResolveInsideUploads(): void {
        $file = self::upload('attachments/real.txt');
        $outside = self::$dir.'/secret.txt';
        file_put_contents($outside, 'secret');
        symlink($outside, self::$dir.'/uploads/attachments/link.txt');

        $this->assertSame(realpath($file), \Attachment::file('attachments/real.txt'));
        $this->assertFalse(\Attachment::file('attachments/link.txt'), 'A link out of the uploads directory was followed.');
        $this->assertFalse(\Attachment::file('attachments/missing.txt'));
        $this->assertFalse(\Attachment::file('attachments'), 'A directory was accepted as a file.');
        $this->assertFalse(\Attachment::file('../secret.txt'));
    }

    public function testDeletingNeverRemovesFilesOutsideUploads(): void {
        $outside = self::$dir.'/secret.txt';
        file_put_contents($outside, 'secret');
        symlink($outside, self::$dir.'/uploads/attachments/link.txt');

        foreach (['../secret.txt', 'attachments/../../secret.txt', 'attachments/link.txt', $outside] as $path)
            \Attachment::delete(self::row($path));

        $this->assertFileExists($outside);
        $this->assertSame(0, \SQL::current()->count('attachments'));
    }

    public function testUninstallDeletesOnlyFilesInsideUploads(): void {
        $file = self::upload('attachments/inside.txt');
        $outside = self::$dir.'/secret.txt';
        file_put_contents($outside, 'secret');
        self::row('attachments/inside.txt');
        self::row('../secret.txt');

        \Attachments::__uninstall(true);
        $this->assertFileDoesNotExist($file);
        $this->assertFileExists($outside);
        $this->assertFalse(\SQL::current()->query("SELECT name FROM sqlite_master WHERE name = 'attachments'")->fetch());
        $this->assertFalse(isset(\Config::current()->attachment_extensions));
        $this->assertFalse(isset(\Config::current()->attachment_max_size));
    }

    public function testUninstallWithoutConfirmingKeepsTheAttachments(): void {
        $file = self::upload('attachments/inside.txt');
        $id = self::row('attachments/inside.txt');

        \Attachments::__uninstall(false);
        $this->assertFileExists($file);
        $this->assertTrue(\Attachment::exists($id));
    }

    public function testProblemsWithFilesToAttach(): void {
        self::upload('attachments/ok.zip', str_repeat('x', 2048));
        self::upload('attachments/report.docx');
        self::upload('attachments/script.php');
        self::upload(str_repeat('a', 97).'.txt');

        $this->assertFalse(\Attachment::problem('attachments/ok.zip'));
        $this->assertStringContainsString('type', \Attachment::problem('attachments/report.docx'));
        $this->assertStringContainsString('type', \Attachment::problem('attachments/script.php'));
        $this->assertStringContainsString('uploads directory', \Attachment::problem('attachments/missing.zip'));
        $this->assertStringContainsString('uploads directory', \Attachment::problem('../index.php'));
        $this->assertStringContainsString('uploads directory', \Attachment::problem(str_repeat('a', 97).'.txt'),
                                          'A path longer than the column was accepted.');

        \Config::current()->attachment_max_size = 0.001;
        $this->assertStringContainsString('0.001 MB', \Attachment::problem('attachments/ok.zip'));

        \Config::current()->attachment_extensions = ['docx'];
        $this->assertFalse(\Attachment::problem('attachments/report.docx'));
    }

    public function testRefusedUploadsAreDeleted(): void {
        $kept = self::upload('attachments/kept.html');
        $html = self::upload('attachments/x.html');
        $large = self::upload('attachments/large.zip', str_repeat('x', 2048));
        $fine = self::upload('attachments/fine.zip');
        $outside = self::$dir.'/secret.html';
        file_put_contents($outside, 'secret');
        \Config::current()->attachment_max_size = 0.001;

        $this->assertNotFalse(\Attachment::check('attachments/kept.html'));
        $this->assertFileExists($kept, 'A file that wasn\'t just uploaded was deleted.');

        $this->assertNotFalse(\Attachment::check('attachments/x.html', true));
        $this->assertFileDoesNotExist($html, 'An uploaded file of a type that isn\'t allowed was left in uploads.');
        $this->assertNotFalse(\Attachment::check('attachments/large.zip', true));
        $this->assertFileDoesNotExist($large, 'An uploaded file that is too large was left in uploads.');
        $this->assertNotFalse(\Attachment::check('../secret.html', true));
        $this->assertFileExists($outside);

        $this->assertFalse(\Attachment::check('attachments/fine.zip', true));
        $this->assertFileExists($fine);
    }

    public function testExtensionsSettingIsParsed(): void {
        $this->assertSame(['zip', 'png', 'pdf', 'gz'], \Attachment::parse_extensions('zip, .PNG pdf php phtml, tar.gz  gz,,zip;x'));
        $this->assertSame([], \Attachment::parse_extensions(['zip']));

        \Config::current()->attachment_extensions = ['ZIP', 'php', 7];
        $this->assertSame(['zip'], \Attachment::extensions());
    }

    public function testThumbnailsOnlyForImagesInUploads(): void {
        self::upload('attachments/a b&c.png');
        $image = new \Attachment(self::row('attachments/a b&c.png'));
        $text = new \Attachment(self::row('attachments/notes.txt'));
        $outside = new \Attachment(self::row('../themes/x.png'));

        ob_start();
        $image->thumbnail(30, '40"><script>');
        $text->thumbnail();
        $outside->thumbnail();
        $html = ob_get_clean();

        $this->assertSame('<img src="https://example.test/chyrp/includes/thumb.php?file=..%2Fuploads%2Fattachments%2Fa%20b%26c.png&amp;max_width=30&amp;max_height=40" class="thumbnail" alt="attachment" />', $html);
    }

    public function testDeletableFollowsTheEntity(): void {
        \AttachmentOwner::$ids = [1];
        $this->assertTrue((new \Attachment(self::row('attachments/a.txt', 'attachmentowner', 1)))->deletable());
        $this->assertFalse((new \Attachment(self::row('attachments/b.txt', 'attachmentowner', 2)))->deletable(), 'An attachment of a missing entity was deletable.');

        foreach (['stdClass', 'no_such_model', '../x', ''] as $type)
            $this->assertFalse((new \Attachment(self::row('attachments/c.txt', $type, 1)))->deletable(), "An attachment of \"$type\" was deletable.");

        \AttachmentOwner::$editable = false;
        $this->assertFalse((new \Attachment(self::row('attachments/d.txt', 'attachmentowner', 1)))->deletable());
    }

    public function testDeleteLinkAsksForConfirmation(): void {
        \AttachmentOwner::$ids = [1];
        $_SERVER['HTTP_HOST'] = 'example.test';
        $_SERVER['REQUEST_URI'] = '/blog/forum/"topic"/';
        $_SERVER['SERVER_PORT'] = 443;
        $_SERVER['HTTPS'] = 'on';
        $id = self::row('attachments/a.txt');

        ob_start();
        (new \Attachment($id))->delete_link('Remove');
        (new \Attachment(self::row('attachments/b.txt', 'attachmentowner', 2)))->delete_link();
        $html = ob_get_clean();

        $this->assertSame('<a href="https://example.test/chyrp/admin/?action=delete_attachment&amp;id='.$id.
                          '&amp;redirect_to=https%3A%2F%2Fexample.test%2Fblog%2Fforum%2F%22topic%22%2F" title="Delete"'.
                          ' class="attachment_delete_link delete_link" id="attachment_delete_'.$id.'">Remove</a>', $html);
    }

    public static function destinations(): array {
        return [
            'the blog' =>              ['https://example.test/blog/forum/topic/', true],
            'the admin' =>             ['https://example.test/chyrp/admin/?action=edit', true],
            'another site' =>          ['https://evil.example/', false],
            'a lookalike host' =>      ['https://example.test.evil.example/blog/', false],
            'a lookalike path' =>      ['https://example.test/blogger/', false],
            'credentials' =>           ['https://example.test/blog@evil.example/', false],
            'protocol-relative' =>     ['//evil.example/', false],
            'not a string' =>          [['https://example.test/blog/'], false],
            'nothing' =>               [null, false],
        ];
    }

    #[DataProvider('destinations')]
    public function testRedirectsStayOnTheSite(mixed $url, bool $kept): void {
        $this->assertSame($kept ? $url : '/', \Attachments::destination($url));
    }

    public function testInstallCreatesTheManagePermissionForAdministrators(): void {
        $groups = fn() => array_map('intval', array_column(\SQL::current()->select('permissions', 'group_id', ['id' => 'manage_attachments'],
                                                                                    'group_id')->fetchAll(), 'group_id'));
        $this->assertSame([0, 1], $groups(), "Manage Attachments wasn't created, or not only for the group that can change settings.");

        \Attachments::__install();
        $this->assertSame([0, 1], $groups(), 'Installing again added the permission twice.');

        \Attachments::__uninstall(false);
        $this->assertSame([0, 1], $groups(), 'Keeping the data removed the permission.');

        \Attachments::__uninstall(true);
        $this->assertSame([], $groups(), "Deleting the data didn't remove the permission.");
    }

    public function testManagersCanDeleteAttachmentsOfMissingEntities(): void {
        $attachment = new \Attachment(self::row('attachments/orphan.txt', 'attachmentowner', 404));
        $this->assertFalse($attachment->deletable());

        \Group::$permissions = ['manage_attachments'];
        $this->assertTrue($attachment->deletable());
    }

    public function testEntityTypeAndLink(): void {
        \AttachmentOwner::$ids = [1];
        $this->assertSame('Attachmentowner', (new \Attachment(self::row('a.txt')))->entity_type_name());
        $this->assertSame('Attachmentowner #1', (new \Attachment(self::row('a.txt')))->entity_link());
        $this->assertSame('Attachmentowner #2 <span class="sub">(missing)</span>', (new \Attachment(self::row('a.txt', 'attachmentowner', 2)))->entity_link());
        $this->assertSame('No such model #3', (new \Attachment(self::row('a.txt', 'no_such_model', 3)))->entity_link());
        $this->assertSame('No such model', (new \Attachment(self::row('a.txt', 'no_such_model', 3)))->entity_type_name());
    }

    public function testDeletionsAreFollowedOnlyWithTheSettingOn(): void {
        self::row('attachments/a.txt');
        \Trigger::current()->priorities = [];

        (new \Attachments)->__init();
        $this->assertSame([], \Trigger::current()->priorities, 'Deletions were followed with the setting off.');

        \Config::current()->attachment_delete_with_entity = true;
        (new \Attachments)->__init();
        $this->assertSame(['delete_attachmentowner'], array_keys(\Trigger::current()->priorities));
        $this->assertSame('Attachments::entity_deleted', \Trigger::current()->priorities['delete_attachmentowner'][0]['function']);
    }

    public function testDeletingAnEntityDeletesItsAttachments(): void {
        $mine = self::upload('attachments/mine.txt');
        $other = self::upload('attachments/other.txt');
        self::row('attachments/mine.txt', 'attachmentowner', 1);
        self::row('attachments/other.txt', 'attachmentowner', 2);
        \AttachmentOwner::$ids = [1, 2];

        $owner = new \AttachmentOwner(1);
        $owner->id = 1;
        \Attachments::entity_deleted($owner);

        $this->assertFileDoesNotExist($mine);
        $this->assertFileExists($other, "Another entity's attachment was deleted.");
        $this->assertSame(1, \SQL::current()->count('attachments'));
    }

    public function testDeletingAnAttachmentKeepsAFileAnotherOneUses(): void {
        $file = self::upload('attachments/shared.txt');
        $first = self::row('attachments/shared.txt', 'attachmentowner', 1);
        $second = self::row('attachments/shared.txt', 'attachmentowner', 2);

        \Attachment::delete($first);
        $this->assertFalse(\Attachment::exists($first));
        $this->assertFileExists($file, 'A file another attachment uses was deleted.');

        \Attachment::delete($second);
        $this->assertFalse(\Attachment::exists($second));
        $this->assertFileDoesNotExist($file, "The last attachment's file was kept.");
    }

    public function testDeletingAnEntityKeepsAFileAnotherEntityUses(): void {
        $file = self::upload('attachments/both.txt');
        self::row('attachments/both.txt', 'attachmentowner', 1);
        self::row('attachments/both.txt', 'attachmentowner', 2);
        \AttachmentOwner::$ids = [1, 2];

        $owner = new \AttachmentOwner(1);
        $owner->id = 1;
        \Attachments::entity_deleted($owner);

        $this->assertFileExists($file, "A file another entity's attachment uses was deleted.");
        $this->assertSame(1, \SQL::current()->count('attachments'));
    }
}
