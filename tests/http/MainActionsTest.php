<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\Client;
use Chyrp\Tests\MainActions;
use Chyrp\Tests\Response;
use Chyrp\Tests\TestCase;

/**
 * Every ?action= that MainController answers, asked by an administrator and
 * by a guest with nothing else in the request, as listed in MainActions; then
 * logging out, and the addresses that parse() turns into actions (#892).
 */
final class MainActionsTest extends TestCase {
    private const ROUTES = '/admin/?action=route_settings';

    private static function answer(Response $response): string {
        if ($response->status >= 300 and $response->status < 400)
            return $response->status.' '.preg_replace('~^https?://[^/]+~', '', (string) $response->header('location'));

        preg_match('~<title>(.*?)</title>~s', $response->body, $title);
        $title = trim(html_entity_decode($title[1] ?? '', ENT_QUOTES, 'UTF-8'));
        if (str_contains($title, ' » '))
            $title = substr($title, strrpos($title, ' » ') + 4);
        elseif (str_contains($title, ': '))
            $title = substr($title, strpos($title, ': ') + 2);

        return $response->status.' '.$title;
    }

    private function assertAnswer(string $expected, Response $response, string $message): void {
        $this->assertSame($expected, self::answer($response), $message);

        if ($response->status == 200 and $response->body !== '' and str_contains((string) $response->header('content-type'), 'html')) {
            $this->assertStringContainsString('</html>', $response->body, $message);
            $this->assertSame([], $response->phpErrors(), $message);
        }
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

    public function testEveryActionAnswersAsBefore(): void {
        foreach (['administrator' => [0, $this->admin()], 'guest' => [1, $this->guest()]] as $who => [$column, $client])
            foreach (MainActions::answers() as $action => $expected) {
                if ($expected[$column] === null)
                    continue;

                $this->assertAnswer($expected[$column], $client->get("/?action=$action"), "$action for the $who");

                if ($action == 'toggle_admin')
                    $client->get('/?action=toggle_admin');
            }
    }

    public function testLoggingOut(): void {
        $login = 'main'.bin2hex(random_bytes(4));
        $password = bin2hex(random_bytes(8));
        $this->createUser($login, 'Member', true, $password);
        $client = $this->login($login, $password);

        $this->assertAnswer('200 Controls', $client->get('/?action=controls'), 'Controls before logging out');
        $this->assertAnswer('302 /', $client->get('/?action=logout'), 'logging out');
        $this->assertAnswer('403 Error', $client->get('/?action=controls'), 'Controls after logging out');
        $this->assertAnswer('403 Error', $client->get('/?action=logout'), 'logging out again');
    }

    /** @return array<string, array{bool}> */
    public static function urlModes(): array {
        return ['clean URLs' => [true], 'dirty URLs' => [false]];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('urlModes')]
    public function testAddressesReachTheirActions(bool $clean): void {
        $restore = $this->setCleanUrls($clean);
        $restore_tags = $this->setModule('tags', true);
        $child = null;

        try {
            $title = self::marker('main post');
            $tag = 'main'.self::token($title);
            $id = $this->createPost($title, 'Body', 'public', ['tags' => $tag]);
            $address = preg_replace('~^https?://[^/]+~', '', (string) $this->guest()->get("/?action=id&id=$id")->header('location'));
            $this->assertSame($clean, !str_contains($address, '?'), "The post's address: $address");
            $this->assertAnswer('200 '.$title, $this->guest()->get($address), "the post at $address");
            $this->assertAnswer('404 404', $this->guest()->get(str_replace(self::token($title), 'missing'.self::token($title), $address)), 'a missing post');

            $parent_title = self::marker('main parent');
            $parent = $this->createPage($parent_title, 'Parent');
            $child_title = self::marker('main child');
            $response = $this->admin()->post('/admin/?action=add_page', [
                'hash' => $this->hash(), 'title' => $child_title, 'body' => 'Child', 'parent_id' => (string) $parent,
                'public' => 'on', 'show_in_list' => 'on', 'slug' => '',
            ]);
            $this->assertSame(302, $response->status);
            $child = $this->findId('page', $child_title);

            $parent_slug = str_replace(' ', '-', strtolower($parent_title));
            $child_slug = str_replace(' ', '-', strtolower($child_title));
            $this->assertAnswer('200 '.$child_title, $this->guest()->get("/?action=page&url=$child_slug"), 'the child page by its slug');
            $this->assertAnswer('200 '.$child_title, $this->guest()->get("/$parent_slug/$child_slug/"), 'the child page by its path');
            $this->assertAnswer('200 '.$parent_title, $this->guest()->get("/$parent_slug/"), 'the parent page by its path');
            $this->assertAnswer('404 404', $this->guest()->get("/$parent_slug/missing-$child_slug/"), 'a missing page under the parent');
            $this->assertAnswer('404 404', $this->guest()->get('/?action=page&url=missing-'.$child_slug), 'a missing page');

            $this->assertAnswer('200 Archive', $this->guest()->get(date('/\a\r\c\h\i\v\e/Y/')), 'the archive of a year');
            $this->assertAnswer('200 Search results for "Body"', $this->guest()->get('/search/Body/'), 'a search by its address');
            $this->assertAnswer('302 /', $this->guest()->get('/author/nobody-'.self::token($title).'/'), 'a missing author');
            $this->assertAnswer('302 '.$address, $this->guest()->get("/id/$id/"), 'a post by its ID');

            $feed = $this->guest()->get('/feed/');
            $this->assertSame(200, $feed->status);
            $this->assertStringContainsString('application/atom+xml', (string) $feed->header('content-type'));
            $this->assertStringContainsString(self::token($title), $feed->body);

            $this->assertAnswer('200 Tags', $this->guest()->get($clean ? '/tags/' : '/?action=tags'), "the Tags module's page");
            $this->assertAnswer("200 Posts tagged with \u{201C}$tag\u{201D}", $this->guest()->get($clean ? "/tag/$tag/" : "/?action=tag&name=$tag"), "the Tags module's page of a tag");
        } finally {
            if ($child !== null)
                $this->deletePage($child);
            $restore_tags();
            $restore();
        }
    }
}
