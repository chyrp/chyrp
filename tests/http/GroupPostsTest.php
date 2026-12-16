<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\Client;
use Chyrp\Tests\TestCase;

/**
 * Posts limited to other groups (#622): in the admin, people who can view
 * private posts and also edit or delete posts see them. The site shows them
 * to their author and their groups only (needs admin credentials).
 */
final class GroupPostsTest extends TestCase {
    private const PEOPLE = [
        'writer' => ['view_site', 'add_post'],
        'keeper' => ['view_site', 'add_post', 'view_private', 'edit_post'],
        'remover' => ['view_site', 'view_private', 'delete_post'],
        'editor' => ['view_site', 'add_post', 'edit_post'],
        'friend' => ['view_site', 'add_post', 'view_private', 'view_scheduled'],
        'deleter' => ['view_site', 'view_private', 'delete_user'],
        'commenter' => ['view_site', 'add_post', 'view_private', 'edit_post', 'add_comment'],
    ];

    private string $token;
    private array $passwords = [];
    private array $groups = [];
    private array $users = [];
    private bool $comments_enabled_here = false;

    protected function setUp(): void {
        $this->token = bin2hex(random_bytes(4));
    }

    protected function tearDown(): void {
        $this->restoreXmlRpc();
        if ($this->comments_enabled_here)
            $this->admin()->get('/admin/?action=disable&module=comments&hash='.$this->hash());
        parent::tearDown();
    }

    private function person(string $name): Client {
        $this->passwords[$name] = bin2hex(random_bytes(8));
        $this->groups[$name] = $this->createGroup("Chyrp test $name $this->token", self::PEOPLE[$name]);
        $this->users[$name] = $this->createUser("chyrp-test-$name-$this->token", "Chyrp test $name $this->token", true, $this->passwords[$name]);
        return $this->login("chyrp-test-$name-$this->token", $this->passwords[$name]);
    }

    private function write(Client $writer, string $title): int {
        $now = date('Y-m-d H:i:s');
        $this->assertSame(302, $writer->post('/admin/?action=add_post', [
            'feather' => 'text', 'hash' => $this->hash($writer), 'title' => $title, 'body' => "Words $this->token.", 'publish' => 'true',
            'slug' => "group-$this->token", 'created_at' => $now, 'original_time' => $now, 'trackbacks' => '',
        ])->status, "The writer couldn't publish a post.");
        return $this->findId('post', $title);
    }

    private function save(Client $client, int $id, string $title, string $status): string {
        $page = $this->page($client, "/admin/?action=edit_post&id=$id");
        $now = date('Y-m-d H:i:s');
        $response = $client->post('/admin/?action=update_post', [
            'id' => (string) $id, 'hash' => $page->inputValue('hash'), 'title' => $title, 'body' => "Words $this->token.", 'status' => $status,
            'slug' => "group-$this->token", 'created_at' => $now, 'original_time' => $now, 'trackbacks' => '',
        ]);
        $this->assertSame(302, $response->status, "The post wasn't saved.");
        return $client->follow($response)->body;
    }

    private function listed(Client $client, string $title): bool {
        return str_contains($this->page($client, '/admin/?action=manage_posts&query='.$this->token)->body, $title);
    }

    public function testTheAdministratorKeepsAPostForAnotherGroup(): void {
        $title = self::marker('for a group');
        $writer = $this->person('writer');
        $id = $this->write($writer, $title);
        $saved = $this->save($this->admin(), $id, $title, '{'.$this->groups['writer'].'}');
        $this->assertStringContainsString('Post updated.', $saved);
        $this->assertStringNotContainsString('View Post', $saved, 'The message links to a page that says "not found".');

        $manage = $this->page($this->admin(), '/admin/?action=manage_posts&query='.$this->token)->body;
        $this->assertStringContainsString($title, $manage);
        $this->assertMatchesRegularExpression('~<a href="[^"]*/admin/\?action=edit_post&amp;id='.$id.'">'.preg_quote(substr($title, 0, 10), '~').'~', $manage);
        $this->assertStringContainsString($title, $this->page($this->admin(), "/admin/?action=delete_user&id={$this->users['writer']}")->body);
        $this->assertStringContainsString($title, $this->page($this->admin(), "/admin/?action=delete_post&id=$id")->body);

        $zip = tempnam(sys_get_temp_dir(), 'chyrp');
        try {
            file_put_contents($zip, $this->admin()->post('/admin/?action=export', ['posts' => 'on', 'filter_posts' => $this->token])->body);
            $archive = new \ZipArchive();
            $this->assertTrue($archive->open($zip));
            $export = '';
            for ($i = 0; $i < $archive->numFiles; $i++)
                $export .= $archive->getFromIndex($i);
            $this->assertStringContainsString($title, $export, 'The export leaves the post out.');
        } finally {
            unlink($zip);
        }

        foreach (['administrator' => $this->admin(), 'guest' => $this->guest()] as $name => $client) {
            $this->page($client, "/?action=view&url=group-$this->token", 404);
            foreach (['/', '/?action=feed', '/?action=search&query='.$this->token] as $path)
                $this->assertStringNotContainsString($title, $client->get($path)->body, "$path shows the post to the $name.");
        }
        $this->assertStringContainsString($title, $this->page($writer, "/?action=view&url=group-$this->token")->body);

        $this->assertStringContainsString('View Post', $this->save($this->admin(), $id, $title, 'public'));
        $this->assertStringContainsString($title, $this->page($this->guest(), "/?action=view&url=group-$this->token")->body);
        $this->deletePost($id);
    }

    public function testWhoSeesItInTheAdmin(): void {
        $title = self::marker('for a group');
        $writer = $this->person('writer');
        $id = $this->write($writer, $title);
        $people = [];
        foreach (['keeper', 'remover', 'editor', 'friend'] as $name)
            $people[$name] = $this->person($name);

        $this->assertTrue($this->listed($people['editor'], $title));
        $this->assertStringContainsString("you can't view it any more", $this->save($people['editor'], $id, $title, '{'.$this->groups['writer'].'}'));

        $this->assertTrue($this->listed($people['keeper'], $title));
        $this->assertStringContainsString("Words $this->token.", $this->page($people['keeper'], "/admin/?action=edit_post&id=$id")->body);
        $this->assertTrue($this->listed($people['remover'], $title));
        $this->assertStringContainsString("action=delete_post&amp;id=$id\">", $this->page($people['remover'], '/admin/?action=manage_posts&query='.$this->token)->body);
        $this->page($people['remover'], "/admin/?action=delete_post&id=$id");
        $this->page($people['remover'], "/admin/?action=edit_post&id=$id", 403);

        $this->assertFalse($this->listed($people['editor'], $title));
        $this->page($people['editor'], "/admin/?action=edit_post&id=$id", 403);
        $this->page($people['friend'], '/admin/?action=manage_posts', 403);
        $this->page($people['friend'], "/admin/?action=edit_post&id=$id", 403);
        $this->page($people['friend'], "/admin/?action=delete_post&id=$id", 403);
        foreach ($people as $name => $client)
            $this->assertStringNotContainsString($title, $client->get("/?action=view&url=group-$this->token")->body, "The site shows the post to the $name.");

        $deleter = $this->person('deleter');
        $page = $this->page($deleter, "/admin/?action=delete_user&id={$this->users['writer']}")->body;
        $this->assertStringNotContainsString($title, $page);
        $this->assertStringContainsString('1 that you can\'t view', $page);
        $this->assertDoesNotMatchRegularExpression('~and \d+ more~', $page);

        $more = [];
        for ($i = 0; $i < 11; $i++)
            $more[] = $this->write($writer, self::marker("one of many $i"));
        $page = $this->page($deleter, "/admin/?action=delete_user&id={$this->users['writer']}")->body;
        $this->assertSame(10, substr_count($page, 'one of many'));
        $this->assertStringContainsString('and 1 more', $page);
        $this->assertStringContainsString('1 that you can\'t view', $page);
        $this->assertStringNotContainsString('that you can\'t view', $this->page($deleter, "/admin/?action=delete_user&id={$this->users['keeper']}")->body);
        array_map($this->deletePost(...), $more);

        $this->setXmlRpc(true);
        foreach (['keeper' => true, 'editor' => false, 'friend' => false] as $name => $seen)
            foreach (['getPost' => [$id], 'getRecentPosts' => ['1', 50]] as $method => $values) {
                $login = ["chyrp-test-$name-$this->token", $this->passwords[$name]];
                $xml = "<?xml version=\"1.0\"?><methodCall><methodName>metaWeblog.$method</methodName><params>";
                foreach ([$values[0], ...$login, ...array_slice($values, 1)] as $value)
                    $xml .= "<param><value><string>$value</string></value></param>";
                $body = $this->guest()->postRaw('/includes/xmlrpc.php', $xml.'</params></methodCall>', 'text/xml')->body;
                $this->assertSame($seen, str_contains($body, "Words $this->token."), "$method, $name: ".substr($body, 0, 300));
                if ($method == 'getRecentPosts')
                    $this->assertStringNotContainsString('<fault>', $body, "$method, $name");
            }

        $this->deletePost($id);
        $this->assertFalse($this->listed($people['keeper'], $title));
    }

    public function testCommentsAreForPostsThatTheSiteShows(): void {
        if (!str_contains($this->page($this->admin(), '/admin/?action=modules')->body, 'action=disable&amp;module=comments&amp;')) {
            $this->assertSame(302, $this->admin()->get('/admin/?action=enable&module=comments&hash='.$this->hash())->status);
            $this->comments_enabled_here = true;
        }
        $title = self::marker('for a group');
        $id = $this->write($this->person('writer'), $title);
        $commenter = $this->person('commenter');
        $comment = fn(string $path) => $commenter->post($path, [
            'post_id' => (string) $id, 'body' => "Comment $this->token.", 'author' => 'Chyrp test',
            'email' => 'chyrp-test@example.test', 'url' => '', 'ajax' => 'true',
        ]);
        $this->assertStringContainsString('"comment_id"', $comment('/?action=add_comment')->body, 'A public post takes no comment.');

        $this->save($this->admin(), $id, $title, '{'.$this->groups['writer'].'}');
        $this->assertTrue($this->listed($commenter, $title));
        foreach (['/?action=add_comment', '/admin/?action=add_comment'] as $path)
            $this->assertSame(403, $comment($path)->status, $path);
        $this->assertStringContainsString("action=edit_post&amp;id=$id#comments\">1</a>",
                                          $this->page($commenter, '/admin/?action=manage_posts&query='.$this->token)->body);
        $this->deletePost($id);
    }
}
