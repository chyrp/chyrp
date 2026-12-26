<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\Client;
use Chyrp\Tests\TestCase;

/**
 * The Submission module saves a visitor's text as a draft Text post, keeps only
 * harmless HTML in it, and takes nothing else from the request. The module is
 * enabled for the test if it isn't.
 */
final class SubmissionTest extends TestCase {
    private bool $enabled_here = false;

    protected function setUp(): void {
        if (str_contains($this->page($this->admin(), '/admin/?action=modules')->body, 'action=disable&amp;module=submission&amp;'))
            return;

        $response = $this->admin()->get('/admin/?action=enable&module=submission&hash='.$this->hash());
        $this->assertSame(302, $response->status, "The Submission module couldn't be enabled.");
        $this->enabled_here = true;
    }

    protected function tearDown(): void {
        if ($this->enabled_here)
            $this->assertSame(302, $this->admin()->get('/admin/?action=disable&module=submission&hash='.$this->hash())->status,
                              "The Submission module couldn't be disabled again.");
    }

    private function submitter(callable $test): void {
        $token = bin2hex(random_bytes(4));
        $group = $this->createGroup("Chyrp test submitters $token", ['view_site', 'submit_article']);
        $password = bin2hex(random_bytes(8));
        $user = $this->createUser("chyrp-test-$token", "Chyrp test submitters $token", true, $password);
        try {
            $test($this->login("chyrp-test-$token", $password));
        } finally {
            $this->deleteUser($user);
            $this->deleteGroup($group);
        }
    }

    private function submit(Client $client, array $fields): \Chyrp\Tests\Response {
        $form = $this->page($client, '/?action=submit');
        $this->assertStringContainsString('Submit a Text Post', $form->body);
        $this->assertMatchesRegularExpression('~<button [^>]*>Submit</button>~', $form->body);
        $this->assertMatchesRegularExpression('~<input type="checkbox"[^>]* name="confirm_tos"~', $form->body);

        return $client->post('/?action=submit', $fields + ['hash' => $form->inputValue('hash')]);
    }

    public function testASubmissionBecomesADraft(): void {
        $this->submitter(function (Client $client): void {
            $title = self::marker('submission');
            $response = $this->submit($client, [
                'title' => $title, 'name' => 'Ada "A" <b>', 'email' => 'ada@example.test',
                'body' => '<p onclick="void 0">Some <strong>text</strong> &amp; more &lt;em title=&quot;x&quot;&gt;</p><script>/* marker */</script>',
                'confirm_tos' => 'on', 'feather' => 'photo', 'status' => 'public', 'pinned' => '1', 'slug' => 'chyrp-test-chosen', 'tags' => 'chosen',
                'created_at' => '2001-01-01 00:00:00', 'option[chyrp_test]' => 'chosen', 'trackbacks' => 'https://example.org/',
            ]);
            $this->assertSame(302, $response->status);
            $this->assertStringContainsString('Thank you for your submission.', $client->follow($response)->body);

            $id = $this->findId('post', $title);
            try {
                $edit = $this->page($this->admin(), "/admin/?action=edit_post&id=$id");
                preg_match('~<textarea [^>]*name="body"[^>]*>(.*?)</textarea>~s', $edit->body, $m);
                $body = html_entity_decode($m[1] ?? '', ENT_QUOTES);
                $this->assertStringContainsString('<p>Some <strong>text</strong> &amp; more &lt;em title=&quot;x&quot;&gt;</p>', $body);
                $this->assertStringContainsString('Ada &quot;A&quot; &lt;b&gt;', $body);
                $this->assertStringContainsString('ada@example.test', $body);
                $this->assertStringNotContainsString('script', $body);
                $this->assertStringNotContainsString('onclick', $body);

                $this->assertMatchesRegularExpression('~<option value="draft" selected~', $edit->body);
                $this->assertDoesNotMatchRegularExpression('~name="pinned"[^>]*checked~', $edit->body);
                $this->assertStringNotContainsString('chyrp-test-chosen', $edit->body);
                $this->assertStringNotContainsString('2001', (string) $edit->inputValue('created_at'));
                $this->assertStringNotContainsString('https://example.org/', $edit->body);

                $this->assertStringNotContainsString(self::token($title), $this->page($this->guest(), '/')->body, 'The submission is public.');
            } finally {
                $this->deletePost($id);
            }
        });
    }

    public function testAnEmptySubmissionSaysSo(): void {
        $this->submitter(function (Client $client): void {
            foreach ([['body' => '  '], ['body[]' => 'x'], []] as $fields) {
                $title = self::marker('empty submission');
                $response = $this->submit($client, $fields + ['title' => $title, 'name' => 'Ada', 'email' => 'ada@example.test', 'confirm_tos' => 'on']);
                $this->assertSame(302, $response->status);
                $this->assertStringContainsString("Post body can't be empty!", html_entity_decode($client->follow($response)->body, ENT_QUOTES));

                $list = $this->page($this->admin(), '/admin/?action=manage_posts&query='.self::token($title));
                $this->assertDoesNotMatchRegularExpression('~<tr id="post_\d+"~', $list->body, 'An empty submission was saved.');
            }
        });
    }

    public function testTheTermsHaveToBeAccepted(): void {
        $this->submitter(function (Client $client): void {
            foreach ([[], ['confirm_tos' => '']] as $fields) {
                $title = self::marker('submission without the terms');
                $response = $this->submit($client, $fields + ['title' => $title, 'body' => 'Some text', 'name' => 'Ada', 'email' => 'ada@example.test']);
                $this->assertSame(302, $response->status);

                $page = $client->follow($response)->body;
                $this->assertStringContainsString('You have to accept the Terms of Submission.', $page);
                $this->assertStringNotContainsString('Thank you for your submission.', $page);

                $list = $this->page($this->admin(), '/admin/?action=manage_posts&query='.self::token($title));
                $this->assertDoesNotMatchRegularExpression('~<tr id="post_\d+"~', $list->body, 'A submission was saved without the terms.');
            }
        });
    }

    public function testSubmittingNeedsThePermission(): void {
        $this->assertSame(403, $this->guest()->get('/?action=submit')->status);
    }
}
