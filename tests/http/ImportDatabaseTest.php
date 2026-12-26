<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/**
 * Importing from Movable Type and Textpattern, which are read from a MySQL database. The test makes their tables
 * in the site's own database and drops them afterwards, so it needs a site on MySQL or MariaDB that runs from this folder.
 */
final class ImportDatabaseTest extends TestCase {
    private const TABLES = [
        'mt_author' => 'author_id INT, author_name TEXT, author_nickname TEXT, author_url TEXT, author_email TEXT, author_password TEXT, author_can_create_blog INT, author_created_on DATETIME',
        'mt_entry' => 'entry_id INT, entry_title TEXT, entry_text TEXT, entry_text_more TEXT, entry_basename TEXT, entry_class TEXT, entry_author_id INT, entry_status INT, entry_created_on DATETIME, entry_modified_on DATETIME',
        'mt_comment' => 'comment_id INT, comment_entry_id INT',
        'mt_objecttag' => 'objecttag_object_id INT, objecttag_tag_id INT',
        'mt_placement' => 'placement_entry_id INT, placement_category_id INT',
        'chyrp_test_textpattern' => 'ID INT, Title TEXT, Body TEXT, Status INT, Posted DATETIME, url_title TEXT, Keywords TEXT, Category1 TEXT, Category2 TEXT',
        'chyrp_test_txp_discuss' => 'discussid INT, parentid INT',
    ];

    private ?\mysqli $db = null;
    private array $source = [];

    protected function setUp(): void {
        $config = (string) @file_get_contents(dirname(__DIR__, 2).'/includes/config.yaml.php');
        foreach (['adapter', 'host', 'username', 'password', 'database'] as $setting)
            $this->source[$setting] = preg_match("~^  $setting: *[\"']?(.*?)[\"']?\$~m", $config, $match) ? $match[1] : '';

        if ($this->source['adapter'] !== 'mysql' or str_contains($this->source['host'], ':'))
            $this->markTestSkipped('This test needs a site on MySQL or MariaDB, at the standard port, that runs from this folder.');

        $db = new \mysqli($this->source['host'], $this->source['username'], $this->source['password'], $this->source['database']);
        foreach (array_keys(self::TABLES) as $table)
            if ($db->query("SHOW TABLES LIKE '$table'")->num_rows)
                $this->markTestSkipped("The database already has a table $table.");

        $this->db = $db;
        foreach (self::TABLES as $table => $columns)
            $db->query("CREATE TABLE $table ($columns) DEFAULT CHARSET=utf8mb4");
    }

    protected function tearDown(): void {
        foreach ($this->db ? array_keys(self::TABLES) : [] as $table)
            $this->db->query("DROP TABLE $table");
    }

    private function import(string $from): void {
        $response = $this->admin()->post("/admin/?action=import_$from", ['hash' => $this->hash(), 'media_url' => '', 'prefix' => 'chyrp_test_'] + $this->source);
        $this->assertSame([], $response->phpErrors());
        $this->assertSame(302, $response->status, "Importing from $from didn't finish: ".substr(strip_tags($response->body), 0, 500));
    }

    /** @param array<string, bool> $expected Whether guests may see it, by the text in it. */
    private function assertVisibleToGuests(array $expected, string $path): void {
        foreach ($expected as $token => $visible)
            $this->assertSame($visible, str_contains($this->guest()->get("$path&url=chyrp-test-$token")->body, "Imported body $token"), "What guests see of $token.");
    }

    public function testMovableTypeKeepsHiddenEntriesAndPagesHidden(): void {
        $expected = $ids = [];
        foreach (['entry' => [1 => false, 2 => true, 3 => false, 4 => false, 5 => false, 6 => false], 'page' => [1 => false, 2 => true, 6 => false]] as $class => $statuses)
            foreach ($statuses as $status => $visible) {
                $title = self::marker("Movable Type $class $status");
                $token = self::token($title);
                $this->db->execute_query('INSERT INTO mt_entry VALUES (?, ?, ?, NULL, ?, ?, 0, ?, NOW(), NOW())',
                                         [count($expected, COUNT_RECURSIVE) + 1, $title, "Imported body $token", "chyrp-test-$token", $class, $status]);
                $expected[$class][$token] = $visible;
                $ids[$class][$title] = null;
            }

        $this->import('movabletype');
        try {
            foreach ($ids as $class => $titles)
                foreach (array_keys($titles) as $title)
                    $ids[$class][$title] = $this->findId($class === 'page' ? 'page' : 'post', $title);

            $this->assertVisibleToGuests($expected['entry'], '/?action=view');
            $this->assertVisibleToGuests($expected['page'], '/?action=page');
        } finally {
            array_map($this->deletePost(...), array_filter($ids['entry']));
            array_map($this->deletePage(...), array_filter($ids['page']));
        }
    }

    public function testMovableTypeAuthorsGetTheDefaultGroup(): void {
        $login = 'chyrptest'.bin2hex(random_bytes(4));
        $this->db->execute_query('INSERT INTO mt_author VALUES (1, ?, ?, ?, ?, ?, 1, NOW())',
                                 [$login, "Nick $login", "http://$login.example.test/", "$login@example.test", password_hash(bin2hex(random_bytes(8)), PASSWORD_BCRYPT)]);
        $this->import('movabletype');

        $row = $this->db->query("SHOW TABLES LIKE '%users'")->fetch_row();
        $user = $this->db->execute_query("SELECT id, group_id FROM $row[0] WHERE login = ?", [$login])->fetch_assoc();
        $this->assertNotNull($user, "The author wasn't imported.");
        $this->deleteUser((int) $user['id']);

        $settings = $this->page($this->admin(), '/admin/?action=user_settings')->body;
        preg_match('~<select name="default_group".*?<option value="(\d+)" selected="selected">~s', $settings, $group);
        $this->assertSame($group[1], (string) $user['group_id']);
    }

    public function testAMovableTypeAuthorWhoseLoginIsTakenGetsAnotherOne(): void {
        $login = 'chyrptest'.bin2hex(random_bytes(4));
        $author = ucfirst($login);
        $this->createUser($login, 'Member', true);

        $titles = [1 => self::marker('Movable Type taken login'), 2 => self::marker('Movable Type free login')];
        foreach ([1 => $author, 2 => "free$login"] as $id => $name) {
            $this->db->execute_query("INSERT INTO mt_author VALUES (?, ?, '', '', ?, '', 1, NOW())", [$id, $name, "$name@movabletype.example.test"]);
            $this->db->execute_query("INSERT INTO mt_entry VALUES (?, ?, 'Imported body', NULL, ?, 'entry', ?, 2, NOW(), NOW())",
                                     [$id, $titles[$id], 'chyrp-test-'.self::token($titles[$id]), $id]);
        }

        $this->import('movabletype');
        $page = $this->page($this->admin(), '/admin/?action=import&source=movabletype')->body;
        $posts = array_map(fn($title) => $this->findId('post', $title), $titles);

        $users = $this->db->query("SHOW TABLES LIKE '%users'")->fetch_row()[0];
        $table = substr($users, 0, -strlen('users')).'posts';
        $owners = [];
        foreach ($posts as $id => $post)
            $owners[$id] = $this->db->execute_query("SELECT u.id, u.login, u.email FROM $table p JOIN $users u ON u.id = p.user_id WHERE p.id = ?", [$post])->fetch_assoc();

        array_map($this->deletePost(...), $posts);
        foreach ($owners as $owner)
            $this->deleteUser((int) $owner['id']);

        $this->assertSame(["$author-2", "free$login"], array_column($owners, 'login'));
        $this->assertSame("$author@movabletype.example.test", $owners[1]['email']);

        preg_match('~<p class="message yay" role="status">(.*?)</p>~s', $page, $notice);
        $this->assertStringContainsString("&#8220;$author&#8221; is now &#8220;$author-2&#8221;", $notice[1] ?? '');
        $this->assertStringNotContainsString("free$login", $notice[1]);
    }

    public function testTextpatternKeepsHiddenArticlesHidden(): void {
        $expected = $ids = [];
        foreach ([1 => false, 2 => false, 3 => false, 4 => true, 5 => true, 9 => false] as $status => $visible) {
            $title = self::marker("Textpattern $status");
            $token = self::token($title);
            $this->db->execute_query("INSERT INTO chyrp_test_textpattern VALUES (?, ?, ?, ?, NOW(), ?, '', '', '')",
                                     [$status, $title, "Imported body $token", $status, "chyrp-test-$token"]);
            $expected[$token] = $visible;
            $ids[$title] = null;
        }

        $this->import('textpattern');
        try {
            foreach (array_keys($ids) as $title)
                $ids[$title] = $this->findId('post', $title);

            $this->assertVisibleToGuests($expected, '/?action=view');
        } finally {
            array_map($this->deletePost(...), array_filter($ids));
        }
    }
}
