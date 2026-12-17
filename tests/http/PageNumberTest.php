<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\Client;
use Chyrp\Tests\TestCase;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\DataProvider;

/** A page number that doesn't exist shows the 404 page on the blog, and the nearest page in the admin (#569, #661). */
final class PageNumberTest extends TestCase {
    /** @var string[] Modules a test turned on. */
    private array $enabled_here = [];

    public static function wrongNumbers(): array {
        return [['page=abc'], ["page=1'"], ['page[]=1'], ['page=0'], ['page=-3'], ['page=99999999999999999999'], ['page=']];
    }

    #[DataProvider('wrongNumbers')]
    public function testAWrongNumber(string $query): void {
        $this->createPost(self::marker('page number'), 'A post on the first page.');
        $this->assertNotFound('/?'.$query);

        $posts = '/admin/?action=manage_posts&';
        $this->assertSame($this->posts($this->admin(), $posts.'page=1'), $this->posts($this->admin(), $posts.$query));
    }

    public function testANumberPastTheLastPage(): void {
        $this->createPost(self::marker('page number'), 'A post on the first page.');
        $this->assertNotFound('/?page=9999');
        $this->assertNotFound('/?page=9999&feed');
        $this->posts($this->admin(), '/admin/?action=manage_posts&page=9999');
    }

    public function testTheFirstPageOfAnEmptySearch(): void {
        $search = '/?action=search&query='.bin2hex(random_bytes(8));
        if ($this->guest()->get($search)->status === 302)
            $this->markTestSkipped('Searches have an address of their own with clean URLs.');

        $this->page($this->guest(), $search);
        $this->page($this->guest(), $search.'&page=1');
        $this->assertNotFound($search.'&page=2');
    }

    /** The front page doesn't need clean URLs to be on to understand them. */
    public function testNumbersInThePath(): void {
        $this->createPost(self::marker('page number'), 'A post on the first page.');
        $this->posts($this->guest(), '/page/1/');
        foreach (['0', '9999', 'abc', '1abc', '1/page/abc', 'abc/page/1'] as $number)
            $this->assertNotFound("/page/$number/");

        $month = date('/Y/m/');
        $this->posts($this->guest(), "/archive{$month}page/1/");
        foreach (['9999', 'abc', 'abc/page/1'] as $number)
            $this->assertNotFound("/archive{$month}page/$number/");
    }

    /**
     * The template asks for the comments, so part of the page has been written by then.
     * Only a visitor who may comment sees the list while it's empty.
     */
    public function testThePagesOfComments(): void {
        $this->enable('comments');
        $id = $this->createPost(self::marker('comment pages'), 'A post without comments.', 'public', ['option[comment_status]' => 'open']);
        $post = $this->addressOf($id);

        $this->assertSame([(string) $id], $this->posts($this->admin(), $post.'page=1'));
        $this->assertNotFound($post.'page=2', $this->admin());
        $this->assertNotFound($post.'page=abc', $this->admin());
    }

    /** Split posts on a list share a parameter but not their number of pages. */
    public function testThePagesOfSplitPosts(): void {
        $this->enable('paging');
        $two = $this->createPost(self::marker('two pages'), "First of two.\n\n<!--page-->\n\nSecond of two.");
        $three = $this->createPost(self::marker('three pages'), "First.\n\n<!--page-->\n\nSecond.\n\n<!--page-->\n\nThird of three.");

        $this->assertStringContainsString('Second of two.', $this->page($this->guest(), $this->addressOf($two).'page=2')->body);
        $this->assertNotFound($this->addressOf($two).'page=3');
        $this->assertNotFound($this->addressOf($two).'page=abc');

        foreach (['3', '9999'] as $number) {
            $list = $this->page($this->guest(), '/?post_page='.$number)->body;
            $this->assertStringContainsString('Second of two.', $list);
            $this->assertStringContainsString('Third of three.', $list);
        }
        $this->assertContains((string) $three, $this->posts($this->guest(), '/?post_page=abc'));
    }

    /** Both the text and the comments have pages, and the comments may have more of them. */
    public function testThePagesOfASplitPostsComments(): void {
        $this->enable('comments');
        $this->enable('paging');
        $id = $this->createPost(self::marker('split and commented'), "First of two.\n\n<!--page-->\n\nSecond of two.",
                                'public', ['option[comment_status]' => 'open']);
        $words = ['1' => 'Comment one.', '2' => 'Comment two.', '3' => 'Comment three.'];
        foreach ($words as $body)
            $this->assertStringContainsString('"comment_id"', $this->admin()->post('/?action=add_comment', [
                'post_id' => (string) $id, 'body' => $body, 'author' => 'Chyrp test',
                'email' => 'chyrp-test@example.test', 'url' => '', 'ajax' => 'true',
            ])->body, "\"$body\" wasn't added.");

        $post = $this->addressOf($id);
        $before = $this->setCommentsPerPage('1');
        try {
            foreach ($words as $number => $body)
                foreach (['' => 'First of two.', 'page=2&' => 'Second of two.'] as $page => $text) {
                    $shown = $this->page($this->guest(), $post.$page.'comments_page='.$number)->body;
                    $this->assertStringContainsString($text, $shown);
                    foreach ($words as $other)
                        $this->assertSame($other === $body, str_contains($shown, $other), "\"$other\" at $page comments_page=$number");
                }

            $this->assertNotFound($post.'comments_page=4');
            $this->assertNotFound($post.'page=3&comments_page=3');
        } finally {
            $this->setCommentsPerPage($before);
        }
    }

    /** Returns the number that was set before. */
    private function setCommentsPerPage(string $number): string {
        $settings = $this->page($this->admin(), '/admin/?action=comment_settings');
        $this->assertSame(1, preg_match('~<option value="([a-z]+)" selected~', $settings->body, $status));

        $fields = ['hash' => $this->hash(), 'default_comment_status' => $status[1], 'comments_per_page' => $number];
        foreach (['akismet_api_key', 'allowed_comment_html', 'auto_reload_comments'] as $name)
            $fields[$name] = (string) $settings->inputValue($name);
        foreach (['enable_reload_comments', 'allow_nested_comments'] as $name)
            if (preg_match("~name=\"$name\"[^>]* checked~", $settings->body))
                $fields[$name] = 'on';

        $this->assertSame(302, $this->admin()->post('/admin/?action=comment_settings', $fields)->status, "The comment settings weren't saved.");
        return (string) $settings->inputValue('comments_per_page');
    }

    /** Turns a module on; it's turned off again after the test. */
    private function enable(string $module): void {
        if (str_contains($this->page($this->admin(), '/admin/?action=modules')->body, "action=disable&amp;module=$module&amp;"))
            return;

        $response = $this->admin()->get("/admin/?action=enable&module=$module&hash=".$this->hash());
        $this->assertSame(302, $response->status, "The module $module couldn't be enabled.");
        $this->enabled_here[] = $module;
    }

    #[After]
    protected function disableModules(): void {
        foreach ($this->enabled_here as $module)
            $this->assertSame(302, $this->admin()->get("/admin/?action=disable&module=$module&hash=".$this->hash())->status,
                              "The module $module couldn't be disabled again.");

        $this->enabled_here = [];
    }

    /** The address of a post, ready for more parameters. */
    private function addressOf(int $id): string {
        $address = (string) $this->guest()->get("/?action=id&id=$id")->header('location');
        return $address.(str_contains($address, '?') ? '&' : '?');
    }

    private function assertNotFound(string $address, ?Client $client = null): void {
        $body = $this->page($client ?? $this->guest(), $address, 404)->body;
        $this->assertSame(1, substr_count($body, '<html'), "$address isn't one page.");
        $this->assertSame(1, substr_count($body, '</html>'), "$address isn't a whole page.");
        $this->assertSame(0, preg_match('~id="post_\d+"~', $body), "$address shows a post.");
    }

    /** @return list<string> The numbers of the posts on a page. */
    private function posts(Client $client, string $address): array {
        $body = $this->page($client, $address)->body;
        $this->assertGreaterThan(0, preg_match_all('~id="post_(\d+)"~', $body, $found), "No posts at $address.");
        return $found[1];
    }
}
