<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\Response;
use Chyrp\Tests\TestCase;

/**
 * Importing posts with their comments from a Chyrp export and a WordPress WXR
 * file, and users from a Chyrp users.yaml export. The Comments module is
 * enabled for each test and disabled again afterwards if it wasn't enabled
 * before; its table stays.
 */
final class ImportTest extends TestCase {
    private bool $enabled_here = false;

    protected function setUp(): void {
        $modules = $this->page($this->admin(), '/admin/?action=modules')->body;
        if (str_contains($modules, 'action=disable&amp;module=comments&amp;'))
            return;

        $response = $this->admin()->get('/admin/?action=enable&module=comments&hash='.$this->hash());
        $this->assertSame(302, $response->status, "The Comments module couldn't be enabled.");
        $this->enabled_here = true;
    }

    protected function tearDown(): void {
        if ($this->enabled_here)
            $this->assertSame(302, $this->admin()->get('/admin/?action=disable&module=comments&hash='.$this->hash())->status,
                              "The Comments module couldn't be disabled again.");
    }

    public function testChyrpImportKeepsCommentsOnTheirPost(): void {
        $title = self::marker('Chyrp import');
        $token = self::token($title);
        $atom = <<<XML
            <?xml version="1.0" encoding="utf-8"?>
            <feed xmlns="http://www.w3.org/2005/Atom" xmlns:chyrp="http://chyrp.net/export/1.0/">
                <title>Chyrp test export</title>
                <id>tag:example.test,2020:Chyrp</id>
                <updated>2020-01-02T10:00:00+00:00</updated>
                <generator uri="http://chyrp.net/" version="2.7">Chyrp</generator>
                <entry xml:base="http://example.test/chyrp-test-$token/">
                    <title type="html">$title</title>
                    <id>tag:example.test,2020:Chyrp/$token</id>
                    <updated>2020-01-02T10:00:00+00:00</updated>
                    <published>2020-01-02T10:00:00+00:00</published>
                    <author chyrp:user_id="1">
                        <name>Someone</name>
                        <chyrp:login>chyrp-test-nobody-$token</chyrp:login>
                    </author>
                    <content>
                        <title>$title</title>
                        <body>Imported body $token</body>
                    </content>
                    <chyrp:feather>text</chyrp:feather>
                    <chyrp:clean>chyrp-test-$token</chyrp:clean>
                    <chyrp:url>chyrp-test-$token</chyrp:url>
                    <chyrp:pinned>0</chyrp:pinned>
                    <chyrp:status>public</chyrp:status>
                    <chyrp:comment>
                        <updated>2020-01-03T11:12:13+00:00</updated>
                        <published>2020-01-03T11:12:13+00:00</published>
                        <author chyrp:user_id="0">
                            <name>Approved $token</name>
                            <uri>http://approved-$token.example.test/</uri>
                            <email>approved@example.test</email>
                            <chyrp:login></chyrp:login>
                            <chyrp:ip>203.0.113.1</chyrp:ip>
                            <chyrp:agent>Agent $token</chyrp:agent>
                        </author>
                        <content>Tom &amp;amp; Jerry $token</content>
                        <chyrp:status>approved</chyrp:status>
                    </chyrp:comment>
                    <chyrp:comment>
                        <updated>2020-01-04T08:00:00+00:00</updated>
                        <published>2020-01-04T08:00:00+00:00</published>
                        <author chyrp:user_id="0">
                            <name>Denied $token</name>
                            <email>denied@example.test</email>
                            <chyrp:login></chyrp:login>
                            <chyrp:ip>10.0.2.2</chyrp:ip>
                            <chyrp:agent>Agent</chyrp:agent>
                        </author>
                        <content>Denied comment $token</content>
                        <chyrp:status>denied</chyrp:status>
                    </chyrp:comment>
                </entry>
            </feed>
            XML;

        $response = $this->admin()->post('/admin/?action=import_chyrp', [
            'hash' => $this->hash(), 'media_url' => '',
            'posts_file' => new \CURLStringFile($atom, 'posts.atom', 'application/atom+xml'),
        ]);
        $this->assertImported($response, 'Chyrp');

        $id = $this->findId('post', $title);
        try {
            $guest = $this->guest();
            $post = $guest->follow($guest->get("/?action=id&id=$id"));
            $this->assertCleanResponse($post);
            $this->assertComment($post, "Tom (&|&amp;) Jerry $token", $token, 'January 03, 2020|2020-01-03');
            $this->assertStringNotContainsString("Denied comment $token", $post->body, 'The denied comment is shown to visitors.');

            $export = $this->exported('posts', $id);
            $this->assertStringContainsString('<chyrp:ip>203.0.113.1</chyrp:ip>', $export, "The imported comment's IP address wasn't kept.");
            $this->assertStringContainsString("<chyrp:agent>Agent $token</chyrp:agent>", $export, "The imported comment's user agent wasn't kept.");
        } finally {
            $this->deletePost($id);
        }
    }

    public function testExportedTextsComeBackUnchanged(): void {
        $marker = self::marker('Chyrp round trip');
        $token = self::token($marker);
        $line = '&lt;i&gt; &amp;amp; & < > "quoted" \'single\' caf&eacute;&nbsp;&#33; 🎉 é ]]> '.$marker;
        $text = "<p title=\"a &quot;b&quot;\">A&nbsp;b &lt;i&gt;code&lt;/i&gt; &amp;amp;</p>\r\n\r\n\tTwo\nthree $line";
        $comment = "Tom &amp; Jerry &lt;i&gt; &amp;lt; caf&eacute;&nbsp;🎉\r\n$token";
        $agent = "Agent &lt;1&gt; &nbsp; $token";
        $xml = fn(string $string) => str_replace("\r", '&#13;', htmlspecialchars($string, ENT_XML1 | ENT_QUOTES, 'UTF-8'));
        $head = <<<XML
            <?xml version="1.0" encoding="utf-8"?>
            <feed xmlns="http://www.w3.org/2005/Atom" xmlns:chyrp="http://chyrp.net/export/1.0/">
                <title>Chyrp test export</title>
                <generator uri="http://chyrp.net/" version="2.12">Chyrp</generator>
                <entry xml:base="http://example.test/" chyrp:parent_id="0">
                    <title type="html">{$xml($line)}</title>
                    <updated>2020-01-02T10:00:00+00:00</updated>
                    <published>2020-01-02T10:00:00+00:00</published>
                    <author chyrp:user_id="1"><name>Someone</name><chyrp:login>chyrp-test-nobody</chyrp:login></author>
                    <chyrp:clean>chyrp-test-$token</chyrp:clean>
                    <chyrp:url>chyrp-test-$token</chyrp:url>
            XML;
        $files = [
            'posts' => <<<XML
                $head
                        <content><title>{$xml($line)}</title><body>{$xml($text)}</body></content>
                        <chyrp:feather>text</chyrp:feather>
                        <chyrp:pinned>0</chyrp:pinned>
                        <chyrp:status>public</chyrp:status>
                        <chyrp:comment>
                            <updated>2020-01-03T11:12:13+00:00</updated>
                            <published>2020-01-03T11:12:13+00:00</published>
                            <author chyrp:user_id="0">
                                <name>{$xml("A & B &amp; &eacute; $token")}</name>
                                <email>someone@example.test</email>
                                <chyrp:login></chyrp:login>
                                <chyrp:ip>203.0.113.1</chyrp:ip>
                                <chyrp:agent>{$xml($agent)}</chyrp:agent>
                            </author>
                            <content>{$xml($comment)}</content>
                            <chyrp:status>approved</chyrp:status>
                        </chyrp:comment>
                    </entry>
                </feed>
                XML,
            'pages' => <<<XML
                $head
                        <content type="html">{$xml($text)}</content>
                        <chyrp:public>1</chyrp:public>
                        <chyrp:show_in_list>0</chyrp:show_in_list>
                        <chyrp:list_order>0</chyrp:list_order>
                    </entry>
                </feed>
                XML,
        ];

        foreach (['an import', 'an import of the export'] as $round) {
            $this->assertImported($this->admin()->post('/admin/?action=import_chyrp', [
                'hash' => $this->hash(), 'media_url' => '',
                'posts_file' => new \CURLStringFile($files['posts'], 'posts.atom', 'application/atom+xml'),
                'pages_file' => new \CURLStringFile($files['pages'], 'pages.atom', 'application/atom+xml'),
            ]), 'Chyrp');

            $ids = [];
            foreach (['posts' => 'post', 'pages' => 'page'] as $type => $name) {
                preg_match('~<tr id="'.$name.'_(\d+)"~', $this->page($this->admin(), "/admin/?action=manage_$type&query=$token")->body, $row);
                $this->assertNotEmpty($row, "The $name isn't in Manage after $round.");
                $ids[$type] = (int) $row[1];
            }

            try {
                foreach ($ids as $type => $id)
                    $files[$type] = $this->exported($type, $id);
            } finally {
                $this->deletePost($ids['posts']);
                $this->deletePage($ids['pages']);
            }

            $post = self::entry($files['posts']);
            $this->assertSame($line, (string) $post->content->title, "The post's title changed after $round.");
            $this->assertSame($text, (string) $post->content->body, "The post's text changed after $round.");

            $saved = $post->children('http://chyrp.net/export/1.0/')->comment;
            $this->assertSame($comment, (string) $saved->children('http://www.w3.org/2005/Atom')->content, "The comment changed after $round.");
            $author = $saved->children('http://www.w3.org/2005/Atom')->author;
            $this->assertSame("A & B &amp; &eacute; $token", (string) $author->name, "The comment's author changed after $round.");
            $this->assertSame($agent, (string) $author->children('http://chyrp.net/export/1.0/')->agent, "The comment's user agent changed after $round.");

            $page = self::entry($files['pages']);
            $this->assertSame($line, (string) $page->title, "The page's title changed after $round.");
            $this->assertSame($text, (string) $page->content, "The page's text changed after $round.");
        }
    }

    public function testOptionsWithNamesForNoElementAreNotSaved(): void {
        $title = self::marker('Option names');
        $bad = ['x><chyrp:marker>1</chyrp:marker><x', 'two words', '1st', 'a/b', "line\nbreak", ''];
        $fields = ['option[chyrp_test_good-name.2]' => 'kept'];
        foreach ($bad as $name)
            if ($name !== '')
                $fields["option[$name]"] = 'marker value';

        $id = $this->createPost($title, 'A post with odd options.', 'draft', $fields);
        try {
            foreach (['added', 'edited'] as $round) {
                $export = $this->exported('posts', $id);
                $entry = self::entry($export);
                $this->assertSame('kept', (string) $entry->content->{'chyrp_test_good-name.2'}, "The good option of the $round post.");
                $this->assertStringNotContainsString('marker value', $export, "The other options of the $round post.");
                $this->assertCount(0, $entry->xpath('.//*[local-name()="marker"]'));
                $this->assertSame('draft', (string) $entry->children('http://chyrp.net/export/1.0/')->status);

                if ($round === 'added')
                    $this->assertSame(302, $this->admin()->post('/admin/?action=update_post', $fields + [
                        'id' => (string) $id, 'hash' => $this->hash(), 'title' => $title, 'body' => 'Edited.', 'status' => 'draft', 'slug' => '',
                    ])->status);
            }
        } finally {
            $this->deletePost($id);
        }
    }

    /** Version 2.11.2 and older encoded texts with fix(), which left entities as they were. */
    public function testExportsFromOlderVersionsCanBeImported(): void {
        $title = self::marker('Chyrp old export');
        $token = self::token($title);
        $old = fn(string $string) => htmlspecialchars($string, ENT_NOQUOTES, 'UTF-8', false);
        $atom = <<<XML
            <?xml version="1.0" encoding="utf-8"?>
            <feed xmlns="http://www.w3.org/2005/Atom" xmlns:chyrp="http://chyrp.net/export/1.0/">
                <title>Chyrp test export</title>
                <generator uri="https://chyrp.net/" version="2.11.2">Chyrp</generator>
                <entry xml:base="http://example.test/">
                    <title type="html">$title</title>
                    <updated>2020-01-02T10:00:00+00:00</updated>
                    <published>2020-01-02T10:00:00+00:00</published>
                    <author chyrp:user_id="1"><name>Someone</name><chyrp:login>chyrp-test-nobody</chyrp:login></author>
                    <content><title>$title</title><body>{$old('<p>A & B &amp; <em>"c"</em> &amp;amp;</p>')}</body></content>
                    <chyrp:feather>text</chyrp:feather>
                    <chyrp:clean>chyrp-test-$token</chyrp:clean>
                    <chyrp:url>chyrp-test-$token</chyrp:url>
                    <chyrp:pinned>0</chyrp:pinned>
                    <chyrp:status>public</chyrp:status>
                    <chyrp:comment>
                        <updated>2020-01-03T11:12:13+00:00</updated>
                        <published>2020-01-03T11:12:13+00:00</published>
                        <author chyrp:user_id="0">
                            <name>{$old('A & B')}</name>
                            <email>someone@example.test</email>
                            <chyrp:login></chyrp:login>
                            <chyrp:ip>203.0.113.1</chyrp:ip>
                            <chyrp:agent>Agent</chyrp:agent>
                        </author>
                        <content>{$old('<em>Tom</em> & Jerry &amp;amp;')}</content>
                        <chyrp:status>approved</chyrp:status>
                    </chyrp:comment>
                </entry>
            </feed>
            XML;

        $this->assertImported($this->admin()->post('/admin/?action=import_chyrp', [
            'hash' => $this->hash(), 'media_url' => '',
            'posts_file' => new \CURLStringFile($atom, 'posts.atom', 'application/atom+xml'),
        ]), 'Chyrp');

        $id = $this->findId('post', $title);
        try {
            $post = self::entry($this->exported('posts', $id));
            $comment = $post->children('http://chyrp.net/export/1.0/')->comment->children('http://www.w3.org/2005/Atom');
            $this->assertSame('<p>A & B & <em>"c"</em> &amp;</p>', (string) $post->content->body);
            $this->assertSame('<em>Tom</em> & Jerry &amp;', (string) $comment->content);
            $this->assertSame('A & B', (string) $comment->author->name);
        } finally {
            $this->deletePost($id);
        }
    }

    public function testChyrpImportKeepsTheEditDateOfPostsAndPages(): void {
        $title = self::marker('Chyrp edit date');
        $token = self::token($title);
        $head = <<<XML
            <?xml version="1.0" encoding="utf-8"?>
            <feed xmlns="http://www.w3.org/2005/Atom" xmlns:chyrp="http://chyrp.net/export/1.0/">
                <title>Chyrp test export</title>
                <id>tag:example.test,2020:Chyrp</id>
                <updated>2020-02-03T04:05:06+00:00</updated>
                <generator uri="http://chyrp.net/" version="2.7">Chyrp</generator>
            XML;
        $dates = <<<XML
                    <title type="html">$title</title>
                    <id>tag:example.test,2020:Chyrp/$token</id>
                    <updated>2020-02-03T04:05:06+00:00</updated>
                    <published>2020-01-02T10:00:00+00:00</published>
                    <author chyrp:user_id="1">
                        <name>Someone</name>
                        <chyrp:login>chyrp-test-nobody-$token</chyrp:login>
                    </author>
            XML;
        $posts = <<<XML
            $head
                <entry xml:base="http://example.test/chyrp-test-$token/">
            $dates
                    <content>
                        <title>$title</title>
                        <body>Edited post $token</body>
                    </content>
                    <chyrp:feather>text</chyrp:feather>
                    <chyrp:clean>chyrp-test-$token</chyrp:clean>
                    <chyrp:url>chyrp-test-$token</chyrp:url>
                    <chyrp:pinned>0</chyrp:pinned>
                    <chyrp:status>public</chyrp:status>
                </entry>
            </feed>
            XML;
        $pages = <<<XML
            $head
                <entry xml:base="http://example.test/chyrp-test-$token/" chyrp:parent_id="0">
            $dates
                    <content type="html">Edited page $token</content>
                    <chyrp:public>1</chyrp:public>
                    <chyrp:show_in_list>0</chyrp:show_in_list>
                    <chyrp:list_order>0</chyrp:list_order>
                    <chyrp:clean>chyrp-test-$token</chyrp:clean>
                    <chyrp:url>chyrp-test-$token</chyrp:url>
                </entry>
            </feed>
            XML;

        $response = $this->admin()->post('/admin/?action=import_chyrp', [
            'hash' => $this->hash(), 'media_url' => '',
            'posts_file' => new \CURLStringFile($posts, 'posts.atom', 'application/atom+xml'),
            'pages_file' => new \CURLStringFile($pages, 'pages.atom', 'application/atom+xml'),
        ]);
        $this->assertImported($response, 'Chyrp');

        $post = $this->findId('post', $title);
        $page = $this->findId('page', $title);
        try {
            foreach (['posts' => $post, 'pages' => $page] as $type => $id)
                $this->assertSame(strtotime('2020-02-03T04:05:06+00:00'), self::entryUpdated($this->exported($type, $id)),
                                  "The edit date of the imported $type wasn't kept.");
        } finally {
            $this->deletePost($post);
            $this->deletePage($page);
        }
    }

    public function testChyrpImportLeavesUneditedPagesUnedited(): void {
        $title = self::marker('Chyrp unedited page');
        $token = self::token($title);
        $pages = <<<XML
            <?xml version="1.0" encoding="utf-8"?>
            <feed xmlns="http://www.w3.org/2005/Atom" xmlns:chyrp="http://chyrp.net/export/1.0/">
                <title>Chyrp test export</title>
                <id>tag:example.test,2019:Chyrp</id>
                <updated>2019-01-02T03:04:05+00:00</updated>
                <generator uri="http://chyrp.net/" version="2.7">Chyrp</generator>
                <entry xml:base="http://example.test/chyrp-test-$token/" chyrp:parent_id="0">
                    <title type="html">$title</title>
                    <id>tag:example.test,2019:Chyrp/$token</id>
                    <updated>2019-01-02T03:04:05+00:00</updated>
                    <published>2019-01-02T03:04:05+00:00</published>
                    <author chyrp:user_id="1">
                        <name>Someone</name>
                        <chyrp:login>chyrp-test-nobody-$token</chyrp:login>
                    </author>
                    <content type="html">Unedited page $token</content>
                    <chyrp:public>1</chyrp:public>
                    <chyrp:show_in_list>0</chyrp:show_in_list>
                    <chyrp:list_order>0</chyrp:list_order>
                    <chyrp:clean>chyrp-test-$token</chyrp:clean>
                    <chyrp:url>chyrp-test-$token</chyrp:url>
                </entry>
            </feed>
            XML;

        $response = $this->admin()->post('/admin/?action=import_chyrp', [
            'hash' => $this->hash(), 'media_url' => '',
            'pages_file' => new \CURLStringFile($pages, 'pages.atom', 'application/atom+xml'),
        ]);
        $this->assertImported($response, 'Chyrp');

        $page = $this->findId('page', $title);
        try {
            $this->assertSame(strtotime('2019-01-02T03:04:05+00:00'), self::entryUpdated($this->exported('pages', $page)),
                              'The unedited imported page got a later edit date.');
        } finally {
            $this->deletePage($page);
        }
    }

    public function testImportedPermissionsNeedAPlainId(): void {
        $token = bin2hex(random_bytes(4));
        $id = "chyrp\\\" data-marker=\\\"$token";
        $yaml = "---\ngroups:\n  Chyrp test $token:\n    - view_site\n    - \"$id\"\npermissions:\n  \"$id\": \"<b>marker $token</b>\"\n";

        $this->assertImported($this->admin()->post('/admin/?action=import_chyrp', [
            'hash' => $this->hash(), 'media_url' => '',
            'groups_file' => new \CURLStringFile($yaml, 'groups.yaml', 'text/yaml'),
        ]), 'Chyrp');

        preg_match('~<option value="(\d+)"[^>]*>Chyrp test '.$token.'</option>~', $this->page($this->admin(), '/admin/?action=new_user')->body, $group);
        $this->assertNotEmpty($group, "The group wasn't imported.");
        try {
            $form = $this->page($this->admin(), "/admin/?action=edit_group&id=$group[1]")->body;
            $this->assertStringNotContainsString("marker $token", $form);
            $this->assertStringNotContainsString('data-marker', $form);
            $this->assertMatchesRegularExpression('~name="permissions\[view_site\]"[^>]* checked="checked"~', $form);
        } finally {
            $this->deleteGroup((int) $group[1]);
        }
    }

    public function testImportedGroupNamesAreShownAsText(): void {
        $token = bin2hex(random_bytes(4));
        $this->assertImported($this->admin()->post('/admin/?action=import_chyrp', [
            'hash' => $this->hash(), 'media_url' => '',
            'groups_file' => new \CURLStringFile("---\ngroups:\n  \"<b data-marker=\\\"1\\\">$token\":\n    - view_site\npermissions:\n  view_site: View Site\n", 'groups.yaml', 'text/yaml'),
        ]), 'Chyrp');

        $this->assertSame(1, preg_match('~<option value="(\d+)"[^>]*>(?:(?!</option>).)*'.$token.'~', $this->page($this->admin(), '/admin/?action=new_user')->body, $group),
                          "The group wasn't imported.");
        $post = $this->createPost(self::marker('group only'), 'For one group.', "{{$group[1]}}");
        try {
            foreach (['new_user', 'user_settings', 'manage_groups', "edit_group&id=$group[1]", "delete_group&id=$group[1]", 'manage_posts', 'write_post'] as $page) {
                $body = $this->page($this->admin(), "/admin/?action=$page")->body;
                $this->assertStringContainsString('&lt;b data-marker', $body, $page);
                $this->assertStringNotContainsString('<b data-marker', $body, $page);
            }
        } finally {
            $this->deletePost($post);
            $this->deleteGroup((int) $group[1]);
        }
    }

    public function testChyrpUsersImportKeepsAvatarAndApproval(): void {
        $login = 'chyrptest'.bin2hex(random_bytes(4));
        $yaml = <<<YAML
            ---
            $login:
              password: '\$2y\$10\$abcdefghijklmnopqrstuuJn9b5pEtgcM1dFVrVu4cy8lDsIjQ3pG'
              email: $login@example.test
              full_name: Imported $login
              bio: ""
              website: ""
              avatar: portrait-$login.png
              approved: 0
              joined_at: 2015-03-04 05:06:07
              group: Friend
            YAML;

        $this->assertImported($this->admin()->post('/admin/?action=import_chyrp', [
            'hash' => $this->hash(), 'media_url' => '',
            'users_file' => new \CURLStringFile($yaml, 'users.yaml', 'text/yaml'),
        ]), 'Chyrp');

        preg_match('~<tr id="user_(\d+)"[^>]*>(?:(?!</tr>).)*\('.$login.'\)~s',
                   $this->page($this->admin(), '/admin/?action=manage_users&query='.$login)->body, $row);
        $this->assertNotEmpty($row, "The imported user isn't in Manage Users.");
        $id = (int) $row[1];

        try {
            $this->assertMatchesRegularExpression('~<input[^>]*id="approved"(?![^>]*checked)[^>]*/>~',
                                                  $this->page($this->admin(), "/admin/?action=edit_user&id=$id")->body,
                                                  'The unapproved imported user was approved.');

            $zip = tempnam(sys_get_temp_dir(), 'chyrp');
            file_put_contents($zip, $this->admin()->post('/admin/?action=export', ['users' => 'on', 'filter_users' => $login])->body);
            $archive = new \ZipArchive();
            $this->assertTrue($archive->open($zip) === true, "The export isn't a zip.");
            $users = (string) $archive->getFromName('users.yaml');
            $archive->close();
            unlink($zip);
            $this->assertStringContainsString("portrait-$login.png", $users, "The imported user's avatar wasn't kept.");
        } finally {
            $this->deleteUser($id);
        }
    }

    public function testWordPressImportKeepsCommentsOnTheirPost(): void {
        $title = self::marker('WordPress import');
        $token = self::token($title);
        $wxr = <<<XML
            <?xml version="1.0" encoding="UTF-8" ?>
            <rss version="2.0"
                xmlns:excerpt="http://wordpress.org/export/1.2/excerpt/"
                xmlns:content="http://purl.org/rss/1.0/modules/content/"
                xmlns:dc="http://purl.org/dc/elements/1.1/"
                xmlns:wp="http://wordpress.org/export/1.2/">
            <channel>
                <title>WordPress test export</title>
                <link>http://wp.example.test</link>
                <generator>https://wordpress.org/?v=6.7</generator>
                <wp:wxr_version>1.2</wp:wxr_version>
                <item>
                    <title>$title</title>
                    <dc:creator><![CDATA[someone]]></dc:creator>
                    <content:encoded><![CDATA[Imported body $token]]></content:encoded>
                    <excerpt:encoded><![CDATA[]]></excerpt:encoded>
                    <wp:post_id>5</wp:post_id>
                    <wp:post_date><![CDATA[2019-05-06 07:08:09]]></wp:post_date>
                    <wp:post_name><![CDATA[chyrp-test-$token]]></wp:post_name>
                    <wp:status><![CDATA[publish]]></wp:status>
                    <wp:post_type><![CDATA[post]]></wp:post_type>
                    <wp:comment>
                        <wp:comment_id>3</wp:comment_id>
                        <wp:comment_author><![CDATA[Approved $token]]></wp:comment_author>
                        <wp:comment_author_email><![CDATA[approved@example.test]]></wp:comment_author_email>
                        <wp:comment_author_url>http://approved-$token.example.test/</wp:comment_author_url>
                        <wp:comment_author_IP><![CDATA[10.0.2.3]]></wp:comment_author_IP>
                        <wp:comment_date><![CDATA[2019-05-07 01:02:03]]></wp:comment_date>
                        <wp:comment_content><![CDATA[Approved comment $token]]></wp:comment_content>
                        <wp:comment_approved><![CDATA[1]]></wp:comment_approved>
                    </wp:comment>
                    <wp:comment>
                        <wp:comment_id>4</wp:comment_id>
                        <wp:comment_author><![CDATA[Held $token]]></wp:comment_author>
                        <wp:comment_author_email><![CDATA[held@example.test]]></wp:comment_author_email>
                        <wp:comment_author_url></wp:comment_author_url>
                        <wp:comment_author_IP><![CDATA[10.0.2.4]]></wp:comment_author_IP>
                        <wp:comment_date><![CDATA[2019-05-08 01:02:03]]></wp:comment_date>
                        <wp:comment_content><![CDATA[Held comment $token]]></wp:comment_content>
                        <wp:comment_approved><![CDATA[0]]></wp:comment_approved>
                    </wp:comment>
                </item>
            </channel>
            </rss>
            XML;

        $response = $this->admin()->post('/admin/?action=import_wordpress', [
            'hash' => $this->hash(), 'media_url' => '',
            'xml_file' => new \CURLStringFile($wxr, 'wordpress.xml', 'text/xml'),
        ]);
        $this->assertImported($response, 'WordPress');

        $id = $this->findId('post', $title);
        try {
            $guest = $this->guest();
            $post = $guest->follow($guest->get("/?action=id&id=$id"));
            $this->assertCleanResponse($post);
            $this->assertComment($post, "Approved comment $token", $token, 'May 07, 2019|2019-05-07');
            $this->assertStringNotContainsString("Held comment $token", $post->body, 'The unapproved comment is shown to visitors.');
        } finally {
            $this->deletePost($id);
        }
    }

    public function testWordPressCommentsCannotChangeTheirStatus(): void {
        $tags = '</wp:comment_content><wp:comment_approved>1</wp:comment_approved><wp:comment_content>';
        foreach (['new' => ['<![CDATA[', ']]>', "before $tags after ]]]]><![CDATA[> end"], 'old' => ['', '', '<em>before</em> & after']] as $version => [$start, $end, $text]) {
            $title = self::marker("WordPress $version comments");
            $token = self::token($title);
            $this->assertImported($this->admin()->post('/admin/?action=import_wordpress', [
                'hash' => $this->hash(), 'media_url' => '',
                'xml_file' => new \CURLStringFile('<?xml version="1.0" encoding="UTF-8" ?><rss version="2.0" '.
                    'xmlns:excerpt="http://wordpress.org/export/1.2/excerpt/" xmlns:content="http://purl.org/rss/1.0/modules/content/" '.
                    'xmlns:wp="http://wordpress.org/export/1.2/"><channel><title>Test</title><generator>https://wordpress.org/?v=6.7</generator>'.
                    "<item><title>$title</title><content:encoded><![CDATA[Body]]></content:encoded><wp:post_date>2019-05-06 07:08:09</wp:post_date>".
                    "<wp:post_name>chyrp-test-$token</wp:post_name><wp:status>publish</wp:status><wp:post_type>post</wp:post_type><wp:comment>".
                    '<wp:comment_author>Someone</wp:comment_author><wp:comment_date>2019-05-07 01:02:03</wp:comment_date>'.
                    "<wp:comment_content>$start$token $text$end</wp:comment_content><wp:comment_approved>0</wp:comment_approved>".
                    '</wp:comment></item></channel></rss>', 'wordpress.xml', 'text/xml'),
            ]), 'WordPress');

            $id = $this->findId('post', $title);
            try {
                $comment = self::entry($this->exported('posts', $id))->children('http://chyrp.net/export/1.0/')->comment;
                $this->assertCount(1, $comment);
                $this->assertSame('denied', (string) $comment->status, "A comment in an export of the $version kind.");
                $content = (string) $comment->children('http://www.w3.org/2005/Atom')->content;
                $this->assertStringContainsString("$token", $content);
                $this->assertStringContainsString($version === 'new' ? 'after ]]> end' : '& after', html_entity_decode($content));
            } finally {
                $this->deletePost($id);
            }
        }
    }

    public function testWordPressImportKeepsHiddenContentHidden(): void {
        $expected = [
            'post' => ['publish' => 'public', 'private' => 'private', 'draft' => 'draft', 'pending' => 'draft', 'future' => 'draft',
                       'trash' => 'draft', 'chyrp-test-unknown' => 'draft', 'publish with a password' => 'private', 'trash with a password' => 'draft'],
            'page' => ['publish' => '1', 'private' => '', 'draft' => '', 'trash' => '', 'publish with a password' => ''],
        ];
        $titles = [];
        $items = '';
        foreach ($expected as $type => $statuses)
            foreach (array_keys($statuses) as $status) {
                $titles[$type][$status] = $title = self::marker("WordPress $type");
                $token = self::token($title);
                $password = str_contains($status, 'password') ? "secret $token" : '';
                $items .= "<item><title>$title</title><content:encoded><![CDATA[Imported body $token]]></content:encoded>".
                          "<wp:post_date><![CDATA[2019-05-06 07:08:09]]></wp:post_date><wp:post_name><![CDATA[chyrp-test-$token]]></wp:post_name>".
                          '<wp:status><![CDATA['.strtok($status, ' ')."]]></wp:status><wp:post_type><![CDATA[$type]]></wp:post_type>".
                          "<wp:post_password><![CDATA[$password]]></wp:post_password></item>";
            }

        $this->assertImported($this->admin()->post('/admin/?action=import_wordpress', [
            'hash' => $this->hash(), 'media_url' => '',
            'xml_file' => new \CURLStringFile('<?xml version="1.0" encoding="UTF-8" ?><rss version="2.0" '.
                'xmlns:excerpt="http://wordpress.org/export/1.2/excerpt/" xmlns:content="http://purl.org/rss/1.0/modules/content/" '.
                'xmlns:wp="http://wordpress.org/export/1.2/"><channel><title>Test</title><generator>https://wordpress.org/?v=6.7</generator>'.
                "$items</channel></rss>", 'wordpress.xml', 'text/xml'),
        ]), 'WordPress');

        $ids = [];
        try {
            foreach ($titles as $type => $by_status)
                foreach ($by_status as $status => $title)
                    $ids[$type][$status] = $this->findId($type, $title);

            foreach ($ids as $type => $by_status)
                foreach ($by_status as $status => $id) {
                    $token = self::token($titles[$type][$status]);
                    $saved = self::entry($this->exported("{$type}s", $id))->children('http://chyrp.net/export/1.0/');
                    $this->assertSame($expected[$type][$status], ($type === 'post') ? (string) $saved->status : (trim((string) $saved->public, '0')), "A $type: $status.");
                    $this->assertSame("chyrp-test-$token", (string) $saved->url, "The address of a $type: $status.");

                    $path = $type === 'post' ? "/?action=view&url=chyrp-test-$token" : "/?action=page&url=chyrp-test-$token";
                    $this->assertSame(in_array($expected[$type][$status], ['public', '1'], true),
                                      str_contains($this->guest()->get($path)->body, "Imported body $token"), "What guests see of a $type: $status.");
                }
        } finally {
            foreach ($ids['post'] ?? [] as $id)
                $this->deletePost($id);
            foreach ($ids['page'] ?? [] as $id)
                $this->deletePage($id);
        }
    }

    public function testChyrpUsersImportKeepsTheirFieldsAndPassword(): void {
        $login = 'chyrptest'.bin2hex(random_bytes(4));
        $password = bin2hex(random_bytes(8));
        $hash = password_hash($password, PASSWORD_BCRYPT);
        $yaml = <<<YAML
            ---
            $login:
              password: '$hash'
              email: $login@example.test
              full_name: Imported $login
              bio: Bio of $login
              website: http://$login.example.test/
              avatar: ""
              approved: 1
              joined_at: 2015-03-04 05:06:07
              group: Friend
            YAML;

        $response = $this->admin()->post('/admin/?action=import_chyrp', [
            'hash' => $this->hash(), 'media_url' => '',
            'users_file' => new \CURLStringFile($yaml, 'users.yaml', 'text/yaml'),
        ]);
        $this->assertImported($response, 'Chyrp');

        $list = $this->page($this->admin(), '/admin/?action=manage_users&query='.$login)->body;
        preg_match('~<tr id="user_(\d+)"[^>]*>((?:(?!</tr>).)*\('.$login.'\)(?:(?!</tr>).)*)</tr>~s', $list, $row);
        $this->assertNotEmpty($row, "The imported user isn't in Manage Users.");
        $id = (int) $row[1];

        try {
            $this->assertStringContainsString('2015-03-04', $row[2], "The imported user's join date wasn't kept.");

            $form = $this->page($this->admin(), "/admin/?action=edit_user&id=$id")->body;
            $this->assertMatchesRegularExpression('~<option value="\d+" selected="selected">Friend</option>~', $form,
                                                  "The imported user isn't in the Friend group.");
            $this->assertMatchesRegularExpression("~<textarea[^>]*name=\"bio\"[^>]*>\n?Bio of $login</textarea>~", $form,
                                                  "The imported user's bio wasn't kept.");
            $this->assertMatchesRegularExpression("~<input[^>]*name=\"website\" value=\"http://$login\\.example\\.test/\"~", $form,
                                                  "The imported user's website wasn't kept.");

            $this->login($login, $password);
        } finally {
            $this->deleteUser($id);
        }
    }

    private function assertComment(Response $post, string $text, string $token, string $date): void {
        $this->assertMatchesRegularExpression("~$text~", $post->body, "The approved comment isn't on the imported post.");
        $this->assertMatchesRegularExpression("~<a [^>]*href=\"http://approved-$token\\.example\\.test/\"[^>]*>\\s*Approved $token\\s*</a>~", $post->body,
                                              "The approved comment's author isn't on the imported post.");
        $this->assertMatchesRegularExpression("~$date~", $post->body, "The approved comment's date wasn't kept.");
    }

    /** The moment in the first entry's <updated>, whatever time zone the site writes it in. */
    private static function entryUpdated(string $atom): int|false {
        return preg_match('~<entry\b.*?<updated>([^<]+)</updated>~s', $atom, $match) ? strtotime($match[1]) : false;
    }

    /** The only entry of an exported file, which has to be valid XML. */
    private static function entry(string $atom): \SimpleXMLElement {
        $previous = libxml_use_internal_errors(true);
        $feed = simplexml_load_string($atom);
        $errors = array_map(fn($error) => trim($error->message), libxml_get_errors());
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        self::assertSame([], $errors, "The export isn't valid XML.");
        self::assertCount(1, $feed->entry);
        return $feed->entry[0];
    }

    private function exported(string $type, int $id): string {
        $zip = tempnam(sys_get_temp_dir(), 'chyrp');
        file_put_contents($zip, $this->admin()->post('/admin/?action=export', [$type => 'on', "filter_$type" => "id:$id"])->body);
        $archive = new \ZipArchive();
        $this->assertTrue($archive->open($zip) === true, "The export isn't a zip.");
        $atom = (string) $archive->getFromName("$type.atom");
        $archive->close();
        unlink($zip);
        $this->assertStringContainsString('<entry ', $atom, "The $type export is empty.");
        $this->assertStringContainsString('xmlns:chyrp="http://chyrp.net/export/1.0/"', $atom, "The $type export changed its namespace.");
        $this->assertStringContainsString('<generator uri="https://chyrp.net/"', $atom);
        return $atom;
    }

    private function assertImported(Response $response, string $source): void {
        $this->assertSame([], $response->phpErrors(), "PHP errors importing from $source.");
        $this->assertSame(302, $response->status, "Importing from $source didn't finish: ".substr(strip_tags($response->body), 0, 500));
        $this->assertStringContainsString('action=import', (string) $response->header('location'));
    }
}
