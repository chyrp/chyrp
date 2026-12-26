<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The page of all tags says that there are none on a site where nothing is tagged yet (#899).
 * The Tags module is enabled for the test if it isn't.
 */
final class TagsPageTest extends TestCase {
    private const ROUTES = '/admin/?action=route_settings';

    /** @var \Closure[] Functions that change back what the test changed. */
    private array $restore = [];

    protected function setUp(): void {
        $this->restore[] = $this->setModule('tags', true);
    }

    protected function tearDown(): void {
        foreach (array_reverse($this->restore) as $restore)
            $restore();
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

    /** @return array<string, array{bool, string}> */
    public static function addresses(): array {
        return ['dirty URLs' => [false, '/?action=tags'], 'clean URLs' => [true, '/tags/']];
    }

    #[DataProvider('addresses')]
    public function testSaysThatThereAreNoTags(bool $clean, string $address): void {
        if (!preg_match('~All Tags <span class="sub">0</span>~', $this->page($this->admin(), '/admin/?action=manage_tags')->body))
            $this->markTestSkipped('Needs a site without tags.');

        $this->restore[] = $this->setCleanUrls($clean);

        $body = $this->page($this->guest(), $address)->body;
        $this->assertStringContainsString('<h1>No Tags</h1>', $body);
        $this->assertStringContainsString('</html>', $body, "$address isn't a whole page.");

        $title = self::marker('first tag');
        $tag = 'first'.self::token($title);
        $post = $this->createPost($title, 'A post.', 'public', ['tags' => $tag]);

        $body = $this->page($this->guest(), $address)->body;
        $this->assertStringNotContainsString('<h1>No Tags</h1>', $body);
        $this->assertMatchesRegularExpression('~<a class="tag"[^>]*>'.$tag.'</a>~', $body);

        $this->deletePost($post);
        $this->assertStringContainsString('<h1>No Tags</h1>', $this->page($this->guest(), $address)->body, 'The last tag is gone.');
    }
}
