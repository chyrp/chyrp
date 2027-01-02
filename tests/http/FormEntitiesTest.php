<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\Client;
use Chyrp\Tests\Response;
use Chyrp\Tests\TestCase;

/** Opening and saving the forms for users, comments and tags keeps names with entities, such as "R&amp;D", as they are (#573). */
final class FormEntitiesTest extends TestCase {
    private const NAME = 'R&amp;D & "Ö" &lt;i&gt; &#58';

    /** The values of a form's fields, as a browser would send them. */
    private function fields(Response $response, string $form): array {
        $this->assertCleanResponse($response);
        $document = new \DOMDocument();
        @$document->loadHTML('<?xml encoding="utf-8">'.$response->body);
        $xpath = new \DOMXPath($document);

        $fields = [];
        foreach ($xpath->query($form.'//input[@name][not(@type="checkbox") or @checked][not(@type="file")] | '.$form.'//textarea | '.$form.'//select') as $field)
            $fields[$field->getAttribute('name')] = match ($field->nodeName) {
                'textarea' => ltrim($field->textContent, "\n"),
                'select' => $xpath->evaluate('string(.//option[@selected]/@value)', $field),
                default => $field->getAttribute('value'),
            };

        $this->assertNotEmpty($fields, "No form in {$response->url}.");
        return $fields;
    }

    /** Creates a user whose details have entities. @return array{int, array<string, string>, Client} */
    private function user(): array {
        $token = bin2hex(random_bytes(4));
        $password = bin2hex(random_bytes(8));
        $id = $this->createUser("chyrptest$token", 'Friend', true, $password, "a&b$token@example.test");
        $details = ['full_name' => self::NAME." $token", 'email' => "a&b$token@example.test", 'website' => "https://example.test/?a=1&amp;b=$token"];

        $user = $this->login("chyrptest$token", $password);
        $this->assertSame(302, $user->post('/?action=controls', $details + ['new_password1' => '', 'new_password2' => ''])->status);
        return [$id, $details, $user];
    }

    public function testUsers(): void {
        [$id, $details, $user] = $this->user();
        try {
            $edit = "/admin/?action=edit_user&id=$id";
            $fields = $this->fields($this->page($this->admin(), $edit), '//form[contains(@action, "update_user")]');
            $this->assertSame($details, array_intersect_key($fields, $details));
            $this->assertSame(302, $this->admin()->post('/admin/?action=update_user', $fields)->status);

            $fields = $this->fields($this->page($user, '/?action=controls'), '//form[contains(@action, "controls")]');
            $this->assertSame($details, array_intersect_key($fields, $details));
            $this->assertSame(302, $user->post('/?action=controls', $fields)->status);

            $fields = $this->fields($this->page($this->admin(), $edit), '//form[contains(@action, "update_user")]');
            $this->assertSame($details, array_intersect_key($fields, $details));
        } finally {
            $this->deleteUser($id);
        }
    }

    public function testCommentsByUsers(): void {
        $restore = $this->setModule('comments', true);
        [$id, $details, $user] = $this->user();
        $title = self::marker('comment entities');
        $post = $this->createPost($title, 'A post.', 'public', ['option[comment_status]' => 'open', 'slug' => 'chyrp-test-'.self::token($title)]);
        $group = $this->changeFriends(['add_comment']);
        try {
            $fields = $this->fields($this->page($user, '/?action=view&url=chyrp-test-'.self::token($title)), '//form[@id="add_comment"]');
            $expected = ['author' => $details['full_name'], 'email' => $details['email'], 'url' => $details['website']];
            $this->assertEquals($expected, array_intersect_key($fields, $expected));

            $response = $user->post('/?action=add_comment', ['body' => 'A comment.', 'ajax' => 'true'] + $fields);
            $this->assertSame(1, preg_match('~"comment_id": "(\d+)"~', $response->body, $comment));

            $stored = $this->fields($this->page($this->admin(), "/admin/?action=edit_comment&id=$comment[1]"), '//form[@id="edit_form"]');
            $this->assertSame(array_values($expected), [$stored['author'], $stored['author_email'], $stored['author_url']]);
        } finally {
            $group();
            $this->deletePost($post);
            $this->deleteUser($id);
            $restore();
        }
    }

    /** Gives the Friend group more permissions, and returns a function that takes them back. */
    private function changeFriends(array $add): \Closure {
        preg_match('~<option value="(\d+)"[^>]*>Friend</option>~', $this->page($this->admin(), '/admin/?action=new_user')->body, $group);
        $fields = $this->fields($this->page($this->admin(), "/admin/?action=edit_group&id=$group[1]"), '//form[contains(@action, "update_group")]');
        $save = fn(array $fields) => $this->assertSame(302, $this->admin()->post('/admin/?action=update_group', $fields)->status);

        $more = $fields;
        foreach ($add as $permission)
            $more["permissions[$permission]"] = 'on';

        $save($more);
        return fn() => $save($fields);
    }

    public function testTags(): void {
        $restore = $this->setModule('tags', true);
        $token = bin2hex(random_bytes(4));
        $name = "R&amp;D $token";
        $other = "Q&A $token";
        $post = $this->createPost(self::marker('tag entities'), 'A post.', 'public', ['tags' => "$name, $other"]);
        try {
            $edit = "/admin/?action=edit_tags&id=$post";
            $form = '//form[contains(@action, "update_tags")]';
            $fields = $this->fields($this->page($this->admin(), $edit), $form);
            $this->assertSame("$other, $name", $fields['tags']);
            $this->assertSame(302, $this->admin()->post('/admin/?action=update_tags', $fields)->status);
            $this->assertSame("$other, $name", $this->fields($this->page($this->admin(), $edit), $form)['tags']);

            $manage = $this->page($this->admin(), '/admin/?action=manage_tags')->body;
            $this->assertStringContainsString('data-name="'.htmlspecialchars($name).'"', $manage);

            $this->assertSame(1, preg_match('~href="[^"]*(\?action=rename_tag&amp;name=[^"]*'.$token.')" title="Rename"[^/]*/span><span class="menu-hidden">Rename R&amp;~', $manage, $link));
            $fields = $this->fields($this->page($this->admin(), '/admin/'.html_entity_decode($link[1])), '//form[contains(@action, "update_tag")]');
            $this->assertSame([$name, $name], [$fields['name'], $fields['original']]);

            $this->assertSame(302, $this->admin()->post('/admin/?action=update_tag', ['name' => "$name more"] + $fields)->status);
            $this->assertSame("$other, $name more", $this->fields($this->page($this->admin(), $edit), $form)['tags']);
        } finally {
            $this->deletePost($post);
            $restore();
        }
    }
}
