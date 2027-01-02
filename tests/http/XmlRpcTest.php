<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/** The XML-RPC endpoint (includes/xmlrpc.php). */
final class XmlRpcTest extends TestCase {
    protected function setUp(): void {
        $this->setXmlRpc(true);
    }

    private function call(string $method, array $params = []): \SimpleXMLElement {
        $xml = '<?xml version="1.0"?><methodCall><methodName>'.$method.'</methodName><params>';
        foreach ($params as $param) {
            $value = is_int($param) ? "<int>$param</int>" : '<string>'.htmlspecialchars($param).'</string>';
            $xml .= "<param><value>$value</value></param>";
        }
        $xml .= '</params></methodCall>';

        $response = $this->guest()->postRaw('/includes/xmlrpc.php', $xml, 'text/xml');
        $this->assertSame(200, $response->status);
        $parsed = @simplexml_load_string($response->body);
        $this->assertNotFalse($parsed, 'Not an XML-RPC response: '.substr($response->body, 0, 200));
        $this->assertCount(0, $parsed->xpath('//fault'), 'XML-RPC fault: '.$response->body);
        return $parsed;
    }

    public function testEveryListedMethodExists(): void {
        $methods = array_map('strval', $this->call('mt.supportedMethods')->xpath('//data/value/string'));
        $this->assertContains('metaWeblog.newPost', $methods);

        foreach ($methods as $method) {
            if (str_starts_with($method, 'system.'))
                continue;

            $xml = "<?xml version=\"1.0\"?><methodCall><methodName>$method</methodName><params></params></methodCall>";
            $this->assertStringNotContainsString('does not exist', $this->guest()->postRaw('/includes/xmlrpc.php', $xml, 'text/xml')->body, $method);
        }
    }

    public function testTheAddressAnswersRequests(): void {
        $this->assertCount(0, $this->call('mt.supportedTextFilters')->xpath('//data/value'));

        $response = $this->guest()->get('/includes/xmlrpc.php');
        $this->assertSame(200, $response->status);
        $this->assertSame('XML-RPC server accepts POST requests only.', $response->body);

        $parsed = simplexml_load_string($this->request('blogger.getUsersBlogs', ['', 'chyrp-test-nobody', 'wrong']));
        $this->assertSame('Login incorrect.', (string) $parsed->xpath("//member[name='faultString']/value/string")[0]);
    }

    public function testMediaUploadRefusesScripts(): void {
        $token = 'chyrp-test-'.bin2hex(random_bytes(4));
        foreach (["../$token.php", "$token.php", "$token.phtml", "$token.pHp"] as $name) {
            $result = $this->uploadMediaOverXmlRpc($name, 'not a script');
            $this->assertCount(1, $result->xpath('//fault'), "\"$name\" was accepted.");
        }

        $this->page($this->guest(), "/$token.php", 404);
        $this->page($this->guest(), "/uploads/$token.php", 404);
    }

    public function testMediaUploadStoresImagesInUploads(): void {
        $token = 'chyrp-test-'.bin2hex(random_bytes(4));
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');

        $result = $this->uploadMediaOverXmlRpc("../$token.png", $png);
        $this->assertCount(0, $result->xpath('//fault'), 'The image was refused: '.$result->asXML());

        $url = (string) $result->xpath("//member[name='url']/value/string")[0];
        $this->assertStringEndsWith("/uploads/$token.png", $url);
        $this->assertSame($png, $this->guest()->get($url)->body);
    }

    public function testNewPostIgnoresFormFields(): void {
        $login = getenv('CHYRP_TEST_LOGIN');
        $password = getenv('CHYRP_TEST_PASSWORD');
        if (!$login or $password === false)
            $this->markTestSkipped('Set CHYRP_TEST_LOGIN and CHYRP_TEST_PASSWORD to run admin tests.');

        $title = self::marker('xmlrpc fields');
        $xml = '<?xml version="1.0"?><!--&pinned=1&--><methodCall><methodName>metaWeblog.newPost</methodName><params>'.
               '<param><value><string>1</string></value></param>'.
               '<param><value><string>'.htmlspecialchars($login).'</string></value></param>'.
               '<param><value><string>'.htmlspecialchars($password).'</string></value></param>'.
               '<param><value><struct>'.
               '<member><name>title</name><value><string>'.htmlspecialchars($title).'</string></value></member>'.
               '<member><name>description</name><value><string>Posted over XML-RPC.</string></value></member>'.
               '</struct></value></param><param><value><boolean>1</boolean></value></param></params></methodCall>';

        $response = $this->guest()->postRaw('/includes/xmlrpc.php', $xml, 'application/x-www-form-urlencoded');
        $parsed = @simplexml_load_string($response->body);
        $this->assertNotFalse($parsed, 'Not an XML-RPC response: '.substr($response->body, 0, 200));
        $this->assertCount(0, $parsed->xpath('//fault'), 'XML-RPC fault: '.$response->body);
        $id = (int) (string) $parsed->xpath('//param/value/*')[0];
        $this->assertGreaterThan(0, $id);

        $post = $this->page($this->guest(), $this->guest()->get("/?action=id&id=$id")->header('location'))->body;
        $this->deletePost($id);
        $this->assertStringContainsString('Posted over XML-RPC.', $post);
        $this->assertDoesNotMatchRegularExpression('~class="post [^"]*pinned~', $post, 'A form field in the request pinned the post.');
    }

    public function testPingbackOnlyFetchesPublicAddresses(): void {
        $id = $this->createPost(self::marker('pingback'), 'Pingback target.');
        $target = $this->guest()->get("/?action=id&id=$id")->header('location');

        $xml = '<?xml version="1.0"?><methodCall><methodName>pingback.ping</methodName><params>'.
               '<param><value><string>http://127.0.0.1/</string></value></param>'.
               '<param><value><string>'.htmlspecialchars($target).'</string></value></param></params></methodCall>';
        $response = $this->guest()->postRaw('/includes/xmlrpc.php', $xml, 'text/xml');
        $this->deletePost($id);

        $parsed = @simplexml_load_string($response->body);
        $this->assertNotFalse($parsed, 'Not an XML-RPC response: '.substr($response->body, 0, 200));
        $code = $parsed->xpath("//member[name='faultCode']/value/int");
        $this->assertNotEmpty($code, "The pingback wasn't refused: ".$response->body);
        $this->assertSame('16', (string) $code[0], 'The pingback fetched http://127.0.0.1/: '.$response->body);
    }

    public function testEditPostOnlyPublishesForUsersWhoMayEditPublishedPosts(): void {
        $token = bin2hex(random_bytes(4));
        $group = $this->createGroup("Chyrp test editors $token", ['view_site', 'view_draft', 'edit_draft', 'edit_own_post']);
        $password = bin2hex(random_bytes(8));
        $user = $this->createUser("chyrp-test-$token", "Chyrp test editors $token", true, $password);
        $title = self::marker('xmlrpc draft');
        $id = $this->createPost($title, "Someone else's draft.", 'draft');

        $xml = '<?xml version="1.0"?><methodCall><methodName>metaWeblog.editPost</methodName><params>'.
               "<param><value><string>$id</string></value></param>".
               "<param><value><string>chyrp-test-$token</string></value></param>".
               "<param><value><string>$password</string></value></param>".
               '<param><value><struct>'.
               '<member><name>title</name><value><string>'.htmlspecialchars($title).'</string></value></member>'.
               '<member><name>description</name><value><string>Published?</string></value></member>'.
               '</struct></value></param><param><value><boolean>1</boolean></value></param></params></methodCall>';
        $response = $this->guest()->postRaw('/includes/xmlrpc.php', $xml, 'text/xml');

        $row = '~<tr id="post_'.$id.'"[^>]*>\s*<td class="main"><a [^>]*>[^<]*</a></td>\s*<td><time [^>]*>[^<]*</time></td>\s*<td>([^<]*)</td>~';
        preg_match($row, $this->page($this->admin(), '/admin/?action=manage_posts')->body, $m);

        $this->deletePost($id);
        $this->deleteUser($user);
        $this->deleteGroup($group);
        $this->assertStringNotContainsString('<fault>', $response->body, 'The edit was refused: '.$response->body);
        $this->assertNotEmpty($m, "The post isn't in Manage Posts.");
        $this->assertSame('Draft', trim($m[1]), "A user who can't edit published posts published someone else's draft over XML-RPC.");
    }

    public function testGetPostOnlyReturnsPostsTheUserMayEdit(): void {
        $token = bin2hex(random_bytes(4));
        $group = $this->createGroup("Chyrp test writers $token", ['view_site', 'add_post']);
        $password = bin2hex(random_bytes(8));
        $user = $this->createUser("chyrp-test-$token", "Chyrp test writers $token", true, $password);
        $id = $this->createPost(self::marker('xmlrpc private draft'), "Someone else's unpublished words $token.", 'draft');

        $xml = '<?xml version="1.0"?><methodCall><methodName>metaWeblog.getPost</methodName><params>'.
               "<param><value><string>$id</string></value></param>".
               "<param><value><string>chyrp-test-$token</string></value></param>".
               "<param><value><string>$password</string></value></param>".
               '</params></methodCall>';
        $response = $this->guest()->postRaw('/includes/xmlrpc.php', $xml, 'text/xml');

        $this->deletePost($id);
        $this->deleteUser($user);
        $this->deleteGroup($group);
        $this->assertStringNotContainsString("unpublished words $token", $response->body, "A writer read someone else's draft over XML-RPC.");
        $this->assertStringContainsString('<fault>', $response->body);
    }

    public function testGetPostCategoriesOnlyAnswersForPostsTheUserMayEdit(): void {
        $token = bin2hex(random_bytes(4));
        $group = $this->createGroup("Chyrp test writers $token", ['view_site', 'add_post']);
        $password = bin2hex(random_bytes(8));
        $user = $this->createUser("chyrp-test-$token", "Chyrp test writers $token", true, $password);
        $id = $this->createPost(self::marker('xmlrpc categories draft'), "Someone else's draft $token.", 'draft');

        $xml = '<?xml version="1.0"?><methodCall><methodName>mt.getPostCategories</methodName><params>'.
               "<param><value><string>$id</string></value></param>".
               "<param><value><string>chyrp-test-$token</string></value></param>".
               "<param><value><string>$password</string></value></param>".
               '</params></methodCall>';
        $response = $this->guest()->postRaw('/includes/xmlrpc.php', $xml, 'text/xml');

        $this->deletePost($id);
        $this->deleteUser($user);
        $this->deleteGroup($group);
        $this->assertStringContainsString('<fault>', $response->body, "A writer read the categories of someone else's draft over XML-RPC.");
    }

    public function testUnapprovedUsersAreRefused(): void {
        $login = 'chyrp-test-'.bin2hex(random_bytes(4));
        $password = bin2hex(random_bytes(8));
        $user = $this->createUser($login, 'Admin', false, $password);

        $xml = '<?xml version="1.0"?><methodCall><methodName>metaWeblog.getRecentPosts</methodName><params>'.
               '<param><value><string>1</string></value></param>'.
               "<param><value><string>$login</string></value></param>".
               "<param><value><string>$password</string></value></param>".
               '<param><value><int>1</int></value></param></params></methodCall>';
        $response = $this->guest()->postRaw('/includes/xmlrpc.php', $xml, 'text/xml');

        $this->deleteUser($user);
        $this->assertStringContainsString('<fault>', $response->body, 'An unapproved user was let in over XML-RPC.');
        $this->assertStringContainsString('active yet', $response->body);
    }

    public function testListMethods(): void {
        $methods = array_map('strval', $this->call('system.listMethods')->xpath('//string'));
        foreach (['metaWeblog.newPost', 'metaWeblog.getRecentPosts', 'pingback.ping'] as $method)
            $this->assertContains($method, $methods);
    }

    public function testRecentPostsWithCredentials(): void {
        $login = getenv('CHYRP_TEST_LOGIN');
        $password = getenv('CHYRP_TEST_PASSWORD');
        if (!$login or $password === false)
            $this->markTestSkipped('Set CHYRP_TEST_LOGIN and CHYRP_TEST_PASSWORD to run admin tests.');

        $title = self::marker('xmlrpc');
        $id = $this->createPost($title, 'Seen over XML-RPC.');

        $result = $this->call('metaWeblog.getRecentPosts', ['1', $login, $password, 10]);
        $titles = array_map('strval', $result->xpath("//member[name='title']/value/string"));
        $this->assertContains($title, $titles);

        $this->deletePost($id);
    }

    private static function struct(array $values): string {
        $members = '';
        foreach ($values as $name => $value)
            $members .= "<member><name>$name</name><value><string>".htmlspecialchars($value).'</string></value></member>';
        return "<struct>$members</struct>";
    }

    /** Runs a test with a new user's login and password. */
    private function writer(array $permissions, callable $test): void {
        $token = bin2hex(random_bytes(4));
        $password = bin2hex(random_bytes(8));
        $group = $this->createGroup("Chyrp test writers $token", array_merge(['view_site'], $permissions));
        $user = $this->createUser("chyrp-test-$token", "Chyrp test writers $token", true, $password);
        try {
            $test("chyrp-test-$token", $password, $group);
        } finally {
            $this->deleteUser($user);
            $this->deleteGroup($group);
        }
    }

    public function testAnAuthorWorksOnTheirOwnPosts(): void {
        $permissions = ['add_post', 'view_own_draft', 'edit_own_post', 'edit_own_draft', 'delete_own_post', 'delete_own_draft'];
        $this->writer($permissions, function(string $login, string $password): void {
            $title = self::marker('xmlrpc own');
            $answer = $this->request('metaWeblog.newPost', ['1', $login, $password, ['title' => $title, 'description' => 'First words.'], '0']);
            $this->assertSame(1, preg_match('~<(?:int|string)>(\d+)</~', $answer, $m), "The draft wasn't saved: $answer");
            $address = '/?action=view&url='.trim(preg_replace('~[^a-z0-9]+~', '-', strtolower($title)), '-');

            foreach (['0' => 'Second words.', '1' => 'Third words.'] as $publish => $words) {
                foreach (['metaWeblog.getRecentPosts', 'mt.getRecentPostTitles'] as $method)
                    $this->assertStringContainsString($title, $this->request($method, ['1', $login, $password, '10']), "$method left out the author's own post.");

                $this->assertStringContainsString($title, $this->request('metaWeblog.getPost', [$m[1], $login, $password]));
                $this->assertStringNotContainsString('<fault>', $this->request('mt.getPostCategories', [$m[1], $login, $password]));

                $answer = $this->request('metaWeblog.editPost', [$m[1], $login, $password, ['title' => $title, 'description' => $words], (string) $publish]);
                $this->assertStringNotContainsString('<fault>', $answer);
                $this->assertStringContainsString($words, $this->request('metaWeblog.getPost', [$m[1], $login, $password]));
                $this->assertSame($publish ? 200 : 404, $this->guest()->get($address)->status);
            }

            $this->assertStringNotContainsString('<fault>', $this->request('blogger.deletePost', ['', $m[1], $login, $password]));
            $this->assertSame(404, $this->guest()->get($address)->status);
        });
    }

    public function testPostsTheUserCantViewStayHidden(): void {
        $permissions = ['add_post', 'view_own_draft', 'edit_post', 'delete_post'];
        $this->writer($permissions, function(string $login, string $password, int $group): void {
            $token = bin2hex(random_bytes(4));
            $others = $this->createGroup("Chyrp test others $token", ['view_site']);
            $posts = [];
            try {
                foreach (['draft', 'private', 'scheduled', '{'.$others.'}'] as $status) {
                    $posts[] = $id = $this->createPost(self::marker("xmlrpc hidden $token"), "Hidden words $token.", $status,
                                                       $status == 'scheduled' ? ['created_at' => '2035-01-01 12:00:00', 'original_time' => ''] : []);
                    foreach (['metaWeblog.getRecentPosts', 'mt.getRecentPostTitles'] as $method) {
                        $answer = $this->request($method, ['1', $login, $password, '50']);
                        $this->assertStringNotContainsString('<fault>', $answer);
                        $this->assertStringNotContainsString($token, $answer, "$method showed a $status post.");
                    }

                    foreach (['metaWeblog.getPost' => [$id, $login, $password], 'mt.getPostCategories' => [$id, $login, $password],
                              'mt.setPostCategories' => [$id, $login, $password, []], 'blogger.deletePost' => ['', $id, $login, $password],
                              'metaWeblog.editPost' => [$id, $login, $password, ['title' => 'Changed', 'description' => 'Changed.'], '0']] as $method => $params) {
                        $answer = $this->request($method, $params);
                        $this->assertStringContainsString('Post not found.', $answer, "$method answered for a $status post.");
                        $this->assertStringNotContainsString($token, $answer);
                    }

                    $answer = $this->request('metaWeblog.getPost', [$id, getenv('CHYRP_TEST_LOGIN'), getenv('CHYRP_TEST_PASSWORD')]);
                    $this->assertStringContainsString("Hidden words $token.", $answer, "The $status post was changed.");
                    $this->deletePost($id);
                    array_pop($posts);
                }

                $id = $posts[] = $this->createPost(self::marker("xmlrpc shown $token"), "Shown words $token.", '{'.$group.'}');
                $this->assertStringContainsString("Shown words $token.", $this->request('metaWeblog.getPost', [$id, $login, $password]));
                $this->assertStringContainsString("Shown words $token.", $this->request('metaWeblog.getRecentPosts', ['1', $login, $password, '50']));
            } finally {
                array_map($this->deletePost(...), $posts);
                $this->deleteGroup($others);
            }
        });
    }

    private function request(string $method, array $params): string {
        $xml = '<?xml version="1.0"?><methodCall><methodName>'.$method.'</methodName><params>';
        foreach ($params as $param)
            $xml .= '<param><value>'.(is_array($param) ? self::struct($param) : '<string>'.htmlspecialchars($param).'</string>').'</value></param>';
        return $this->guest()->postRaw('/includes/xmlrpc.php', $xml.'</params></methodCall>', 'text/xml')->body;
    }

    public function testAsManyRecentPostsAsAskedFor(): void {
        $token = bin2hex(random_bytes(4));
        $posts = [];
        try {
            foreach ([3 => 'public', 1 => 'draft', 4 => 'public', 2 => 'private'] as $day => $status)
                $posts["Recent $token$day"] = $this->createPost("Recent $token$day", "Words of $token $day.", $status,
                                                                  ['created_at' => "2034-01-0$day 12:00:00", 'original_time' => '']);

            foreach (['metaWeblog.getRecentPosts', 'mt.getRecentPostTitles'] as $method)
                foreach ([1, 2, 3, 4] as $number) {
                    $answer = simplexml_load_string($this->request($method, ['1', getenv('CHYRP_TEST_LOGIN'), getenv('CHYRP_TEST_PASSWORD'), (string) $number]));
                    $read = fn(string $name): array => array_map(fn($value) => trim((string) $value->children()[0]), $answer->xpath("//member[name='$name']/value"));
                    $days = array_slice([4, 3, 2, 1], 0, $number);

                    $this->assertSame(array_map(fn($day) => "Recent $token$day", $days), $read('title'), "$method with $number");
                    $this->assertSame(array_map(fn($day) => (string) $posts["Recent $token$day"], $days), $read('postid'), "$method with $number");
                    if ($method == 'metaWeblog.getRecentPosts')
                        $this->assertSame(array_map(fn($day) => "Words of $token $day.", $days), $read('description'), "$method with $number");
                }
        } finally {
            array_map($this->deletePost(...), $posts);
        }

        $this->writer(['add_post', 'edit_own_post'], function(string $login, string $password) use ($token): void {
            $own = [];
            $others = [];
            try {
                foreach ([1, 2, 3] as $number) {
                    $answer = $this->request('metaWeblog.newPost', ['1', $login, $password, ['title' => "Own own$token$number", 'description' => 'Own words.'], '1']);
                    $this->assertSame(1, preg_match('~<(?:int|string)>(\d+)</~', $answer, $m), "The post wasn't saved: $answer");
                    $own[] = (int) $m[1];
                    $others[] = $this->createPost("Other other$token$number", 'Other words.', 'public', ['created_at' => "2034-01-0$number 12:00:00", 'original_time' => '']);
                }

                foreach (['metaWeblog.getRecentPosts', 'mt.getRecentPostTitles'] as $method) {
                    $answer = $this->request($method, ['1', $login, $password, '2']);
                    $this->assertSame(2, substr_count($answer, "Own own$token"), "$method returned the wrong number of the author's posts.");
                    $this->assertStringNotContainsString("Other other$token", $answer);
                }
            } finally {
                array_map($this->deletePost(...), array_merge($own, $others));
            }
        });
    }

    public function testTheNumberOfPostsIsOnlyANumber(): void {
        $token = bin2hex(random_bytes(4));
        $password = bin2hex(random_bytes(8));
        $group = $this->createGroup("Chyrp test drafters $token", ['view_site', 'add_draft']);
        $user = $this->createUser("chyrp-test-$token", "Chyrp test drafters $token", true, $password);
        $login = getenv('CHYRP_TEST_LOGIN');
        $posts = [];
        try {
            foreach (['one', 'two', 'three'] as $name)
                $posts[] = $this->createPost(self::marker("xmlrpc number $name"), 'One of three.');

            foreach (['metaWeblog.getRecentPosts', 'mt.getRecentPostTitles'] as $method) {
                $counts = [];
                foreach (['2', '6', '6 chyrpmarker', 'chyrpmarker', '0', '-1'] as $number) {
                    $answer = $this->request($method, ['1', $login, getenv('CHYRP_TEST_PASSWORD'), $number]);
                    $this->assertStringNotContainsString('<fault>', $answer, "$method failed for \"$number\".");
                    $counts[$number] = substr_count($answer, '<name>postid</name>');
                }
                $this->assertGreaterThan(0, $counts['2']);
                $this->assertGreaterThan($counts['2'], $counts['6']);
                $this->assertSame($counts['6'], $counts['6 chyrpmarker']);
                $this->assertSame([0, 0, 0], [$counts['chyrpmarker'], $counts['0'], $counts['-1']]);

                $answer = $this->request($method, ['1', "chyrp-test-$token", $password, '1 chyrpmarker']);
                $this->assertStringNotContainsString('<fault>', $answer);
                $this->assertStringNotContainsString('chyrpmarker', $answer, "$method put the text into the query.");
            }
        } finally {
            array_map($this->deletePost(...), $posts);
            $this->deleteUser($user);
            $this->deleteGroup($group);
        }
    }

    public function testEditorsNeedTheSettingButPingbacksDoNot(): void {
        $recent = ['1', getenv('CHYRP_TEST_LOGIN'), getenv('CHYRP_TEST_PASSWORD'), '1'];
        $this->setXmlRpc(false);
        $this->assertStringContainsString('XML-RPC support is disabled for this site.', $this->request('metaWeblog.getRecentPosts', $recent));
        $this->assertStringContainsString("I can't find a post from that URL.", html_entity_decode(
            $this->request('pingback.ping', ['http://source.invalid/', self::baseUrl().'/?action=view&url=chyrp-test-missing']), ENT_QUOTES));

        $this->setXmlRpc(true);
        $this->assertStringNotContainsString('<fault>', $this->request('metaWeblog.getRecentPosts', $recent));
    }

    public function testTheLinkForEditorsFollowsTheSetting(): void {
        foreach ([true, false] as $on) {
            $this->setXmlRpc($on);
            $home = $this->page($this->guest(), '/')->body;
            $this->assertSame($on, str_contains($home, 'rel="EditURI"'), 'The link for editors is wrong with XML-RPC '.($on ? 'on.' : 'off.'));
            $this->assertStringContainsString('rel="pingback"', $home);

            $response = $this->page($this->guest(), '/includes/rsd.php', $on ? 200 : 404);
            $this->assertSame($on, str_contains($response->body, '/includes/xmlrpc.php'));
            if ($on)
                $this->assertNotFalse(@simplexml_load_string(trim($response->body)), 'The answer is not well-formed XML.');
        }
    }

    public function testErrorsDoNotShowDetails(): void {
        $answer = $this->request('pingback.ping', []);
        $this->assertStringContainsString('<fault>', $answer);
        $this->assertStringNotContainsString('.php', $answer, 'The answer shows a file of the site.');
        $this->assertStringNotContainsString('array key', $answer, 'The answer shows a PHP warning.');

        $this->assertStringContainsString('Login incorrect.', $this->request('metaWeblog.getRecentPosts', ['1', 'chyrp-test-nobody', 'wrong', '1']));
    }
}
