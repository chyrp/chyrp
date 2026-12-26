<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Author pages (#898): the author's name and public posts, never their
 * e-mail address (needs admin credentials).
 */
final class AuthorPageTest extends TestCase {
    private const SETTINGS = '/admin/?action=content_settings';
    private const ROUTES = '/admin/?action=route_settings';

    /** Sets Posts Per Page, and returns a function that changes it back. */
    private function setPostsPerPage(int $per_page): \Closure {
        $form = new \DOMDocument();
        @$form->loadHTML('<?xml encoding="utf-8">'.$this->page($this->admin(), self::SETTINGS)->body);
        $xpath = new \DOMXPath($form);

        $fields = [];
        foreach ($xpath->query('//form[@id="content_settings"]//input') as $input)
            if ($input->getAttribute('type') != 'checkbox')
                $fields[$input->getAttribute('name')] = $input->getAttribute('value');
            elseif ($input->hasAttribute('checked'))
                $fields[$input->getAttribute('name')] = 'on';
        foreach ($xpath->query('//form[@id="content_settings"]//select') as $select)
            $fields[$select->getAttribute('name')] = $xpath->evaluate('string(.//option[@selected]/@value)', $select);

        $set = fn(array $change) => $this->assertSame(302, $this->admin()->post(self::SETTINGS, $change + $fields)->status);
        $set(['posts_per_page' => (string) $per_page]);
        return fn() => $set([]);
    }

    /** Turns clean URLs on or off, and returns a function that changes it back. */
    private function setCleanUrls(bool $clean): \Closure {
        $form = $this->page($this->admin(), self::ROUTES);
        $before = (bool) preg_match('~<input[^>]* name="clean_urls"[^>]* checked~', $form->body);
        $fields = ['post_url' => $form->inputValue('post_url'), 'hash' => $this->hash()];
        $set = fn(bool $on) => $this->assertSame(302, $this->admin()->post(self::ROUTES, $fields + ($on ? ['clean_urls' => 'on'] : []))->status);
        $set($clean);
        return fn() => $set($before);
    }

    public function testAnAuthorWithPostsListsOnlyThoseVisitorsCanSee(): void {
        [$public, $private, $draft] = array_map(fn() => bin2hex(random_bytes(4)), range(1, 3));
        $login = (string) getenv('CHYRP_TEST_LOGIN');
        $email = (string) $this->page($this->admin(), '/?action=controls')->inputValue('email');
        $this->createPost("Author public $public", 'Words.');
        $this->createPost("Author private $private", 'Words.', 'private');
        $this->createPost("Author draft $draft", 'Words.', 'draft');

        $page = $this->page($this->guest(), '/?action=author&login='.rawurlencode($login));
        $this->assertStringContainsString("Author public $public", $page->body);
        $this->assertStringNotContainsString("Author private $private", $page->body);
        $this->assertStringNotContainsString("Author draft $draft", $page->body);
        $this->assertMatchesRegularExpression('~<p class="results">\d+ posts?</p>~', $page->body);
        $this->assertNotSame('', $email);
        $this->assertStringNotContainsString($email, $page->body);

        $own = $this->page($this->admin(), '/?action=author&login='.rawurlencode($login));
        $this->assertStringContainsString("Author private $private", $own->body);
        $this->assertStringNotContainsString("Author draft $draft", $own->body);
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

    public function testAnAuthorWhoIsNotApprovedGoesHome(): void {
        $login = 'chyrp-test-waiting-'.bin2hex(random_bytes(4));
        $this->createUser($login, 'Member', false);

        foreach ([$this->guest(), $this->admin()] as $client) {
            $response = $client->get("/?action=author&login=$login");
            $this->assertSame(302, $response->status);
            $this->assertSame('/', preg_replace('~^https?://[^/]+~', '', (string) $response->header('location')));
        }
    }

    public function testAMissingAuthorGoesHome(): void {
        $response = $this->guest()->get('/?action=author&login=chyrp-test-nobody-'.bin2hex(random_bytes(4)));
        $this->assertSame(302, $response->status);
        $this->assertSame('/', preg_replace('~^https?://[^/]+~', '', (string) $response->header('location')));
    }

    public static function urlModes(): array {
        return ['dirty URLs' => [false], 'clean URLs' => [true]];
    }

    #[DataProvider('urlModes')]
    public function testTheAuthorsPostsComeAPageAtATime(bool $clean): void {
        $login = (string) getenv('CHYRP_TEST_LOGIN');
        $first = bin2hex(random_bytes(4));
        $second = bin2hex(random_bytes(4));
        $this->createPost("Author paged $first", 'Words.');
        $this->createPost("Author paged $second", 'Words.');
        $restore = [$this->setPostsPerPage(1), $this->setCleanUrls($clean)];

        try {
            $base = $clean ? '/author/'.rawurlencode($login).'/' : '/?action=author&login='.rawurlencode($login);
            $one = $this->page($this->guest(), $base);
            $two = $this->page($this->guest(), $base.($clean ? 'page/2/' : '&page=2'));

            $this->assertMatchesRegularExpression('~Page 1 of \d+~', $one->body);
            $this->assertMatchesRegularExpression('~Page 2 of \d+~', $two->body);
            $shown = fn(string $body) => array_values(array_filter([$first, $second], fn($token) => str_contains($body, "Author paged $token")));
            $this->assertCount(1, $shown($one->body));
            $this->assertCount(1, $shown($two->body));
            $this->assertNotSame($shown($one->body), $shown($two->body));
            if ($clean)
                $this->assertSame($shown($two->body), $shown($this->page($this->guest(), $base.'page/2')->body));
            $this->assertStringContainsString($clean ? '/author/'.rawurlencode($login).'/page/2/"' : 'action=author&amp;login='.rawurlencode($login).'&amp;page=2"',
                                              $one->body);
        } finally {
            foreach (array_reverse($restore) as $undo)
                $undo();
        }
    }
}
