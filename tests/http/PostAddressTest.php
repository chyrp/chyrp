<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/** Clean addresses of posts: without their last slash, and with the name of one of Chyrp's folders (#733). */
final class PostAddressTest extends TestCase {
    private const ROUTES = '/admin/?action=route_settings';

    /** Turns clean URLs on with this Post View URL, and returns a function that puts the settings back. */
    private function setPostUrl(string $post_url): \Closure {
        $form = $this->page($this->admin(), self::ROUTES);
        $before = ['post_url' => $form->inputValue('post_url')] +
                  (preg_match('~<input[^>]* name="clean_urls"[^>]* checked~', $form->body) ? ['clean_urls' => 'on'] : []);
        $set = fn(array $fields) => $this->assertSame(302, $this->admin()->post(self::ROUTES, $fields + ['hash' => $this->hash()])->status);

        $set(['post_url' => $post_url, 'clean_urls' => 'on']);
        $this->assertSame($post_url, $this->page($this->admin(), self::ROUTES)->inputValue('post_url'));
        return fn() => $set($before);
    }

    private function address(int $id): string {
        return preg_replace('~^https?://[^/]+~', '', (string) $this->guest()->get("/?action=id&id=$id")->header('location'));
    }

    public function testAMissingLastSlashIsAdded(): void {
        $title = self::marker('slash');
        $id = $this->createPost($title, 'Words.');
        $draft = $this->createPost(self::marker('slash draft'), 'Words.', 'private');
        $page = self::marker('slash page');
        $this->createPage($page, 'Words.');

        foreach (['(year)/(month)/(day)/(url)/', '(url)/'] as $post_url) {
            $restore = $this->setPostUrl($post_url);
            try {
                $address = $this->address($id);
                $short = rtrim($address, '/');
                $this->assertNotSame($address, $short);
                $this->page($this->guest(), $address);

                foreach (['', '?a=1&b=%26&amp;c=2', '?feed', '?url=https://other.example.test/'] as $query) {
                    $response = $this->guest()->get($short.$query);
                    $this->assertSame(301, $response->status, $short.$query);
                    $this->assertSame(self::baseUrl().$address.$query, $response->header('location'));
                }

                $this->assertSame(self::baseUrl().$address, $this->guest()->get('/'.$short)->header('location'));
                $this->assertSame(404, $this->guest()->post($short, ['a' => '1'])->status);
                $this->assertSame(404, $this->guest()->get($short.'-missing')->status);
                $this->assertSame(404, $this->guest()->get($address.'missing')->status);
                $this->page($this->guest(), '/chyrp-test-slash-page-'.self::token($page));

                $private = preg_replace('~[^/]+/$~', 'chyrp-test-slash-draft-', $address);
                $hidden = rtrim(preg_replace('~^https?://[^/]+~', '', (string) $this->admin()->get("/?action=id&id=$draft")->header('location')), '/');
                $this->assertStringStartsWith($private, $hidden);
                $this->assertSame(301, $this->admin()->get($hidden)->status);
                $this->assertSame(404, $this->guest()->get($hidden)->status, 'The redirect tells guests about a private post.');
            } finally {
                $restore();
            }
        }
    }

    public function testAPatternWithoutALastSlashHasNoRedirect(): void {
        $id = $this->createPost(self::marker('no slash'), 'Words.');
        $restore = $this->setPostUrl('(year)/(url)');
        try {
            $address = $this->address($id);
            $this->assertStringEndsNotWith('/', $address);
            $this->page($this->guest(), $address);
            $this->page($this->guest(), $address.'/');
        } finally {
            $restore();
        }
    }

    public function testPatternsThatClashWithChyrpsFoldersAreRefused(): void {
        $set = fn(string $post_url) => $this->admin()->follow($this->admin()->post(self::ROUTES, ['post_url' => $post_url, 'hash' => $this->hash()]));
        $restore = $this->setPostUrl('(year)/(url)/');
        try {
            foreach (['admin/(url)/' => 'begin with <code>admin</code>', '/includes/(year)/(url)' => 'begin with <code>includes</code>',
                      '(clean)/' => 'Use <code>(url)</code> instead'] as $post_url => $reason) {
                $page = $set($post_url);
                $this->assertStringContainsString($reason, $page->body);
                $this->assertSame('(year)/(url)/', $page->inputValue('post_url'));
            }

            $id = $this->createPost(self::marker('folder'), 'Words.', 'public', ['slug' => 'themes']);
            $page = $set('(url)/');
            $this->assertStringContainsString('the post with the slug <code>themes</code>', $page->body);
            $this->assertSame('(year)/(url)/', $page->inputValue('post_url'));
            $this->deletePost($id);

            foreach (['(url)/', 'blog/(url)/', '(author)/(url)/', '(year)/(clean)/'] as $post_url) {
                $page = $set($post_url);
                $this->assertStringContainsString('Settings updated.', $page->body);
                $this->assertSame($post_url, $page->inputValue('post_url'));
            }
        } finally {
            $restore();
        }
    }

    public function testASlugKeepsOffChyrpsFolders(): void {
        $restore = $this->setPostUrl('(url)/');
        try {
            foreach (['themes', 'includes'] as $folder) {
                $id = $this->createPost(self::marker($folder), 'Words.', 'public', ['slug' => $folder]);
                $this->assertMatchesRegularExpression("~^/$folder-\\d+/$~", $this->address($id));
                $this->page($this->guest(), $this->address($id));
            }
        } finally {
            $restore();
        }

        $id = $this->createPost(self::marker('themes'), 'Words.', 'public', ['slug' => 'modules']);
        $this->assertSame('modules', $this->page($this->admin(), "/admin/?action=edit_post&id=$id")->inputValue('slug'),
                          'The slug changed although the address is not that of a folder.');
    }
}
