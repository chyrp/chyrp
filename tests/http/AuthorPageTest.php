<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/**
 * Author pages (#898): the author's name and public posts, never their
 * e-mail address (needs admin credentials).
 */
final class AuthorPageTest extends TestCase {
    public function testAnAuthorWithPostsListsOnlyThoseVisitorsCanSee(): void {
        $token = bin2hex(random_bytes(4));
        $login = (string) getenv('CHYRP_TEST_LOGIN');
        $email = (string) $this->page($this->admin(), '/?action=controls')->inputValue('email');
        $this->createPost("Author public $token", "Words $token.");
        $this->createPost("Author private $token", "Words $token.", 'private');
        $this->createPost("Author draft $token", "Words $token.", 'draft');

        $page = $this->page($this->guest(), '/?action=author&login='.rawurlencode($login));
        $this->assertStringContainsString("Author public $token", $page->body);
        $this->assertStringNotContainsString("Author private $token", $page->body);
        $this->assertStringNotContainsString("Author draft $token", $page->body);
        $this->assertMatchesRegularExpression('~<p class="results">\d+ posts?</p>~', $page->body);
        $this->assertNotSame('', $email);
        $this->assertStringNotContainsString($email, $page->body);

        $own = $this->page($this->admin(), '/?action=author&login='.rawurlencode($login));
        $this->assertStringContainsString("Author private $token", $own->body);
        $this->assertStringNotContainsString("Author draft $token", $own->body);
    }

    public function testAnAuthorWithoutPostsSaysSo(): void {
        $token = bin2hex(random_bytes(4));
        $login = "chyrp-test-author-$token";
        $this->createUser($login, 'Member', true, null, "author-$token@example.test");

        $page = $this->page($this->guest(), "/?action=author&login=$login");
        $this->assertStringContainsString("<h1>$login</h1>", $page->body);
        $this->assertStringContainsString('No Posts', $page->body);
        $this->assertStringNotContainsString("author-$token@example.test", $page->body);
    }

    public function testAMissingAuthorGoesHome(): void {
        $response = $this->guest()->get('/?action=author&login=chyrp-test-nobody-'.bin2hex(random_bytes(4)));
        $this->assertSame(302, $response->status);
        $this->assertSame('/', preg_replace('~^https?://[^/]+~', '', (string) $response->header('location')));
    }
}
