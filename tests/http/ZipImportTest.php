<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\CraftedZip;
use Chyrp\Tests\Response;
use Chyrp\Tests\TestCase;

/**
 * Import → Chyrp takes the .zip that Export makes as well as its separate
 * files, imports groups, users, posts and pages from it, and refuses zip
 * files it can't read with a plain message (#845, needs admin credentials).
 */
final class ZipImportTest extends TestCase {
    private function import(array $files): Response {
        $this->page($this->admin(), '/admin/?action=import');
        $fields = ['hash' => $this->hash(), 'media_url' => ''];
        foreach ($files as $field => [$content, $name])
            $fields[$field] = new \CURLStringFile($content, $name, 'application/octet-stream');
        return $this->admin()->post('/admin/?action=import_chyrp', $fields);
    }

    /** The message shown in Import's Chyrp row after an import, as text. */
    private function message(Response $response): string {
        $this->assertSame([], $response->phpErrors());
        $this->assertSame(302, $response->status, 'The import did not redirect: '.substr(strip_tags($response->body), 0, 300));
        $page = $this->admin()->follow($response);
        $this->assertSame([], $page->phpErrors());

        $document = new \DOMDocument();
        @$document->loadHTML('<?xml encoding="utf-8">'.$page->body);
        $messages = (new \DOMXPath($document))->query("//details[@id='import-chyrp']//p[contains(@class, 'message')]");
        $this->assertCount(1, $messages, "There isn't one message in the Chyrp row.");
        return trim(preg_replace('/\s+/', ' ', $messages->item(0)->textContent));
    }

    private function export(array $fields): string {
        $response = $this->admin()->post('/admin/?action=export', $fields);
        $this->assertSame(200, $response->status, "The export didn't download.");
        $this->assertStringStartsWith("PK\x03\x04", $response->body, "The export isn't a zip file.");
        return $response->body;
    }

    private function rowId(string $type, string $text): ?int {
        $list = $this->page($this->admin(), "/admin/?action=manage_{$type}s")->body;
        return preg_match('~<tr id="'.$type.'_(\d+)"(?:(?!</tr>).)*'.preg_quote($text, '~').'~s', $list, $m) ? (int) $m[1] : null;
    }

    public function testTheExportZipComesBackWithEveryPart(): void {
        $marker = self::marker('zip round trip');
        $token = self::token($marker);
        $group = "Chyrp test group $token";
        $login = "chyrp-test-$token";

        $this->createGroup($group, ['view_site']);
        $this->createUser($login, $group, true);
        $post = $this->createPost("$marker post", "Body $token");
        $page = $this->createPage("$marker page", "Body $token");

        $zip = $this->export(['posts' => 'on', 'filter_posts' => "id:$post",
                              'pages' => 'on', 'filter_pages' => "id:$page",
                              'groups' => 'on', 'filter_groups' => $token,
                              'users' => 'on', 'filter_users' => $login]);

        $this->deletePost($post);
        $this->deletePage($page);
        $this->deleteUser($this->rowId('user', $login));
        $this->deleteGroup($this->rowId('group', $group));

        try {
            $this->assertSame('Imported 1 group, 1 user, 1 post, and 1 page from Chyrp.',
                              $this->message($this->import(['zip_file' => [$zip, 'chyrp-export.zip']])));
            $this->assertNotNull($this->rowId('group', $group), 'The group is missing after the import.');
            $this->assertNotNull($this->rowId('user', $login), 'The user is missing after the import.');
            $this->assertStringContainsString("Body $token", $this->page($this->admin(), '/admin/?action=edit_post&id='.$this->findId('post', "$marker post"))->body);
            $this->assertStringContainsString("Body $token", $this->page($this->admin(), '/admin/?action=edit_page&id='.$this->findId('page', "$marker page"))->body);
        } finally {
            foreach (['post' => "$marker post", 'page' => "$marker page"] as $type => $title)
                if (preg_match('~<tr id="'.$type.'_(\d+)"~', $this->page($this->admin(), "/admin/?action=manage_{$type}s&query=$token")->body, $m))
                    $type == 'post' ? $this->deletePost((int) $m[1]) : $this->deletePage((int) $m[1]);
            if ($id = $this->rowId('user', $login))
                $this->deleteUser($id);
            if ($id = $this->rowId('group', $group))
                $this->deleteGroup($id);
        }
    }

    public function testAZipWithSomePartsImportsThoseParts(): void {
        $marker = self::marker('zip pages only');
        $token = self::token($marker);
        $page = $this->createPage($marker, "Body $token");
        $zip = $this->export(['pages' => 'on', 'filter_pages' => "id:$page"]);
        $this->deletePage($page);

        try {
            $this->assertSame('Imported 1 page from Chyrp.', $this->message($this->import(['zip_file' => [$zip, 'pages.zip']])));
        } finally {
            if (preg_match('~<tr id="page_(\d+)"~', $this->page($this->admin(), "/admin/?action=manage_pages&query=$token")->body, $m))
                $this->deletePage((int) $m[1]);
        }
    }

    public function testZipFilesThatCantBeReadAreRefused(): void {
        $atom = '<?xml version="1.0" encoding="utf-8"?><feed xmlns="http://www.w3.org/2005/Atom"><generator>Chyrp</generator></feed>';

        foreach (['not a zip' => ['Just some text.', 'The .zip file is damaged, or it isn\'t a zip file.'],
                  'too large' => [CraftedZip::build([['name' => 'posts.atom', 'content' => 'x', 'length' => 0xFFFFFFF0]]),
                                  'posts.atom in the .zip file is too large to import.'],
                  'encrypted' => [CraftedZip::build([['name' => 'posts.atom', 'content' => $atom, 'flags' => 1]]),
                                  'The .zip file is encrypted. Export the site again and import that file.'],
                  'outside'   => [CraftedZip::build([['name' => '../posts.atom', 'content' => $atom],
                                                     ['name' => 'export/pages.atom', 'content' => $atom],
                                                     ['name' => 'users.yaml', 'content' => '/etc/passwd', 'attributes' => 0120777 << 16]]),
                                  'The .zip file holds none of the files that Export makes.']] as $case => [$zip, $message])
            $this->assertSame($message, $this->message($this->import(['zip_file' => [$zip, 'export.zip']])), $case);
    }

    public function testTheZipOrTheFilesNotBoth(): void {
        $writer = CraftedZip::build([['name' => 'pages.atom', 'content' => 'x']]);
        $this->assertSame('Choose the .zip file or the separate files, not both.',
                          $this->message($this->import(['zip_file' => [$writer, 'export.zip'], 'pages_file' => ['x', 'pages.atom']])));
    }
}
