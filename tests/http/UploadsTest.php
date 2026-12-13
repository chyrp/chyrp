<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/** File names of uploads posted to the Audio, File and Photo feathers (needs admin credentials). */
final class UploadsTest extends TestCase
{
    public function testFilePostsRefuseScripts(): void
    {
        if (!str_contains($this->page($this->admin(), '/admin/?action=write_post')->body, 'feather=file'))
            $this->markTestSkipped('Needs the File feather enabled.');

        $script = tempnam(sys_get_temp_dir(), 'chyrp');
        file_put_contents($script, 'not a script');
        $token = 'chyrp-test-'.bin2hex(random_bytes(4));
        $now = date('Y-m-d H:i:s');

        foreach (["$token.php", "$token.phtml", '.htaccess', "$token.xml", "$token.svg", "$token.html"] as $name) {
            $response = $this->admin()->post('/admin/?action=add_post', [
                'feather' => 'file', 'hash' => $this->hash(), 'title' => self::marker('script upload'),
                'filename' => new \CURLFile($script, 'text/plain', $name), 'caption' => '',
                'status' => 'draft', 'slug' => '', 'created_at' => $now, 'original_time' => $now, 'trackbacks' => '',
            ]);
            $this->assertNotSame(302, $response->status, "A File post accepted \"$name\".");
        }
        unlink($script);

        $this->page($this->guest(), "/uploads/$token.php", 404);
    }

    public function testEditingAFilePostWithAndWithoutAReplacement(): void
    {
        if (!str_contains($this->page($this->admin(), '/admin/?action=write_post')->body, 'feather=file'))
            $this->markTestSkipped('Needs the File feather enabled.');

        $file = tempnam(sys_get_temp_dir(), 'chyrp');
        $title = self::marker('replace file');
        $token = self::token($title);
        $now = date('Y-m-d H:i:s');
        $fields = [
            'hash' => $this->hash(), 'title' => $title, 'caption' => '', 'status' => 'public',
            'slug' => '', 'created_at' => $now, 'original_time' => $now, 'trackbacks' => '',
        ];

        try {
            file_put_contents($file, 'original');
            $response = $this->admin()->post('/admin/?action=add_post', $fields + [
                'feather' => 'file', 'filename' => new \CURLFile($file, 'text/plain', "$token-old.txt"),
            ]);
            $this->assertSame(302, $response->status);
            $id = $this->findId('post', $title);
            $this->assertSame('original', $this->page($this->guest(), "/uploads/$token-old.txt")->body);

            $fields['id'] = (string) $id;
            file_put_contents($file, 'replacement');
            $response = $this->admin()->post('/admin/?action=update_post', $fields + [
                'filename' => new \CURLFile($file, 'text/plain', "$token-new.txt"),
            ]);
            $this->assertSame(302, $response->status);
            $this->assertSame('replacement', $this->page($this->guest(), "/uploads/$token-new.txt")->body);
            $this->page($this->guest(), "/uploads/$token-old.txt", 404);

            $fields['caption'] = 'Updated caption';
            $this->assertSame(302, $this->admin()->post('/admin/?action=update_post', $fields)->status);
            $guest = $this->guest();
            $view = $guest->follow($guest->get("/?action=id&id=$id"));
            $this->assertCleanResponse($view);
            $this->assertStringContainsString('Updated caption', $view->body);
            $this->assertStringContainsString("$token-new.txt", $view->body);
            $this->page($this->guest(), "/uploads/$token-new.txt");
        } finally {
            unlink($file);
            if (isset($id))
                $this->deletePost($id);
        }
    }

    public function testFromUrlRefusesInternalAddresses(): void
    {
        if (!str_contains($this->page($this->admin(), '/admin/?action=write_post')->body, 'feather=file'))
            $this->markTestSkipped('Needs the File feather enabled.');

        foreach (['http://127.0.0.1/robots.txt', 'http://169.254.169.254/latest/meta-data/x.json', 'file:///etc/passwd.txt'] as $url) {
            $title = self::marker('from url');
            $now = date('Y-m-d H:i:s');
            $response = $this->admin()->post('/admin/?action=add_post', [
                'feather' => 'file', 'hash' => $this->hash(), 'title' => $title, 'from_url' => $url, 'caption' => '',
                'status' => 'draft', 'slug' => '', 'created_at' => $now, 'original_time' => $now, 'trackbacks' => '',
            ]);
            $this->assertNotSame(302, $response->status, "A File post was copied from $url.");
            $this->assertStringContainsString("Couldn't copy the file. Files can only be copied from public web addresses.", $response->body);
        }
    }

    public function testRefusedCopyKeepsThePhoto(): void
    {
        if (!str_contains($this->page($this->admin(), '/admin/?action=write_post')->body, 'feather=photo'))
            $this->markTestSkipped('Needs the Photo feather enabled.');

        $png = tempnam(sys_get_temp_dir(), 'chyrp');
        file_put_contents($png, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));
        $token = 'chyrp-test-'.bin2hex(random_bytes(4));
        $title = self::marker('photo copy');
        $now = date('Y-m-d H:i:s');
        $response = $this->admin()->post('/admin/?action=add_post', [
            'feather' => 'photo', 'hash' => $this->hash(), 'title' => $title,
            'photo' => new \CURLFile($png, 'image/png', "$token.png"), 'caption' => '',
            'status' => 'public', 'slug' => '', 'created_at' => $now, 'original_time' => $now, 'trackbacks' => '',
        ]);
        unlink($png);
        $this->assertSame(302, $response->status, "The photo wasn't saved.");

        $list = $this->page($this->admin(), '/admin/?action=manage_posts')->body;
        preg_match('~<tr id="post_(\d+)"[^>]*>\s*<td class="main"><a [^>]*>[^<]*'.preg_quote(self::token($title), '~').'~', $list, $m);
        $this->assertNotEmpty($m, "The post isn't in Manage Posts.");
        $id = (int) $m[1];

        $response = $this->admin()->post('/admin/?action=update_post', [
            'id' => (string) $id, 'hash' => $this->hash(), 'title' => $title, 'caption' => '',
            'from_url' => "http://127.0.0.1/$token.png", 'status' => 'public', 'slug' => '', 'trackbacks' => '',
        ]);
        $this->assertNotSame(302, $response->status, 'The photo was replaced from http://127.0.0.1/.');
        $this->page($this->guest(), "/uploads/$token.png");

        $this->deletePost($id);
        $this->page($this->guest(), "/uploads/$token.png", 404);
    }

    public function testPostsOnlyGetFilesTheyUpload(): void
    {
        $write = $this->page($this->admin(), '/admin/?action=write_post')->body;
        $feathers = array_values(array_filter(['audio', 'file', 'photo'], fn($name) => str_contains($write, "feather=$name")));
        if (!$feathers)
            $this->markTestSkipped('Needs the Audio, File or Photo feather enabled.');

        foreach ($feathers as $feather)
            foreach (['../chyrp-test-'.bin2hex(random_bytes(4)).'.txt', 'chyrp-test-'.bin2hex(random_bytes(4)).'.jpg'] as $name) {
                $title = self::marker("$feather upload name");
                $now = date('Y-m-d H:i:s');
                $response = $this->admin()->post('/admin/?action=add_post', [
                    'feather' => $feather, 'hash' => $this->hash(), 'title' => $title,
                    'filename' => $name, 'caption' => '', 'description' => '',
                    'status' => 'public', 'slug' => '', 'created_at' => $now, 'original_time' => $now, 'trackbacks' => '',
                ]);

                $this->assertNotSame(302, $response->status, "The $feather feather accepted the posted file name \"$name\".");

                $list = $this->page($this->admin(), '/admin/?action=manage_posts')->body;
                $this->assertDoesNotMatchRegularExpression('~<tr id="post_\d+"[^>]*>\s*<td class="main"><a [^>]*>[^<]*'.preg_quote(self::token($title), '~').'~',
                                                           $list, "The $feather feather created a post from a posted file name.");
            }
    }
}
