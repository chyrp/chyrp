<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/** Pages a visitor sees, without logging in. */
final class PublicPagesTest extends TestCase {
    public function testIndex(): void {
        $response = $this->page($this->guest(), '/');
        $this->assertStringContainsString('</html>', $response->body);
    }

    public function testFeedIsAtom(): void {
        $response = $this->page($this->guest(), '/?action=feed');
        $this->assertStringStartsWith('application/atom+xml', (string) $response->header('content-type'));
        $this->assertNotFalse(@simplexml_load_string($response->body), 'The feed is not well-formed XML.');
    }

    public function testArchives(): void {
        $guest = $this->guest();
        $this->page($guest, '/?action=archive');
        $this->page($guest, '/?action=archive&year='.date('Y'));
        $this->page($guest, '/?action=archive&year='.date('Y').'&month='.date('m'));
        $this->page($guest, '/?action=archive&year='.date('Y').'&month='.date('m').'&day='.date('d'));
    }

    public function testSearchWithoutResults(): void {
        $this->searchPage($this->guest(), self::marker('nothing'));
    }

    public function testLoginPage(): void {
        $response = $this->page($this->guest(), '/?action=login');
        $this->assertStringContainsString('name="password"', $response->body);
    }

    public function testUnknownActionIs404(): void {
        $this->assertSame(404, $this->guest()->get('/?action=rghtueighntrwiu5ytn5ueygn')->status);
    }

    public function testPrivateControllerMethodIs404(): void {
        $response = $this->guest()->get('/?action=key_regexp');
        $this->assertSame(404, $response->status);
        $this->assertStringNotContainsString('Fatal error', $response->body);
    }

    public function testHelperMethodsAre404(): void {
        foreach (['/?action=display', '/?action=Display', '/?action=resort', '/?action=post_from_url', '/?action=parse', '/?action=current',
                  '/resort/', '/Display/', '/Current/', '/admin/?action=display', '/admin/?action=Display',
                  '/admin/?action=Subnav_context', '/admin/?action=Current'] as $address) {
            $response = $this->guest()->get($address);
            $this->assertSame(404, $response->status, "$address isn't a 404.");
            $this->assertStringNotContainsString('Fatal error', $response->body, $address);
        }
    }

    public function testTheCookieNoticeIsNotAPage(): void {
        $title = fn(string $body) => preg_match('~<title>(.*?)</title>~s', $body, $match) ? $match[1] : '';
        $expected = $title($this->page($this->guest(), '/?action=rghtueighntrwiu5ytn5ueygn', 404)->body);

        foreach (['/?action=cookies_notification', '/?action=Cookies_Notification', '/?action=cookies_notification&feed',
                  '/cookies_notification/', '/Cookies_Notification/'] as $address) {
            $body = $this->page($this->guest(), $address, 404)->body;
            $this->assertSame($expected, $title($body), "$address isn't the theme's 404 page.");
            $this->assertStringContainsString('</html>', $body, "$address isn't a whole page.");
        }
    }

    public function testAnActionThatIsNotTextIsRefused(): void {
        $this->assertSame($this->guest()->get('/?action=a-b')->body, $this->guest()->get('/?action[]=index')->body);
    }

    public function testAPageCanHaveTheNameOfAHelperMethod(): void {
        $title = self::marker('resort');
        $response = $this->admin()->post('/admin/?action=add_page', ['hash' => $this->hash(), 'title' => $title, 'body' => 'By the sea.',
                                                                     'slug' => 'resort', 'public' => 'on', 'parent_id' => '0']);
        $this->assertSame(302, $response->status);
        $id = $this->findId('page', $title);
        try {
            $this->assertStringContainsString('By the sea.', $this->page($this->guest(), '/resort/')->body);
        } finally {
            $this->deletePage($id);
        }
    }

    public function testUnknownPathIs404(): void {
        $this->assertSame(404, $this->guest()->get('/rghtueighntrwiu5ytn5ueygn/')->status);
    }

    public function testMissingPostIs404(): void {
        $response = $this->guest()->get('/?action=view&url='.urlencode(self::marker('no-such-post')));
        $this->assertSame(404, $response->status);
        $this->assertStringContainsString('</html>', $response->body);
        $this->assertStringNotContainsString('class="prev_post"', $response->body);
    }

    public function testMissingPostIdIs404(): void {
        foreach (['id=999999999', 'id[0]=1', 'id=abc', 'id=1abc', 'id=', ''] as $query) {
            $response = $this->guest()->get('/?action=id&'.$query);
            $this->assertCleanResponse($response, 404);
            $this->assertStringContainsString('</html>', $response->body, "The permalink $query didn't show the 404 page.");
        }
    }

    public function testPostIdRedirectsToThePost(): void {
        $title = self::marker('post id');
        $id = $this->createPost($title, 'A post found by its ID.');
        try {
            $response = $this->guest()->get("/?action=id&id=$id");
            $this->assertSame(302, $response->status);
            $post = $this->guest()->follow($response);
            $this->assertCleanResponse($post);
            $this->assertStringContainsString(self::token($title), $post->body, "The permalink didn't lead to the post.");

            $this->assertSame(1, preg_match('~chyrp-test-[a-z0-9-]+~', (string) $response->header('location'), $slug));
            $by_slug = $this->guest()->get('/?action=id&id[url]='.$slug[0]);
            $this->assertSame($response->header('location'), $by_slug->header('location'), "Looking the post up by its slug didn't find it.");
        } finally {
            $this->deletePost($id);
        }
    }

    public function testHiddenPostIdIs404(): void {
        $title = self::marker('private post id');
        $id = $this->createPost($title, 'A post only members see.', 'private');
        try {
            $response = $this->guest()->get("/?action=id&id=$id");
            $this->assertCleanResponse($response, 404);
            $this->assertStringNotContainsString(self::token($title), $response->body);
        } finally {
            $this->deletePost($id);
        }
    }

    public function testMissingPageIs404(): void {
        $guest = $this->guest();
        $this->assertSame(404, $guest->get('/?action=page&url='.urlencode(self::marker('no-such-page')))->status);
        $this->assertSame(404, $guest->get('/'.urlencode(self::marker('no-such-parent')).'/child/')->status);
    }

    public function testBundledScriptsAreServed(): void {
        $guest = $this->guest();
        foreach (['jquery.js' => 'jQuery v3.', 'plugins.js' => 'jQuery UI'] as $file => $expected) {
            $response = $guest->get('/includes/lib/gz.php?file='.$file);
            $this->assertSame(200, $response->status, $file);
            $this->assertStringContainsString($expected, substr($response->body, 0, 400), $file);
        }
    }

    public function testScriptActionStaysAString(): void {
        $body = $this->page($this->guest(), '/includes/javascript.php?action='.rawurlencode('"+x+"</script>'))->body;
        $this->assertStringContainsString('"action":"\\u0022+x+\\u0022\\u003C/script\\u003E"', $body);
        $this->assertStringNotContainsString('</script>', $body);

        $body = $this->page($this->guest(), '/includes/javascript.php?action=%FF')->body;
        $this->assertStringContainsString('"action":"\\ufffd"', $body);

        $body = $this->page($this->guest(), '/includes/admin.js.php?action='.rawurlencode('"+x+"</script>'))->body;
        $this->assertStringContainsString('"action":"\\u0022+x+\\u0022\\u003C/script\\u003E"', $body);
        $this->assertStringNotContainsString('</script>', $body);

        $body = $this->page($this->guest(), '/includes/admin.js.php?action=write_post')->body;
        $this->assertStringContainsString('"action":"write_post"', $body);
    }

    public function testRequestCantAddMarkupToScriptOrFeedLinks(): void {
        foreach (['/%22%3E%3Cb%3Echyrp-test%3C/b%3E/', '/?a=1&%22%3E%3Cb%3Echyrp-test%3C/b%3E=1'] as $path) {
            $body = $this->guest()->get($path)->body;
            $this->assertStringContainsString('id="chyrp-data"', $body, "No data block on $path.");
            $this->assertStringContainsString('/includes/javascript.js?v=', $body, "No script tag on $path.");
            $this->assertStringNotContainsString('<b>chyrp-test', $body, "$path added markup to the page.");
        }

        $body = $this->searchPage($this->guest(), 'x" data-chyrp-test="1')->body;
        $this->assertStringContainsString('<link rel=', $body);
        $this->assertStringNotContainsString('" data-chyrp-test="1', $body, 'The search query added an attribute to the feed link.');
    }

    public function testAdminRequiresLogin(): void {
        $this->assertSame(403, $this->guest()->get('/admin/')->status);
    }
}
