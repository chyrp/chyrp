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
}
