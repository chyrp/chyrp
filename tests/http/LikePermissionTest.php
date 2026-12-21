<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/**
 * Liking needs the Like Posts permission and a post the visitor can see, and the settings page keeps what's saved.
 * The Likes module is enabled for the test if it isn't.
 */
final class LikePermissionTest extends TestCase {
    private bool $enabled_here = false;

    protected function setUp(): void {
        if (str_contains($this->page($this->admin(), '/admin/?action=modules')->body, 'action=disable&amp;module=likes&amp;'))
            return;

        $response = $this->admin()->get('/admin/?action=enable&module=likes&hash='.$this->hash());
        $this->assertSame(302, $response->status, "The Likes module couldn't be enabled.");
        $this->enabled_here = true;
    }

    protected function tearDown(): void {
        if ($this->enabled_here)
            $this->assertSame(302, $this->admin()->get('/admin/?action=disable&module=likes&hash='.$this->hash())->status,
                              "The Likes module couldn't be disabled again.");
    }

    private function send(\Chyrp\Tests\Client $client, string $action, int $post): bool {
        $response = $client->post('/includes/ajax.php', ['action' => $action, 'post_id' => (string) $post]);
        $this->assertCleanResponse($response);
        $answer = json_decode($response->body, true);
        $this->assertIsArray($answer, 'Not a JSON response: '.substr($response->body, 0, 200));
        return $answer['success'];
    }

    public function testTheAdminCanLikeAndUnlikeAPost(): void {
        $id = $this->createPost(self::marker('like'), 'A post to like.');
        $this->assertTrue($this->send($this->admin(), 'like', $id), "The admin couldn't like a post.");
        $this->assertTrue($this->send($this->admin(), 'unlike', $id), "The admin couldn't unlike a post.");
        $this->deletePost($id);
    }

    public function testAnOlderCookieStillCountsAsTheVisitors(): void {
        $slug = 'like-cookie-'.bin2hex(random_bytes(4));
        $id = $this->createPost(self::marker('like cookie'), 'A post to like.', 'public', ['slug' => $slug]);
        $restore = $this->changeGuests(['like_post', 'unlike_post']);
        try {
            $old = md5('203.0.113.7'.(time() - 86400).bin2hex(random_bytes(4)));
            $visitor = $this->guest();
            $visitor->plantCookie('likes_sh', $old);
            $this->assertTrue($this->send($visitor, 'like', $id));

            $later = $this->guest();
            $later->plantCookie('likes_sh', $old);
            $liked = "~id='likes_post-$id'><a class='liked'~";
            $this->assertMatchesRegularExpression($liked, $this->page($later, "/?action=view&url=$slug")->body);
            $this->assertDoesNotMatchRegularExpression($liked, $this->page($this->guest(), "/?action=view&url=$slug")->body);
            $this->assertTrue($this->send($later, 'unlike', $id));
            $this->assertDoesNotMatchRegularExpression($liked, $this->page($later, "/?action=view&url=$slug")->body);
        } finally {
            $restore();
            $this->deletePost($id);
        }
    }

    public function testACookieThatReadsAsANumberIsNoOneElses(): void {
        $slug = 'like-number-'.bin2hex(random_bytes(4));
        $id = $this->createPost(self::marker('like number'), 'A post to like.', 'public', ['slug' => $slug]);
        $restore = $this->changeGuests(['like_post', 'unlike_post']);
        $with = function (string $cookie): \Chyrp\Tests\Client {
            $client = $this->guest();
            $client->plantCookie('likes_sh', $cookie);
            return $client;
        };
        try {
            $liked = "~id='likes_post-$id'><a class='liked'~";
            foreach (['a'.bin2hex(random_bytes(15)).'0' => ['0', '00', '0e0'], '2531'.bin2hex(random_bytes(14)) => ['2531', '2531.0']] as $cookie => $numbers) {
                $this->assertTrue($this->send($with($cookie), 'like', $id));
                $this->assertMatchesRegularExpression($liked, $this->page($with($cookie), "/?action=view&url=$slug")->body);

                foreach ($numbers as $number) {
                    $this->assertDoesNotMatchRegularExpression($liked, $this->page($with($number), "/?action=view&url=$slug")->body,
                                                               "Likes cookie \"$number\" counted as another visitor's.");
                    $this->send($with($number), 'unlike', $id);
                }

                $this->assertMatchesRegularExpression($liked, $this->page($with($cookie), "/?action=view&url=$slug")->body,
                                                      'Another cookie took back the visitor\'s like.');
                $this->assertTrue($this->send($with($cookie), 'unlike', $id));
            }
        } finally {
            $restore();
            $this->deletePost($id);
        }
    }

    public function testAGroupWithoutThePermissionsCannotLikeOrUnlike(): void {
        $token = bin2hex(random_bytes(4));
        $password = bin2hex(random_bytes(8));
        $id = $this->createPost(self::marker('like permission'), 'A post to like.');
        $group = $this->createGroup("Chyrp test readers $token", ['view_site']);
        $user = $this->createUser("chyrp-test-$token", "Chyrp test readers $token", true, $password);
        $reader = $this->login("chyrp-test-$token", $password);

        $this->assertFalse($this->send($reader, 'like', $id), 'A user without Like Posts liked a post.');
        $this->assertFalse($this->send($reader, 'unlike', $id), 'A user without Unlike Posts unliked a post.');

        $this->deleteUser($user);
        $this->deleteGroup($group);
        $this->deletePost($id);
    }

    public function testOnlyVisiblePostsCanBeLiked(): void {
        $token = bin2hex(random_bytes(4));
        $password = bin2hex(random_bytes(8));
        $public = $this->createPost(self::marker('like public'), 'A public post.');
        $private = $this->createPost(self::marker('like private'), 'A private post.', 'private');
        $group = $this->createGroup("Chyrp test likers $token", ['view_site', 'like_post', 'unlike_post']);
        $user = $this->createUser("chyrp-test-$token", "Chyrp test likers $token", true, $password);
        $liker = $this->login("chyrp-test-$token", $password);

        $this->assertTrue($this->send($liker, 'like', $public), "A user with Like Posts couldn't like a public post.");
        $this->assertFalse($this->send($liker, 'like', $private), "A user liked a private post they can't see.");
        $this->assertFalse($this->send($liker, 'like', 999999999), "A user liked a post that doesn't exist.");

        $this->deleteUser($user);
        $this->deleteGroup($group);
        $this->deletePost($public);
        $this->deletePost($private);
    }

    private function settings(): array {
        $body = $this->page($this->admin(), '/admin/?action=like_settings')->body;
        $this->assertStringContainsString('<button type="submit"', $body, 'The settings form is cut short.');

        $form = new \DOMDocument();
        @$form->loadHTML('<?xml encoding="utf-8">'.$body);
        $xpath = new \DOMXPath($form);
        $fields = ['likeImage' => $xpath->evaluate('string(//select[@name="likeImage"]/option[@selected]/@value)')];
        foreach ($xpath->query('//input[@type="checkbox"][@checked]') as $input)
            $fields[$input->getAttribute('name')] = 'on';
        foreach ($xpath->query('//input[starts-with(@name, "likeText-")]') as $input)
            $fields[$input->getAttribute('name')] = $input->getAttribute('value');

        $images = [];
        foreach ($xpath->query('//select[@name="likeImage"]/option') as $option)
            $images[$option->textContent] = $option->getAttribute('value');

        return [$fields, $images];
    }

    private function saveSettings(array $fields): void {
        $this->assertSame(302, $this->admin()->post('/admin/?action=like_settings', $fields + ['hash' => $this->hash()])->status);
    }

    public function testSettingsAreShownAndSaved(): void {
        [$before, $images] = $this->settings();
        $this->assertContains($before['likeImage'], $images, 'The current image is not selected.');
        foreach (['heart.svg', 'like.png', 'like.gif'] as $image)
            $this->assertStringEndsWith("/modules/likes/images/$image", $images[$image] ?? '');

        $other = $images[$before['likeImage'] === $images['heart.svg'] ? 'like.png' : 'heart.svg'];
        $changed = ['likeImage' => $other, 'likeText-0' => 'You like this, too.'] + $before;
        if (isset($before['likeWithText']))
            unset($changed['likeWithText']);
        else
            $changed['likeWithText'] = 'on';

        try {
            $this->saveSettings($changed);
            $this->assertEquals($changed, $this->settings()[0]);
        } finally {
            $this->saveSettings($before);
        }
        $this->assertEquals($before, $this->settings()[0]);
    }
}
