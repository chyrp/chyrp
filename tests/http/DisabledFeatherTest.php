<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/** Writing a post with a feather that isn't enabled shows an error page and saves nothing. */
final class DisabledFeatherTest extends TestCase {
    private const MESSAGE = "its feather isn't enabled";

    public function testSubmittingShowsAnError(): void {
        $title = self::marker('disabled feather');
        $fields = ['hash' => $this->hash(), 'title' => $title, 'body' => $title, 'status' => 'public', 'slug' => ''];

        foreach ([['feather' => 'chyrp_test_missing'], ['feather' => ''], ['feather[]' => 'text'], []] as $feather) {
            $response = $this->admin()->post('/admin/?action=add_post', $fields + $feather);
            $this->assertCleanResponse($response, 400);
            $this->assertStringContainsString(self::MESSAGE, html_entity_decode($response->body, ENT_QUOTES));
        }

        $list = $this->page($this->admin(), '/admin/?action=manage_posts&query='.self::token($title));
        $this->assertDoesNotMatchRegularExpression('~<tr id="post_\d+"~', $list->body, 'A post was saved.');
    }

    public function testWritePageShowsAnError(): void {
        $response = $this->page($this->admin(), '/admin/?action=write_post&feather=chyrp_test_missing', 400);
        $this->assertStringContainsString(self::MESSAGE, html_entity_decode($response->body, ENT_QUOTES));
        $this->page($this->admin(), '/admin/?action=write_post&feather=text');
    }
}
