<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/** An ID sent as an array (id[0]=…, id[name]=…) finds nothing and never becomes SQL. */
final class ArrayIdTest extends TestCase {
    private function permalink(string $query): string {
        $response = $this->guest()->get('/?action=id&'.$query);
        $this->assertSame(302, $response->status, "The permalink $query didn't redirect.");
        return (string) $response->header('location');
    }

    private function assertNotFound(string $query, string $message): void {
        $response = $this->guest()->get('/?action=id&'.$query);
        $this->assertSame(404, $response->status, $message);
        $this->assertSame([], $response->phpErrors(), "PHP errors for the permalink $query");
    }

    public function testArrayIdsFindNoPost(): void {
        $title = self::marker('array id');
        $id = $this->createPost($title, 'A post for the array ID test.');
        try {
            $this->assertStringContainsString('chyrp-test-', $this->permalink("id=$id"), "The post's own permalink didn't find it.");

            foreach (['id[0]='.rawurlencode('1=1'),
                      'id[0]='.rawurlencode("id=$id"),
                      'id['.rawurlencode('1=1 OR id').']=0',
                      'id[id][]='.$id] as $query)
                $this->assertNotFound($query, "The permalink $query found a post.");
        } finally {
            $this->deletePost($id);
        }
    }

    public function testDeletingDeletesThePostThatWasChecked(): void {
        $victim = $this->createPost(self::marker('array id victim'), 'Someone else\'s post.');
        $token = bin2hex(random_bytes(4));
        $group = $this->createGroup("Chyrp test writers $token", ['view_site', 'add_post', 'delete_own_post']);
        $password = bin2hex(random_bytes(8));
        $user = $this->createUser("chyrp-test-$token", "Chyrp test writers $token", true, $password);
        $writer = $this->login("chyrp-test-$token", $password);
        try {
            $page = $writer->get('/admin/?action=write_post')->body;
            preg_match('~name="hash" value="([^"]+)"~', $page, $hash);
            $this->assertNotEmpty($hash, "The writer can't open Write.");
            $now = date('Y-m-d H:i:s');
            $own_title = self::marker('array id own');
            $response = $writer->post('/admin/?action=add_post', [
                'feather' => 'text', 'hash' => $hash[1], 'title' => $own_title, 'body' => 'The writer\'s post.',
                'status' => 'public', 'slug' => (string) $victim, 'created_at' => $now, 'original_time' => $now, 'trackbacks' => '',
            ]);
            $this->assertSame(302, $response->status, "The writer couldn't publish a post.");
            $own = $this->findId('post', $own_title);

            $writer->post('/includes/ajax.php', ['action' => 'delete_post', 'id[url]' => (string) $victim, 'hash' => $hash[1]]);

            $this->assertStringContainsString('chyrp-test-', $this->permalink("id=$victim"), "Deleting the writer's own post deleted someone else's.");
            $this->assertNotFound("id=$own", "The writer's own post wasn't deleted.");
        } finally {
            $this->deletePost($victim);
            if (isset($own))
                $this->deletePost($own);
            $this->deleteUser($user);
            $this->deleteGroup($group);
        }
    }

    public function testArrayIdsOnlyLookUpTheModelsOwnColumn(): void {
        $title = self::marker('array id column');
        $id = $this->createPost($title, 'A post for the lookup column test.');
        try {
            $this->assertNotFound("id[id]=$id", 'An array ID looked a post up by its id.');
            $this->assertNotFound('id[status]=public', 'An array ID looked a post up by its status.');

            $response = $this->guest()->post('/includes/ajax.php', ['action' => 'show_comment', 'comment_id[author_ip]' => '127.0.0.1']);
            $this->assertStringNotContainsString('<li id="comment_', $response->body, 'An array ID looked a comment up by its IP address.');
        } finally {
            $this->deletePost($id);
        }
    }

    public function testCommentsOnAnArrayPostIdAreRefused(): void {
        $title = self::marker('array post_id');
        $id = $this->createPost($title, 'A post for the array post_id test.');
        try {
            $response = $this->guest()->post('/?action=add_comment', [
                'post_id[0]' => "id=$id", 'body' => 'Array post_id', 'author' => 'Chyrp test',
                'email' => 'chyrp-test@example.test', 'url' => '',
            ]);
            $this->assertNotSame(302, $response->status, 'A comment was accepted for an array post_id.');
        } finally {
            $this->deletePost($id);
        }
    }
}
