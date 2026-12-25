<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/** includes/ajax.php answers a request without an action, or with an array as its action, like one with an unknown action. */
final class AjaxActionTest extends TestCase {
    public function testRequestWithoutAnActionShowsNoWarning(): void {
        $unknown = $this->guest()->post('/includes/ajax.php', ['action' => 'chyrp_test_missing']);

        foreach ([['id' => '1'], ['action' => ''], ['action[]' => 'chyrp_test_missing']] as $fields) {
            $response = $this->guest()->post('/includes/ajax.php', $fields);
            $this->assertSame([], $response->phpErrors());
            $this->assertSame($unknown->status, $response->status);
            $this->assertSame($unknown->body, $response->body);
        }
    }

    public function testRequestWithoutAnActionShowsNoWarningWithComments(): void {
        $restore = $this->setModule('comments', true);

        try {
            $unknown = $this->guest()->post('/includes/ajax.php', ['action' => 'chyrp_test_missing']);
            $this->assertSame([], $unknown->phpErrors());

            foreach ([['id' => '1'], ['action' => ''], ['action[]' => 'chyrp_test_missing']] as $fields) {
                $response = $this->guest()->post('/includes/ajax.php', $fields);
                $this->assertSame([], $response->phpErrors());
                $this->assertSame($unknown->status, $response->status);
                $this->assertSame($unknown->body, $response->body);
            }

            $this->assertSame([], $this->guest()->get('/includes/ajax.php')->phpErrors());
        } finally {
            $restore();
        }
    }
}
