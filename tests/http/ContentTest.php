<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/** Writing, viewing, finding and deleting posts and pages (needs admin credentials). */
final class ContentTest extends TestCase {
    public function testPostCanBeWrittenViewedAndDeleted(): void {
        $title = self::marker('post');
        $id = $this->createPost($title, 'Body of the **test** post.');

        $post = $this->guest()->get("/?action=id&id=$id");
        $this->assertSame(302, $post->status, "The post's permalink didn't redirect to it.");
        $view = $this->guest()->follow($post);
        $this->assertCleanResponse($view);
        $this->assertStringContainsString(self::token($title), $view->body);
        $this->assertStringContainsString('test', $view->body);

        $this->assertStringContainsString(self::token($title), $this->page($this->guest(), '/')->body,
                                          "The new post isn't on the front page.");

        $this->deletePost($id);
        $this->assertStringNotContainsString(self::token($title), $this->page($this->guest(), '/')->body);
    }

    public function testFourByteCharactersAreKept(): void {
        $title = self::marker('emoji');
        $id = $this->createPost($title, "Party \u{1F389} and a clef \u{1D11E}.");

        $view = $this->guest()->follow($this->guest()->get("/?action=id&id=$id"));
        $this->assertCleanResponse($view);
        $this->assertStringContainsString("Party \u{1F389} and a clef \u{1D11E}.", $view->body);

        $this->deletePost($id);
    }

    public function testDraftIsOnlyVisibleToItsAuthor(): void {
        $title = self::marker('draft');
        $id = $this->createPost($title, 'Draft body.', 'draft');

        $this->assertStringContainsString(self::token($title), $this->page($this->admin(), '/?action=drafts')->body);
        $this->assertStringNotContainsString(self::token($title), $this->page($this->guest(), '/')->body);

        $this->deletePost($id);
    }

    public function testPageCanBeWrittenAndViewed(): void {
        $title = self::marker('page');
        $id = $this->createPage($title, 'Body of the test page.');

        $list = $this->page($this->admin(), '/admin/?action=manage_pages');
        $this->assertMatchesRegularExpression('~<tr id="page_'.$id.'"[^>]*>\s*<td class="main"><a href="([^"]+)"~', $list->body);
        preg_match('~<tr id="page_'.$id.'"[^>]*>\s*<td class="main"><a href="([^"]+)"~', $list->body, $m);

        $view = $this->page($this->guest(), html_entity_decode($m[1]));
        $this->assertStringContainsString('Body of the test page.', $view->body);

        $this->deletePage($id);
    }

    public function testDraftOnlyEditorsCantPublish(): void {
        $token = bin2hex(random_bytes(4));
        $group = $this->createGroup("Chyrp test drafts $token", ['view_site', 'add_draft', 'edit_own_draft', 'view_own_draft']);
        $password = bin2hex(random_bytes(8));
        $user = $this->createUser("chyrp-test-$token", "Chyrp test drafts $token", true, $password);
        $writer = $this->login("chyrp-test-$token", $password);

        $title = self::marker('draft only');
        $now = date('Y-m-d H:i:s');
        $page = $writer->get('/admin/?action=write_post')->body;
        preg_match('~name="hash" value="([^"]+)"~', $page, $hash);
        $this->assertNotEmpty($hash, "The writer can't open Write.");
        $response = $writer->post('/admin/?action=add_post', [
            'feather' => 'text', 'hash' => $hash[1], 'title' => $title, 'body' => 'A draft.',
            'slug' => '', 'created_at' => $now, 'original_time' => $now, 'trackbacks' => '',
        ]);
        $this->assertSame(302, $response->status, "The writer couldn't save a draft.");

        $row = '~<tr id="post_(\d+)"[^>]*>\s*<td class="main"><a [^>]*>[^<]*'.preg_quote(self::token($title), '~').
               '[^<]*</a></td>\s*<td><time [^>]*>[^<]*</time></td>\s*<td>([^<]*)</td>~';
        preg_match($row, $this->page($this->admin(), '/admin/?action=manage_posts')->body, $m);
        $this->assertNotEmpty($m, "The draft isn't in Manage Posts.");
        $id = (int) $m[1];

        $writer->post('/admin/?action=update_post', [
            'id' => (string) $id, 'hash' => $hash[1], 'title' => $title, 'body' => 'Published?',
            'status' => 'public', 'publish' => '1', 'slug' => '', 'trackbacks' => '',
        ]);
        preg_match($row, $this->page($this->admin(), '/admin/?action=manage_posts')->body, $m);

        $this->deletePost($id);
        $this->deleteUser($user);
        $this->deleteGroup($group);
        $this->assertSame('Draft', trim($m[2]), 'A user who can only edit their own drafts published one.');
    }

    public function testPostedOptionsCantChangeAPostsFields(): void {
        $title = self::marker('options');
        $now = date('Y-m-d H:i:s');
        $response = $this->admin()->post('/admin/?action=add_post', [
            'feather' => 'text', 'hash' => $this->hash(), 'title' => $title, 'body' => 'Body of the options test.',
            'option[feather]' => 'audio', 'option[filename]' => 'chyrp-test.mp3', 'user_id' => '999999',
            'status' => 'public', 'slug' => '', 'created_at' => $now, 'original_time' => $now, 'trackbacks' => '',
        ]);
        $this->assertSame(302, $response->status, "Creating the post didn't redirect.");

        $post = $this->page($this->guest(), $response->header('location'))->body;
        $this->assertStringContainsString('Body of the options test.', $post);
        $this->assertStringNotContainsString('audio_player', $post, 'option[feather] turned the post into an audio post.');

        $list = $this->page($this->admin(), '/admin/?action=manage_posts')->body;
        preg_match('~<tr id="post_(\d+)"[^>]*>\s*<td class="main"><a [^>]*>[^<]*'.preg_quote(self::token($title), '~').
                   '[^<]*</a></td>\s*<td><time [^>]*>[^<]*</time></td>\s*<td>[^<]*</td>\s*<td>([^<]*)</td>~', $list, $m);
        $this->assertNotEmpty($m, "The post isn't in Manage Posts.");
        $this->deletePost((int) $m[1]);
        $this->assertNotSame('', trim($m[2]), "user_id gave the post an author that doesn't exist.");
    }

    public function testPageCanBeLeftOutOfThePageList(): void {
        $listed = self::marker('listed page');
        $hidden = self::marker('hidden page');
        $listed_id = $this->createPage($listed, 'Body of the listed page.');
        $hidden_id = $this->createPage($hidden, 'Body of the hidden page.', in_list: false);

        $front = $this->page($this->guest(), '/')->body;
        $this->assertStringContainsString(self::token($listed), $front, "A listed page isn't in the front page's page list.");
        $this->assertStringNotContainsString(self::token($hidden), $front, 'A page left out of the page list is in it.');
        $this->assertStringContainsString('Body of the hidden page.', $this->page($this->guest(), $this->pageUrl($hidden_id))->body);

        $this->deletePage($listed_id);
        $this->deletePage($hidden_id);
    }

    public function testPrivatePageIsOnlyVisibleWhenLoggedIn(): void {
        $title = self::marker('private page');
        $id = $this->createPage($title, 'Body of the private page.', is_public: false);
        $url = $this->pageUrl($id);

        $this->assertStringContainsString('Body of the private page.', $this->page($this->admin(), $url)->body);
        $this->assertStringNotContainsString('Body of the private page.', $this->page($this->guest(), $url, 403)->body);

        $this->deletePage($id);
    }

    public function testManagePagesTellsPrivatePagesFromPublicOnes(): void {
        foreach (['Public' => true, 'Private' => false] as $status => $public) {
            $id = $this->createPage(self::marker("$status page"), 'Body.', is_public: $public);
            $list = $this->page($this->admin(), '/admin/?action=manage_pages')->body;
            $this->deletePage($id);

            preg_match('~<tr id="page_'.$id.'".*?</tr>~s', $list, $row);
            $this->assertNotEmpty($row, "Page $id isn't in Manage Pages.");
            $this->assertStringContainsString("<td>$status</td>", $row[0]);
        }
    }

    private function pageUrl(int $id): string {
        $list = $this->page($this->admin(), '/admin/?action=manage_pages');
        preg_match('~<tr id="page_'.$id.'"[^>]*>\s*<td class="main"><a href="([^"]+)"~', $list->body, $m);
        $this->assertNotEmpty($m, "Page $id isn't in Manage Pages.");
        return html_entity_decode($m[1]);
    }

    public function testSearchFindsPost(): void {
        $title = self::marker('searchable');
        $id = $this->createPost($title, 'Searchable body.');

        $results = $this->searchPage($this->guest(), self::token($title));
        $this->assertStringContainsString(self::token($title), $results->body);

        $this->deletePost($id);
    }

    public function testFrontPageIsPaginated(): void {
        $per_page = (int) $this->page($this->admin(), '/admin/?action=content_settings')->inputValue('posts_per_page');
        $this->assertGreaterThan(0, $per_page, "Couldn't read posts_per_page from Content settings.");

        $ids = [];
        for ($i = 0; $i <= $per_page; $i++)
            $ids[] = $this->createPost(self::marker("page $i"), 'Pagination test.');

        $index = $this->page($this->guest(), '/');
        $this->assertMatchesRegularExpression('~Page 1 of \d+~', $index->body);
        $this->assertStringContainsString('rel="next"', $index->body);
        $this->page($this->guest(), '/?page=2');

        foreach ($ids as $id)
            $this->deletePost($id);
    }
}
