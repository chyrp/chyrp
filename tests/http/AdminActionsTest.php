<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\AdminActions;
use Chyrp\Tests\Response;
use Chyrp\Tests\TestCase;

/**
 * Every ?action= that AdminController answers, asked by an administrator and
 * by a guest with nothing else in the request: the status, and the page's
 * title or where it redirects to, as listed in AdminActions (#851).
 */
final class AdminActionsTest extends TestCase {
    private static function answer(Response $response): string {
        if ($response->status == 302)
            return '302 '.preg_replace('~^https?://[^/]+~', '', (string) $response->header('location'));

        preg_match('~<title>(.*?)</title>~s', $response->body, $title);
        $title = trim(html_entity_decode($title[1] ?? '', ENT_QUOTES, 'UTF-8'));
        return $response->status.' '.(str_contains($title, ': ') ? substr($title, strpos($title, ': ') + 2) : $title);
    }

    public function testEveryActionAnswersAsBefore(): void {
        foreach (['administrator' => [0, $this->admin()], 'guest' => [1, $this->guest()]] as $who => [$column, $client])
            foreach (AdminActions::answers() as $action => $expected) {
                if ($expected[$column] === null)
                    continue;

                $response = $client->get("/admin/?action=$action".(($action == 'help') ? '&id=slugs' : ''));
                $this->assertSame($expected[$column], self::answer($response), "$action for the $who");

                if ($response->status == 200) {
                    $this->assertStringContainsString('</html>', $response->body, "$action for the $who");
                    $this->assertSame([], $response->phpErrors(), "$action for the $who");
                }
            }
    }
}
