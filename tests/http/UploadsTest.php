<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/** File names of uploads posted to the Audio, File and Photo feathers (needs admin credentials). */
final class UploadsTest extends TestCase
{
    public function testPostedFileNameMustStayInsideUploads(): void
    {
        $write = $this->page($this->admin(), "/admin/?action=write_post")->body;
        $feathers = array_values(array_filter(["audio", "file", "photo"], fn($name) => str_contains($write, "feather=$name")));
        if (!$feathers)
            $this->markTestSkipped("Needs the Audio, File or Photo feather enabled.");

        foreach ($feathers as $feather) {
            $title = self::marker("$feather upload name");
            $now = date("Y-m-d H:i:s");
            $response = $this->admin()->post("/admin/?action=add_post", [
                "feather" => $feather, "hash" => $this->hash(), "title" => $title,
                "filename" => "../chyrp-test-".bin2hex(random_bytes(4)).".txt", "caption" => "", "description" => "",
                "status" => "public", "slug" => "", "created_at" => $now, "original_time" => $now, "trackbacks" => "",
            ]);

            $this->assertNotSame(302, $response->status, "The $feather feather accepted a file name outside uploads/.");
            $this->assertStringContainsString("Invalid file name.", $response->body);

            $list = $this->page($this->admin(), "/admin/?action=manage_posts")->body;
            $this->assertDoesNotMatchRegularExpression('~<tr id="post_\d+"[^>]*>\s*<td class="main"><a [^>]*>[^<]*'.preg_quote(self::token($title), "~").'~',
                                                       $list, "The $feather feather created a post with a file name outside uploads/.");
        }
    }
}
