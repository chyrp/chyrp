<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/**
 * The forms for a user's bio, the site's description and an aggregate's post
 * attributes show the stored text exactly as it is, and saving them unchanged
 * keeps it. The forms are read and sent the way a browser does. Posts, pages,
 * comments and theme files have tests of their own.
 */
final class FormBytesTest extends TestCase {
    private const TEXT = 'A &lt;i&gt; &amp;amp; caf&eacute;&nbsp;&#33; "q" \'s\' é 🎉 C:\\notes \\\\server a < b';

    /** The test site's own value where the form doesn't offer it. */
    private const UNLISTED = ['timezone' => 'UTC'];

    /** @return array{string, array<string, string>} The address and the values that the form with the given field sends. */
    private function form(string $path, string $field): array {
        $html = \Dom\HTMLDocument::createFromString($this->page($this->admin(), $path)->body, LIBXML_NOERROR);
        $form = $html->querySelector("[name=\"$field\"]")?->closest('form');
        $this->assertNotNull($form, "There's no form with $field at $path.");

        $values = [];
        foreach ($form->querySelectorAll('input[name], textarea[name], select[name]') as $element) {
            $name = $element->getAttribute('name');
            $type = strtolower((string) $element->getAttribute('type'));
            if ($element->localName == 'textarea')
                $values[$name] = preg_replace('/\r\n|\r|\n/', "\r\n", $element->textContent);
            elseif ($element->localName == 'select')
                $values[$name] = $element->querySelector('option[selected]')?->getAttribute('value') ?? self::UNLISTED[$name] ??
                                 $element->querySelector('option')?->getAttribute('value') ?? '';
            elseif (!in_array($type, ['submit', 'button', 'file']) and (!in_array($type, ['checkbox', 'radio']) or $element->hasAttribute('checked')))
                $values[$name] = $element->getAttribute('value') ?? 'on';
        }
        return [$form->getAttribute('action'), $values];
    }

    private function send(string $action, array $values): void {
        $response = $this->admin()->post(preg_replace('~^https?://[^/]+~', '', $action), $values);
        $this->assertSame(302, $response->status, "Saving at $action failed: ".substr(strip_tags($response->body), 0, 200));
    }

    /** Saves the text, then opens and saves the form unchanged twice. */
    private function assertKept(string $path, string $field, string $text): void {
        [$action, $values] = $this->form($path, $field);
        $this->send($action, [$field => $text] + $values);

        foreach (['first', 'second'] as $round) {
            [$action, $values] = $this->form($path, $field);
            $this->assertSame($text, $values[$field], "$field, the $round time it's opened.");
            $this->send($action, $values);
        }
        $this->assertSame($text, $this->form($path, $field)[1][$field], "$field after saving it unchanged.");
    }

    public function testAUsersBio(): void {
        $id = $this->createUser('chyrptest'.bin2hex(random_bytes(4)), 'Member', true);
        try {
            $this->assertKept("/admin/?action=edit_user&id=$id", 'bio', "\r\n".self::TEXT."\r\n\r\nEnd");
        } finally {
            $this->deleteUser($id);
        }
    }

    public function testTheSitesDescription(): void {
        $path = '/admin/?action=general_settings';
        $before = $this->form($path, 'description')[1]['description'];
        try {
            $this->assertKept($path, 'description', self::TEXT);
        } finally {
            [$action, $values] = $this->form($path, 'description');
            $this->send($action, ['description' => $before] + $values);
        }
        $this->assertSame($before, $this->form($path, 'description')[1]['description']);
    }

    public function testAnAggregatesAttributes(): void {
        $hash = $this->hash();
        $enable = !str_contains($this->page($this->admin(), '/admin/?action=modules')->body, 'action=disable&amp;module=aggregator&amp;');
        if ($enable)
            $this->assertSame(302, $this->admin()->get("/admin/?action=enable&module=aggregator&hash=$hash")->status);

        $name = 'chyrp-test-'.bin2hex(random_bytes(4));
        $added = false;
        try {
            $this->send('/admin/?action=new_aggregate', [
                'hash' => $hash, 'name' => $name, 'url' => 'http://127.0.0.1:1/feed', 'feather' => 'text', 'author' => '1', 'status' => 'draft',
                'data' => "title: 'A &lt;i&gt; &amp;amp; caf&eacute; \"q\"'",
            ]);
            $added = true;

            $path = "/admin/?action=edit_aggregate&id=$name";
            [$action, $first] = $this->form($path, 'data');
            $this->assertStringContainsString('A &lt;i&gt; &amp;amp; caf&eacute; "q"', $first['data']);
            $this->send($action, $first);
            $this->assertSame($first['data'], $this->form($path, 'data')[1]['data']);
        } finally {
            if ($added)
                $this->admin()->post('/admin/?action=destroy_aggregate', ['id' => $name, 'hash' => $hash, 'destroy' => 'indubitably']);
            if ($enable)
                $this->admin()->get("/admin/?action=disable&module=aggregator&hash=$hash");
        }
    }
}
