<?php

namespace Chyrp\Tests;

use PHPUnit\Framework\Attributes\After;

/**
 * Base class for HTTP tests against a running Chyrp install (see phpunit.xml).
 * Everything a test creates is named with a unique marker and deleted afterwards.
 */
abstract class TestCase extends \PHPUnit\Framework\TestCase {
    private static ?Client $admin = null;
    private static ?string $hash = null;

    /** @var array<int, array{string, int}> [type, id] of everything created, for cleanup. */
    private static array $created = [];

    /** @var string[] Names of the files in uploads/ to delete after the test. */
    private array $uploads = [];

    /** Whether XML-RPC support was on before the test changed it. */
    private ?bool $xmlrpc_before = null;

    /** Fails every test of the class before it runs when CHYRP_TEST_URL is not set. */
    public static function setUpBeforeClass(): void {
        self::baseUrl();
    }

    /** The site under test, from CHYRP_TEST_URL; the test fails without it, before sending a request. */
    protected static function baseUrl(): string {
        $url = rtrim((string) getenv('CHYRP_TEST_URL'), '/');
        if ($url === '')
            self::fail('CHYRP_TEST_URL is not set. Run the HTTP tests with `ddev chyrp-test`, or on a site made with tests/site.sh.');
        return $url;
    }

    /** A fresh, logged-out session. */
    protected function guest(): Client {
        return new Client(self::baseUrl());
    }

    /** A logged-in administrator session (shared per run); skips the test without credentials. */
    protected function admin(): Client {
        $login = getenv('CHYRP_TEST_LOGIN');
        $password = getenv('CHYRP_TEST_PASSWORD');
        if (!$login or $password === false)
            $this->markTestSkipped('Set CHYRP_TEST_LOGIN and CHYRP_TEST_PASSWORD to run admin tests.');

        if (self::$admin === null) {
            $client = new Client(self::baseUrl());
            $client->get('/?action=login');
            $response = $client->post('/?action=login', ['login' => $login, 'password' => $password, 'submit' => '1']);
            if ($response->status !== 302)
                $this->fail("Logging in as $login failed (HTTP {$response->status}).");
            self::$admin = $client;
        }
        return self::$admin;
    }

    /** The security hash that forms must send back: the admin's, or the one a form on $path shows $client. */
    protected function hash(?Client $client = null, string $path = '/admin/?action=write_post'): string {
        if ($client !== null)
            return $this->page($client, $path)->inputValue('hash') ?? $this->fail("No security hash on $path.");

        if (self::$hash === null)
            self::$hash = $this->page($this->admin(), $path)->inputValue('hash')
                ?? $this->fail('No security hash on the write page.');

        return self::$hash;
    }

    /** A unique, recognisable name for things a test creates; it ends in a random token. */
    protected static function marker(string $label): string {
        return 'Chyrp test '.$label.' '.bin2hex(random_bytes(4));
    }

    /**
     * The random token at the end of a marker. Use it to find a title in HTML: themes may
     * change the spacing of titles (e.g. a non-breaking space before the last word).
     */
    protected static function token(string $marker): string {
        return substr($marker, strrpos($marker, ' ') + 1);
    }

    /** GETs a page and checks it is a clean 200: the expected status and no PHP errors. */
    protected function page(Client $client, string $path, int $status = 200): Response {
        $response = $client->get($path);
        $this->assertCleanResponse($response, $status);
        return $response;
    }

    /** Searches the site, following the redirect to the search's own address when clean URLs are on. */
    protected function searchPage(Client $client, string $query): Response {
        $response = $client->get('/?action=search&query='.rawurlencode($query));
        if (str_contains((string) $response->header('location'), '/search/'))
            $response = $client->follow($response);

        $this->assertCleanResponse($response);
        return $response;
    }

    protected function assertCleanResponse(Response $response, int $status = 200): void {
        $this->assertSame($status, $response->status, "Unexpected HTTP status for {$response->url}");
        $this->assertSame([], $response->phpErrors(), "PHP errors in {$response->url}");
    }

    /** The feed addresses of a post that $client can't see or that doesn't exist all show the whole 404 page. */
    protected function assertNoFeed(Client $client, string $slug): void {
        $date = date('/Y/m/d/');
        foreach (["/?action=view&url=$slug&feed", "$date$slug/feed/", "$date$slug/feed/Title/"] as $address) {
            $response = $this->page($client, $address, 404);
            $this->assertStringContainsString('text/html', (string) $response->header('content-type'), "$address isn't a page.");
            $this->assertStringContainsString('</html>', $response->body, "$address isn't a whole page.");
        }
    }

    /** Enables or disables a module, and returns a function that changes it back. */
    protected function setModule(string $module, bool $on): \Closure {
        $enabled = str_contains($this->page($this->admin(), '/admin/?action=modules')->body, "action=disable&amp;module=$module&amp;");
        $set = function (bool $on) use ($module) {
            $action = $on ? 'enable' : 'disable';
            $response = $this->admin()->get("/admin/?action=$action&module=$module&hash=".$this->hash());
            $this->assertSame(302, $response->status, "Couldn't $action the $module module.");
        };

        if ($enabled === $on)
            return function () {};

        $set($on);
        return fn() => $set($enabled);
    }

    /** Turns XML-RPC support on or off in the content settings; it's set back after the test. */
    protected function setXmlRpc(bool $on): void {
        $form = new \DOMDocument();
        @$form->loadHTML('<?xml encoding="utf-8">'.$this->page($this->admin(), '/admin/?action=content_settings')->body);
        $xpath = new \DOMXPath($form);

        $fields = [];
        foreach ($xpath->query('//form[@id="content_settings"]//input[@type="checkbox"][@checked]') as $input)
            $fields[$input->getAttribute('name')] = 'on';
        foreach ($xpath->query('//form[@id="content_settings"]//input[not(@type="checkbox")]') as $input)
            $fields[$input->getAttribute('name')] = $input->getAttribute('value');
        foreach ($xpath->query('//form[@id="content_settings"]//select') as $select)
            $fields[$select->getAttribute('name')] = $xpath->evaluate('string(.//option[@selected]/@value)', $select);

        $before = isset($fields['enable_xmlrpc']);
        if ($before === $on)
            return;

        unset($fields['enable_xmlrpc']);
        $response = $this->admin()->post('/admin/?action=content_settings', $fields + ($on ? ['enable_xmlrpc' => 'on'] : []));
        $this->assertSame(302, $response->status, "XML-RPC support couldn't be turned ".($on ? 'on.' : 'off.'));
        $this->xmlrpc_before ??= $before;
    }

    #[After]
    protected function restoreXmlRpc(): void {
        if ($this->xmlrpc_before !== null)
            $this->setXmlRpc($this->xmlrpc_before);

        $this->xmlrpc_before = null;
    }

    /** Uploads a file with XML-RPC's metaWeblog.newMediaObject and returns the parsed response (faults included). */
    protected function uploadMediaOverXmlRpc(string $name, string $bits): \SimpleXMLElement {
        $login = getenv('CHYRP_TEST_LOGIN');
        $password = getenv('CHYRP_TEST_PASSWORD');
        if (!$login or $password === false)
            $this->markTestSkipped('Set CHYRP_TEST_LOGIN and CHYRP_TEST_PASSWORD to run admin tests.');

        $this->setXmlRpc(true);
        $xml = '<?xml version="1.0"?><methodCall><methodName>metaWeblog.newMediaObject</methodName><params>'.
               '<param><value><string>1</string></value></param>'.
               '<param><value><string>'.htmlspecialchars($login).'</string></value></param>'.
               '<param><value><string>'.htmlspecialchars($password).'</string></value></param>'.
               '<param><value><struct>'.
               '<member><name>name</name><value><string>'.htmlspecialchars($name).'</string></value></member>'.
               '<member><name>bits</name><value><base64>'.base64_encode($bits).'</base64></value></member>'.
               '</struct></value></param></params></methodCall>';

        $response = $this->guest()->postRaw('/includes/xmlrpc.php', $xml, 'text/xml');
        $this->assertSame(200, $response->status);
        $parsed = @simplexml_load_string($response->body);
        $this->assertNotFalse($parsed, 'Not an XML-RPC response: '.substr($response->body, 0, 200));
        foreach ($parsed->xpath("//member[name='url']/value/string") as $url)
            $this->deleteUploadAfterwards(basename((string) $url));
        return $parsed;
    }

    protected function deleteUploadAfterwards(string $name): void {
        $this->uploads[] = $name;
    }

    /** Chyrp deletes an avatar's file with its user, so each file is made the avatar of a user who is then deleted. */
    #[After]
    protected function deleteUploads(): void {
        $uploads = $this->uploads;
        $this->uploads = [];

        $users = array_map(fn($name) => $this->importUserWithAvatar('chyrptest'.bin2hex(random_bytes(4)), $name), $uploads);
        array_map($this->deleteUser(...), $users);
        foreach ($uploads as $name)
            $this->page($this->guest(), "/uploads/$name", 404);
    }

    /**
     * Creates a text post as the admin and returns its id.
     *
     * @param array<string, string> $fields More fields for the form, e.g. 'option[comment_status]'.
     */
    protected function createPost(string $title, string $body, string $status = 'public', array $fields = []): int {
        $now = date('Y-m-d H:i:s');
        $response = $this->admin()->post('/admin/?action=add_post', $fields + [
            'feather' => 'text', 'hash' => $this->hash(), 'title' => $title, 'body' => $body, 'slug' => '',
            'status' => $status, 'created_at' => $now, 'original_time' => $now, 'trackbacks' => '',
        ]);
        $this->assertSame(302, $response->status, "Creating post \"$title\" didn't redirect.");
        return $this->remember('post', $this->findId('post', $title));
    }

    /** Creates a page as the admin and returns its id. */
    protected function createPage(string $title, string $body, bool $in_list = true, bool $is_public = true): int {
        $fields = [
            'hash' => $this->hash(), 'title' => $title, 'body' => $body, 'parent_id' => '0',
            'public' => 'on', 'show_in_list' => 'on', 'slug' => '',
        ];
        if (!$in_list)
            unset($fields['show_in_list']);
        if (!$is_public)
            unset($fields['public']);

        $response = $this->admin()->post('/admin/?action=add_page', $fields);
        $this->assertSame(302, $response->status, "Creating page \"$title\" didn't redirect.");
        return $this->remember('page', $this->findId('page', $title));
    }

    /** A logged-in session for another user. */
    protected function login(string $login, string $password): Client {
        $client = new Client(self::baseUrl());
        $client->get('/?action=login');
        $response = $client->post('/?action=login', ['login' => $login, 'password' => $password, 'submit' => '1']);
        $this->assertSame(302, $response->status, "Logging in as $login failed.");
        return $client;
    }

    /** @param string[] $permissions */
    protected function createGroup(string $name, array $permissions): int {
        $fields = ['hash' => $this->hash(), 'name' => $name];
        foreach ($permissions as $permission)
            $fields["permissions[$permission]"] = 'on';
        $response = $this->admin()->post('/admin/?action=add_group', $fields);
        $this->assertSame(302, $response->status, "Adding group \"$name\" didn't redirect.");

        preg_match('~<option value="(\d+)">'.preg_quote($name, '~').'</option>~',
                   $this->page($this->admin(), '/admin/?action=new_user')->body, $m);
        $this->assertNotEmpty($m, "Group \"$name\" isn't in New User.");
        return $this->remember('group', (int) $m[1]);
    }

    /** Changes what guests may do, and returns a function that changes it back. */
    protected function changeGuests(array $add, array $remove = []): \Closure {
        preg_match('~<select name="guest_group".*?</select>~s', $this->page($this->admin(), '/admin/?action=user_settings')->body, $select);
        $this->assertSame(1, preg_match('~<option value="(\d+)" selected[^>]*>([^<]*)</option>~', $select[0] ?? '', $group), 'User Settings shows no guest group.');
        $name = html_entity_decode($group[2], ENT_QUOTES);
        $form = $this->page($this->admin(), "/admin/?action=edit_group&id=$group[1]")->body;
        preg_match_all('~name="permissions\[(\w+)\]"[^>]* checked="checked"~', $form, $before);

        $save = function(array $permissions) use ($group, $name): void {
            $fields = ['hash' => $this->hash(), 'id' => $group[1], 'name' => $name];
            foreach ($permissions as $permission)
                $fields["permissions[$permission]"] = 'on';
            $this->assertSame(302, $this->admin()->post('/admin/?action=update_group', $fields)->status, "The guest group couldn't be changed.");
        };
        $save(array_diff(array_merge($before[1], $add), $remove));

        return fn() => $save($before[1]);
    }

    protected function deleteGroup(int $id): void {
        $this->destroy('group', $id);
    }

    /** Creates a user as the admin, in the group with the given name, and returns the user's id. */
    protected function createUser(string $login, string $group, bool $approved, ?string $password = null, ?string $email = null): int {
        preg_match('~<option value="(\d+)">'.preg_quote($group, '~').'</option>~',
                   $this->page($this->admin(), '/admin/?action=new_user')->body, $m);
        $this->assertNotEmpty($m, "There's no group \"$group\" in New User.");

        $password ??= bin2hex(random_bytes(8));
        $fields = [
            'hash' => $this->hash(), 'login' => $login, 'password1' => $password, 'password2' => $password,
            'email' => $email ?? "$login@example.test", 'full_name' => '', 'bio' => '', 'website' => '',
            'group' => $m[1], 'approved' => 'on',
        ];
        if (!$approved)
            unset($fields['approved']);

        $response = $this->admin()->post('/admin/?action=add_user', $fields);
        $this->assertSame(302, $response->status, "Adding user \"$login\" didn't redirect.");

        preg_match('~<tr id="user_(\d+)"[^>]*>\s*<td class="main">\s*<div>\s*'.preg_quote($login, '~').'\s*</div>\s*</td>~',
                   $this->page($this->admin(), '/admin/?action=manage_users')->body, $m);
        $this->assertNotEmpty($m, "User \"$login\" isn't in Manage Users.");
        return $this->remember('user', (int) $m[1]);
    }

    /** Imports a user whose avatar is a file that's already in uploads/, and returns the user's id. */
    protected function importUserWithAvatar(string $login, string $avatar): int {
        $yaml = "---\n$login:\n  password: x\n  email: $login@example.test\n  full_name: Imported\n  bio: \"\"\n  website: \"\"\n".
                "  avatar: $avatar\n  approved: 1\n  joined_at: 2015-03-04 05:06:07\n  group: Friend\n";
        $this->admin()->post('/admin/?action=import_chyrp', [
            'hash' => $this->hash(), 'media_url' => '', 'users_file' => new \CURLStringFile($yaml, 'users.yaml', 'text/yaml'),
        ]);
        preg_match('~<tr id="user_(\d+)"[^>]*>(?:(?!</tr>).)*\('.$login.'\)~s',
                   $this->page($this->admin(), '/admin/?action=manage_users&query='.$login)->body, $row);
        $this->assertNotEmpty($row, "The imported user isn't in Manage Users.");
        return $this->remember('user', (int) $row[1]);
    }

    protected function deleteUser(int $id): void {
        $this->destroy('user', $id);
    }

    protected function deletePost(int $id): void {
        $this->destroy('post', $id);
    }

    protected function deletePage(int $id): void {
        $this->destroy('page', $id);
    }

    /** Finds the id of a post or page by its title's unique token in the admin's Manage lists. */
    protected function findId(string $type, string $title): int {
        $token = self::token($title);
        $list = $this->page($this->admin(), "/admin/?action=manage_{$type}s&query=".urlencode($token));
        preg_match_all('~<tr id="'.$type.'_(\d+)"[^>]*>\s*<td class="main"><a [^>]*>[^<]*'.preg_quote($token, '~').'~',
                       $list->body, $matches);
        if (count($matches[1]) !== 1)
            $this->fail("Expected one $type matching \"$token\" in Manage, found ".count($matches[1]).'.');
        return (int) $matches[1][0];
    }

    private function remember(string $type, int $id): int {
        self::$created[] = [$type, $id];
        return $id;
    }

    private function destroy(string $type, int $id): void {
        $response = $this->admin()->post("/admin/?action=destroy_$type",
                                         ['id' => (string) $id, 'hash' => $this->hash(), 'destroy' => 'indubitably', 'posts' => 'delete', 'pages' => 'delete']);
        $this->assertSame(302, $response->status, "Deleting $type $id didn't redirect.");
        self::$created = array_values(array_filter(self::$created, fn($item) => $item !== [$type, $id]));
    }

    /** Deletes anything a test created but didn't delete itself (e.g. after a failure). */
    public static function tearDownAfterClass(): void {
        if (self::$admin === null or self::$hash === null)
            return;
        foreach (array_reverse(self::$created) as [$type, $id])
            self::$admin->post("/admin/?action=destroy_$type",
                               ['id' => (string) $id, 'hash' => self::$hash, 'destroy' => 'indubitably', 'posts' => 'delete', 'pages' => 'delete']);
        self::$created = [];
    }
}
