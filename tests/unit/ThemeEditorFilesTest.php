<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** The Theme Editor's list of the theme's files: what's in it, in which order, and how it's written. */
#[RunTestsInSeparateProcesses]
final class ThemeEditorFilesTest extends UnitTestCase {
    private string $root;

    protected function setUp(): void {
        self::load('class/Modules.php');
        self::load('../modules/theme_editor/theme_editor.php');

        $this->root = sys_get_temp_dir().'/chyrp-files-'.bin2hex(random_bytes(6));
        mkdir($this->root.'/theme', 0777, true);
        define('THEME_DIR', $this->root.'/theme');
    }

    protected function tearDown(): void {
        exec('chmod -R u+rwx '.escapeshellarg($this->root).' && rm -rf '.escapeshellarg($this->root));
    }

    private function add(string ...$files): void {
        foreach ($files as $file) {
            if (!is_dir(dirname(THEME_DIR.'/'.$file)))
                mkdir(dirname(THEME_DIR.'/'.$file), 0777, true);

            $this->assertNotFalse(file_put_contents(THEME_DIR.'/'.$file, 'x'));
        }
    }

    private function html(string $current = ''): string {
        return (new \ReflectionMethod(\ThemeEditor::class, 'files'))->invoke(null, $current);
    }

    private function page(string $current = ''): \Dom\HTMLDocument {
        return \Dom\HTMLDocument::createFromString('<!DOCTYPE html><meta charset="utf-8"><title>Files</title>'.$this->html($current));
    }

    /** The list as an array: a file is its name, a folder is its name => its own list. */
    private function tree(?\Dom\Element $list = null): array {
        $list ??= $this->page()->querySelector('body > ul');
        $tree = array();

        foreach ($list->children ?? array() as $item) {
            $this->assertSame('LI', $item->tagName);
            $this->assertSame(1, $item->childElementCount);

            if ($item->firstElementChild->tagName === 'DETAILS')
                $tree[$item->querySelector('summary')->textContent] = $this->tree($item->querySelector('ul'));
            else
                $tree[] = $item->querySelector('a')->textContent;
        }

        return $tree;
    }

    /** @return string[] The "file" in each link, as the editor gets it. */
    private function links(): array {
        $links = array();
        foreach ($this->page()->querySelectorAll('a') as $link) {
            parse_str(substr($link->getAttribute('href'), 1), $query);
            $this->assertSame(array('action', 'file'), array_keys($query));
            $this->assertSame('theme_editor', $query['action']);
            $links[] = $query['file'];
        }

        return $links;
    }

    public function testFoldersComeFirstInNaturalOrder(): void {
        $this->add('file10.css', 'File9.css', 'a.css', '0/0.css', '10-x/a.css', '9-x/a.css',
                   'pages/a.twig', 'Layouts/a.twig', 'inner/z.twig', 'inner/deep/B.twig', 'inner/deep/a.twig');

        $this->assertSame(array('0' => array('0.css'),
                                '9-x' => array('a.css'),
                                '10-x' => array('a.css'),
                                'inner' => array('deep' => array('a.twig', 'B.twig'), 'z.twig'),
                                'Layouts' => array('a.twig'),
                                'pages' => array('a.twig'),
                                'a.css', 'File9.css', 'file10.css'), $this->tree());
    }

    public function testTheHtml(): void {
        $this->add('content/post.twig', 'info.yaml');

        $this->assertSame('<ul><li><details><summary>content</summary><ul>'.
                          '<li><a href="?action=theme_editor&amp;file=/content/post.twig">post.twig</a></li></ul></details></li>'.
                          '<li><a href="?action=theme_editor&amp;file=/info.yaml">info.yaml</a></li></ul>', $this->html());
    }

    public function testOnlyTypesThatCanBeEditedAreListed(): void {
        $this->add('a.css', 'b.js', 'c.php', 'd.pot', 'e.twig', 'f.yaml',
                   'g.png', 'h.CSS', 'i.css.bak', 'css', 'j.', 'images/k.png', 'images/deep/l.gif', 'fonts/m.css/n.woff');
        mkdir(THEME_DIR.'/empty');

        $this->assertSame(array('a.css', 'b.js', 'c.php', 'd.pot', 'e.twig', 'f.yaml'), $this->tree());
    }

    public function testHiddenFilesAreListed(): void {
        $this->add('.hidden/h.php', '.css', 'a.css');
        $this->assertSame(array('.hidden' => array('h.php'), '.css', 'a.css'), $this->tree());
    }

    public function testAThemeWithoutFilesHasNoList(): void {
        $this->assertSame('', $this->html());
        $this->add('images/a.png');
        $this->assertSame('', $this->html());
    }

    public function testOddNamesAreShownAndLinkedAsTheyAre(): void {
        $names = array('"q" \'s\'.css', '&amp;.css', '<b onclick="x">.css', '100%2F.css', 'a&file=b.css',
                       'a+b c#d?.css', 'a\\b.css', '${ site.url }.css', "new\nline.css", 'é 日本 🎉.css');
        foreach ($names as $name)
            $this->add($name, "in $name/$name");

        $shown = array();
        foreach ($this->page()->querySelectorAll('a, summary') as $entry) {
            $this->assertSame(0, $entry->childElementCount);
            $shown[] = $entry->textContent;
        }
        $expected = array_merge($names, $names, array_map(fn($name) => "in $name", $names));
        $this->assertEqualsCanonicalizing($expected, $shown);

        $links = array_merge(array_map(fn($name) => "/$name", $names), array_map(fn($name) => "/in $name/$name", $names));
        $this->assertEqualsCanonicalizing($links, $this->links());
    }

    public function testANameThatIsNotUtf8IsLinked(): void {
        if (!@file_put_contents(THEME_DIR."/caf\xE9.css", 'x'))
            $this->markTestSkipped('This system refuses file names that are not UTF-8.');

        $this->add("d\xE9/a.css");
        $this->assertSame(array("d\u{FFFD}" => array('a.css'), "caf\u{FFFD}.css"), $this->tree());
        $this->assertSame(array("/d\xE9/a.css", "/caf\xE9.css"), $this->links());
    }

    public function testLinksInsideTheThemeAreFollowed(): void {
        $this->add('real/a.css', 'real/note.txt');
        symlink('real', THEME_DIR.'/folder');
        symlink(THEME_DIR.'/real/a.css', THEME_DIR.'/file.css');
        symlink('real/a.css', THEME_DIR.'/css.txt');
        symlink('real/note.txt', THEME_DIR.'/note.css');

        $this->assertSame(array('folder' => array('a.css'), 'real' => array('a.css'), 'css.txt', 'file.css'), $this->tree());
    }

    public function testLinksOutOfTheThemeAndBrokenLinksAreLeftOut(): void {
        $this->add('a.css', '../theme-2/b.css');
        symlink('../theme-2', THEME_DIR.'/folder');
        symlink('../theme-2/b.css', THEME_DIR.'/file.css');
        symlink('..', THEME_DIR.'/up');
        symlink('missing.css', THEME_DIR.'/broken.css');
        symlink('self.css', THEME_DIR.'/self.css');

        $this->assertSame(array('a.css'), $this->tree());
    }

    public function testLinksThatGoRoundInCirclesAreLeftOut(): void {
        $this->add('one/a.css', 'two/deep/b.css');
        symlink('.', THEME_DIR.'/self');
        symlink('../..', THEME_DIR.'/two/deep/top');
        symlink('../two', THEME_DIR.'/one/other');
        symlink('../one', THEME_DIR.'/two/other');

        $this->assertSame(array('one' => array('other' => array('deep' => array('b.css')), 'a.css'),
                                'two' => array('deep' => array('b.css'), 'other' => array('a.css'))), $this->tree());
    }

    public function testAThemeFolderThatIsALinkIsListed(): void {
        $this->add('content/a.twig');
        rename(THEME_DIR, $this->root.'/elsewhere');
        symlink('elsewhere', THEME_DIR);
        clearstatcache(true);

        $this->assertSame(array('content' => array('a.twig')), $this->tree());
    }

    public function testFoldersThatCannotBeReadAreSkippedWithoutAWarning(): void {
        $this->add('closed/a.css', 'list-only/b.css', 'c.css');
        chmod(THEME_DIR.'/closed', 0);
        chmod(THEME_DIR.'/list-only', 0400);
        clearstatcache(true);
        if (is_readable(THEME_DIR.'/closed'))
            $this->markTestSkipped('This user can read every folder.');

        $warnings = array();
        set_error_handler(function ($errno, $errstr) use (&$warnings) {
            if (error_reporting() & $errno)
                $warnings[] = $errstr;

            return true;
        });

        try {
            $this->assertSame(array('c.css'), $this->tree());
        } finally {
            restore_error_handler();
        }

        $this->assertSame(array(), $warnings);
    }

    public function testTheOpenFileIsMarkedAndItsFoldersAreOpen(): void {
        $this->add('a/b/post.twig', 'a/c/post.twig', 'a/post.twig', 'a/b-2/post.twig', 'post.twig');

        $page = $this->page('/a/b/post.twig');
        $marked = $page->querySelectorAll('.active, [aria-current]');
        $this->assertCount(1, $marked);
        $this->assertSame('?action=theme_editor&file=/a/b/post.twig', $marked[0]->getAttribute('href'));
        $this->assertSame('active', $marked[0]->getAttribute('class'));
        $this->assertSame('page', $marked[0]->getAttribute('aria-current'));

        $open = array();
        foreach ($page->querySelectorAll('details[open] > summary') as $folder)
            $open[] = $folder->textContent;

        $this->assertSame(array('a', 'b'), $open);
        $this->assertCount(0, $this->page('/post.twig')->querySelectorAll('[open]'));
        $this->assertCount(0, $this->page()->querySelectorAll('[open], .active, [aria-current]'));
    }

    public function testTheFileInTheAddressIsMarked(): void {
        $this->add('info.yaml', 'content/a b.twig', 'note.txt');

        foreach (array('content/a b.twig' => 'a b.twig', '/content/a b.twig' => 'a b.twig', 'info.yaml' => 'info.yaml',
                       'note.txt' => null, 'missing.css' => null, '../theme/info.yaml' => null) as $file => $marked) {
            $_GET['file'] = $file;
            $editor = \ThemeEditor::admin_context_theme_editor(array())['editor'];
            $this->assertSame($marked, preg_match('~aria-current="page">([^<]*)<~', $editor['list_all'], $match) ? $match[1] : null);
            $this->assertSame($marked === 'a b.twig', str_contains($editor['list_all'], '<details open>'));
        }

        unset($_GET['file']);
        $this->assertStringContainsString('aria-current="page">info.yaml<', \ThemeEditor::admin_context_theme_editor(array())['editor']['list_all']);
    }

    public function testEveryListedFileCanBeOpened(): void {
        $this->add('a.css', 'b/c d.php', '.e/f.js', 'g.txt', '%41.css');
        symlink('a.css', THEME_DIR.'/h.txt');
        $path = new \ReflectionMethod(\ThemeEditor::class, 'path');

        $links = $this->links();
        $this->assertCount(5, $links);
        foreach ($links as $link)
            $this->assertSame(realpath(THEME_DIR.$link), $path->invoke(null, $link));
    }

    public function testTheThemesNameInThePathOfTheSite(): void {
        $this->add('theme/a.css', 'theme/theme/b.css');

        $this->assertSame(array('/theme/theme/b.css', '/theme/a.css'), $this->links());
    }
}
