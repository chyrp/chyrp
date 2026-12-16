<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/**
 * EmailBlog's settings never show the saved password, and keep it and the choice about drafts when they're left out.
 * The EmailBlog module is enabled for the test if it isn't, and the test leaves a site that fetches mail alone.
 */
final class EmailBlogSettingsTest extends TestCase {
    private const SETTINGS = '/admin/?action=emailblog_settings';

    private function save(array $fields): void {
        $this->assertSame(302, $this->admin()->post(self::SETTINGS, $fields + [
            'hash' => $this->hash(), 'server' => 'mail.example.test', 'email' => 'example@gmail.com', 'minutes' => '60', 'subjpass' => 'BlogPost',
        ])->status);
    }

    private function drafts(): bool {
        return (bool) preg_match('~id="drafts" checked~', $this->page($this->admin(), self::SETTINGS)->body);
    }

    public function testThePasswordIsNotShownAndTheChoiceIsKept(): void {
        if (str_contains($this->page($this->admin(), '/admin/?action=modules')->body, 'action=disable&amp;module=emailblog&amp;'))
            $this->markTestSkipped('EmailBlog is in use on this site.');

        $this->assertSame(302, $this->admin()->get('/admin/?action=enable&module=emailblog&hash='.$this->hash())->status);
        try {
            $this->assertTrue($this->drafts());
            $this->save(['pass' => 'chyrp-test-marker', 'drafts' => '0']);
            $this->save(['pass' => '']);

            $this->assertFalse($this->drafts());
            $this->assertStringNotContainsString('chyrp-test-marker', $this->page($this->admin(), self::SETTINGS)->body);
            $this->save(['pass' => '', 'drafts' => '1']);
            $this->assertTrue($this->drafts());
        } finally {
            $this->assertSame(302, $this->admin()->get('/admin/?action=disable&module=emailblog&hash='.$this->hash())->status);
        }
    }
}
