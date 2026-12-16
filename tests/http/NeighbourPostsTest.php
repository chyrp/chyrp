<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\Client;
use Chyrp\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/** The links to the next and previous post skip every post the visitor can't view. */
final class NeighbourPostsTest extends TestCase {
    private const ORDER = ['public', 'own', 'draft', 'private', 'scheduled', 'group'];

    private string $token;

    protected function setUp(): void {
        $this->token = bin2hex(random_bytes(4));
    }

    private function time(int $step): string {
        return sprintf('2035-03-01 %02d:00:00', 12 + $step);
    }

    private function fields(string $name, string $status, int $step): array {
        $draft = in_array($status, array('draft', 'own')) ? array('draft' => 'true') : array();
        return $draft + array('slug' => "$name-$this->token", 'created_at' => $this->time($step), 'original_time' => '');
    }

    private function saveDraft(Client $client, string $name, int $step): int {
        $title = self::marker("$name $this->token");
        $response = $client->post('/admin/?action=add_post', $this->fields($name, 'own', $step) + array('feather' => 'text', 'hash' => $this->hash($client), 'title' => $title, 'body' => 'Text.', 'status' => 'public', 'trackbacks' => ''));
        $this->assertSame(302, $response->status, "Saving the draft $name failed.");
        return $this->findId('post', $title);
    }

    /** The posts an address links to as the older and the newer neighbour, by slug. */
    private function neighbours(Client $client, string $name): array {
        $page = $this->page($client, "/?action=view&url=$name-$this->token")->body;
        $found = array();
        foreach (array('next_post', 'prev_post') as $class)
            $found[] = preg_match('~<a class="'.$class.'" href="[^"]*url=([a-z0-9]+)-'.$this->token.'"~', $page, $m) ? $m[1] : null;

        return $found;
    }

    public static function viewers(): array {
        return array('own drafts' => array(array('view_own_draft'), 'own', 'public'),
                     'all drafts' => array(array('view_own_draft', 'view_draft'), 'draft', 'draft'),
                     'private posts' => array(array('view_own_draft', 'view_private'), 'private', 'private'),
                     'scheduled posts' => array(array('view_own_draft', 'view_scheduled'), 'scheduled', 'scheduled'),
                     'posts for their group' => array(array('view_own_draft'), 'group', 'group', true));
    }

    #[DataProvider('viewers')]
    public function testNeighboursOfADraft(array $permissions, string $older, string $newer, bool $member = false): void {
        $name = "Chyrp test viewers $this->token";
        $password = bin2hex(random_bytes(8));
        $group = $this->createGroup($name, array_merge(array('view_site', 'add_draft'), $permissions));
        $other = $this->createGroup("Chyrp test others $this->token", array('view_site'));
        $this->createUser("chyrp-test-$this->token", $name, true, $password);
        $viewer = $this->login("chyrp-test-$this->token", $password);
        $ids = array();

        try {
            foreach (array('old' => -1, 'new' => 1) as $side => $direction)
                foreach (array_reverse(self::ORDER) as $step => $status) {
                    $at = $direction * ($step + 1);
                    if ($status == 'own') {
                        if ($side == 'old')
                            $ids[] = $this->saveDraft($viewer, "{$side}own", $at);
                        continue;
                    }

                    $ids[] = $this->createPost(self::marker("$side $status $this->token"), 'Text.',
                                               match ($status) { 'group' => '{'.($member ? $group : $other).'}', 'draft' => 'public', default => $status },
                                               $this->fields("$side$status", $status, $at));
                }

            $ids[] = $this->saveDraft($viewer, 'mine', 0);

            $this->assertSame(array("old$older", "new$newer"), $this->neighbours($viewer, 'mine'));

            foreach (array($this->guest(), $viewer) as $client) {
                list(, $next) = $this->neighbours($client, 'oldpublic');
                $this->assertNotContains($next, array('olddraft', 'oldown', 'mine', 'newdraft'), 'A public post links to a draft.');
            }

            $this->assertSame('newpublic', $this->neighbours($this->guest(), 'oldpublic')[1]);
            $this->assertSame(404, $this->guest()->get("/?action=view&url=mine-$this->token")->status);
        } finally {
            foreach ($ids as $id)
                $this->deletePost($id);
        }
    }

    public function testWithoutPermissionForDrafts(): void {
        $name = "Chyrp test viewers $this->token";
        $password = bin2hex(random_bytes(8));
        $this->createGroup($name, array('view_site', 'add_draft'));
        $this->createUser("chyrp-test-$this->token", $name, true, $password);
        $viewer = $this->login("chyrp-test-$this->token", $password);
        $ids = array();

        try {
            foreach (array('old' => 'public', 'hidden' => 'draft', 'new' => 'public') as $side => $status)
                $ids[] = $this->createPost(self::marker("$side $this->token"), 'Text.', 'public', $this->fields($side, $status, count($ids)));

            $this->assertSame('new', $this->neighbours($viewer, 'old')[1]);
            $this->assertSame('old', $this->neighbours($viewer, 'new')[0]);
            $this->assertSame(404, $viewer->get("/?action=view&url=hidden-$this->token")->status);
        } finally {
            foreach ($ids as $id)
                $this->deletePost($id);
        }
    }
}
