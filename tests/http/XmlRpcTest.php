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

    private function request(string $method, array $params): string {
        $xml = '<?xml version="1.0"?><methodCall><methodName>'.$method.'</methodName><params>';
        foreach ($params as $param)
            $xml .= '<param><value><string>'.htmlspecialchars($param).'</string></value></param>';
        return $this->guest()->postRaw('/includes/xmlrpc.php', $xml.'</params></methodCall>', 'text/xml')->body;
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
