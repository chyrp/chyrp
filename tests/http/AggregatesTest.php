<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/**
 * Manage Aggregates is only for users who may manage aggregates. The
 * Aggregator module is enabled for the test if it isn't.
 */
final class AggregatesTest extends TestCase {
    private bool $enabled_here = false;

    protected function setUp(): void {
        if (str_contains($this->page($this->admin(), '/admin/?action=modules')->body, 'action=disable&amp;module=aggregator&amp;'))
            return;

        $response = $this->admin()->get('/admin/?action=enable&module=aggregator&hash='.$this->hash());
        $this->assertSame(302, $response->status, "The Aggregator module couldn't be enabled.");
        $this->enabled_here = true;
    }

    protected function tearDown(): void {
        if ($this->enabled_here)
            $this->assertSame(302, $this->admin()->get('/admin/?action=disable&module=aggregator&hash='.$this->hash())->status,
                              "The Aggregator module couldn't be disabled again.");
    }

    public function testManageAggregatesNeedsAnAggregatePermission(): void {
        $token = bin2hex(random_bytes(4));
        $group = $this->createGroup("Chyrp test writers $token", ['view_site', 'add_post']);
        $password = bin2hex(random_bytes(8));
        $user = $this->createUser("chyrp-test-$token", "Chyrp test writers $token", true, $password);
        try {
            $response = $this->login("chyrp-test-$token", $password)->get('/admin/?action=manage_aggregates');
            $this->assertSame(403, $response->status, 'Someone who may not manage aggregates opened Manage Aggregates.');
        } finally {
            $this->deleteUser($user);
            $this->deleteGroup($group);
        }
    }

    public function testFunctionsThatCannotBeCalledAreShown(): void {
        $add = fn(string $name, string $data) => $this->admin()->post('/admin/?action=new_aggregate', [
            'name' => $name, 'url' => 'http://localhost/', 'feather' => 'text', 'author' => '1', 'status' => 'draft',
            'data' => $data, 'hash' => $this->hash(),
        ]);
        $names = [self::marker('aggregate'), self::marker('aggregate')];
        try {
            $this->assertSame(302, $add($names[0], "title: call:strip_tags(feed[title])\nbody: description")->status);
            $this->assertStringNotContainsString("The aggregate \"$names[0]\" uses", $this->page($this->admin(), '/admin/?action=manage_aggregates')->body);

            $this->assertSame(302, $add($names[1], "title: call:strrev(feed[title])\nbody: call:strip_tags(feed[description])")->status);
            $body = $this->page($this->admin(), '/admin/?action=manage_aggregates')->body;
            $this->assertStringContainsString("The aggregate \"$names[1]\" uses functions that can't be called: strrev.", $body);
            $this->assertStringNotContainsString("The aggregate \"$names[0]\" uses", $body);
        } finally {
            foreach ($names as $name)
                $this->admin()->post('/admin/?action=destroy_aggregate', [
                    'id' => $name, 'destroy' => 'indubitably', 'delete_posts' => '', 'hash' => $this->hash(),
                ]);
        }
    }

    public function testNamesAndAddressesStayText(): void {
        $name = self::marker('aggregate').' "R&D" <b>';
        $save = ['url' => 'http://localhost/"><i>', 'feather' => 'text', 'author' => '1', 'status' => 'draft', 'data' => 'title: title', 'hash' => $this->hash()];
        $this->assertSame(302, $this->admin()->post('/admin/?action=new_aggregate', ['name' => $name] + $save)->status);
        try {
            $body = $this->page($this->admin(), '/admin/?action=manage_aggregates')->body;
            $this->assertStringContainsString('&quot;R&amp;D&quot; &lt;b&gt;', $body);
            $this->assertStringNotContainsString('"R&D" <b>', $body);
            $this->assertStringContainsString("The source URL isn't a public web address", $body);
            $this->assertStringNotContainsString('<i>', $body);

            $body = $this->page($this->admin(), '/admin/?action=delete_aggregate&id='.rawurlencode($name))->body;
            $this->assertStringContainsString('http://localhost/&quot;&gt;&lt;i&gt;', $body);
        } finally {
            $this->admin()->post('/admin/?action=destroy_aggregate', ['id' => $name, 'destroy' => 'indubitably', 'delete_posts' => '', 'hash' => $this->hash()]);
        }
    }

    public function testAFeedThatCannotBeReadIsShown(): void {
        $name = self::marker('aggregate');
        $this->assertSame(302, $this->admin()->post('/admin/?action=new_aggregate', [
            'name' => $name, 'url' => self::baseUrl().'/?action=feed', 'feather' => 'text', 'author' => '1', 'status' => 'draft',
            'data' => 'title: title', 'hash' => $this->hash(),
        ])->status);
        try {
            $this->page($this->guest(), '/');
            $this->assertStringContainsString("The feed of the aggregate \"$name\" couldn't be read.", $this->page($this->admin(), '/admin/?action=manage_aggregates')->body);
        } finally {
            $this->admin()->post('/admin/?action=destroy_aggregate', ['id' => $name, 'destroy' => 'indubitably', 'delete_posts' => '', 'hash' => $this->hash()]);
        }
    }

    public function testUnknownAggregatesShowAnError(): void {
        foreach (['edit_aggregate', 'delete_aggregate'] as $action)
            foreach (['&id='.urlencode('<b data-marker="1">'), '&id[]=1'] as $id) {
                $response = $this->admin()->get("/admin/?action=$action$id");
                $this->assertSame([], $response->phpErrors(), "$action$id");
                $this->assertStringContainsString('Aggregate not found.', $response->body);
                $this->assertStringNotContainsString('data-marker', $response->body);
            }
    }
}
