<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/** includes/ajax.php answers a request without an action like one with an unknown action. */
final class AjaxActionTest extends TestCase {
    public function testRequestWithoutAnActionShowsNoWarning(): void {
        $unknown = $this->guest()->post('/includes/ajax.php', ['action' => 'chyrp_test_missing']);

        foreach ([['id' => '1'], ['action' => '']] as $fields) {
            $response = $this->guest()->post('/includes/ajax.php', $fields);
            $this->assertSame([], $response->phpErrors());
            $this->assertSame($unknown->status, $response->status);
            $this->assertSame($unknown->body, $response->body);
        }
    }
}
