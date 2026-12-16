<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\Response;
use Chyrp\Tests\TestCase;

/**
 * After the first feather is disabled, Write opens on the next one with its
 * own options. The feathers and their order are put back afterwards.
 */
final class FirstFeatherTest extends TestCase {
    private const OPTIONS = ['photo' => 'option[alt_text]', 'file' => 'option[source]', 'audio' => 'from_url'];

    /** @return string[] The enabled feathers in their order. */
    private function feathers(): array {
        preg_match_all('~id="list_feathers\[([^\]]+)\]"~', $this->page($this->admin(), '/admin/?action=write_post')->body, $m);
        return $m[1];
    }

    private function toggle(string $action, string $feather): void {
        $response = $this->admin()->get("/admin/?action=$action&feather=$feather&hash=".$this->hash());
        $this->assertSame(302, $response->status, "Couldn't $action $feather.");
    }

    private function order(array $feathers): Response {
        $fields = ['action' => 'reorder_feathers', 'hash' => $this->hash()];
        foreach (array_values($feathers) as $index => $feather)
            $fields["list[$index]"] = "feathers[$feather]";
        return $this->admin()->post('/includes/ajax.php', $fields);
    }

    public function testWriteOpensOnTheNewFirstFeather(): void {
        $this->page($this->admin(), '/admin/?action=write_post');
        $before = $this->feathers();
        $this->assertContains('text', $before, 'The Text feather has to be enabled.');

        try {
            foreach (self::OPTIONS as $feather => $option) {
                if (!in_array($feather, $this->feathers()))
                    $this->toggle('enable', $feather);

                $others = array_diff($this->feathers(), ['text', $feather]);
                $this->order(['text', $feather, ...$others]);
                $this->assertSame(['text', $feather], array_slice($this->feathers(), 0, 2));

                $this->toggle('disable', 'text');
                $write = $this->page($this->admin(), '/admin/?action=write_post');
                $this->assertStringContainsString('name="'.$option.'"', $write->body, "Write opens on $feather without its options.");
                $this->toggle('enable', 'text');
            }
        } finally {
            $now = $this->feathers();
            foreach (array_diff($before, $now) as $feather)
                $this->toggle('enable', $feather);
            foreach (array_diff($now, $before) as $feather)
                $this->toggle('disable', $feather);
            $this->order($before);
        }
        $this->assertSame($before, $this->feathers());
    }
}
