<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/** The XML-RPC endpoint (includes/xmlrpc.php). */
final class XmlRpcTest extends TestCase
{
    private function call(string $method, array $params = []): \SimpleXMLElement
    {
        $xml = "<?xml version=\"1.0\"?><methodCall><methodName>$method</methodName><params>";
        foreach ($params as $param) {
            $value = is_int($param) ? "<int>$param</int>" : "<string>".htmlspecialchars($param)."</string>";
            $xml .= "<param><value>$value</value></param>";
        }
        $xml .= "</params></methodCall>";

        $response = $this->guest()->postRaw("/includes/xmlrpc.php", $xml, "text/xml");
        $this->assertSame(200, $response->status);
        $parsed = @simplexml_load_string($response->body);
        $this->assertNotFalse($parsed, "Not an XML-RPC response: ".substr($response->body, 0, 200));
        $this->assertCount(0, $parsed->xpath("//fault"), "XML-RPC fault: ".$response->body);
        return $parsed;
    }

    public function testListMethods(): void
    {
        $methods = array_map("strval", $this->call("system.listMethods")->xpath("//string"));
        foreach (["metaWeblog.newPost", "metaWeblog.getRecentPosts", "pingback.ping"] as $method)
            $this->assertContains($method, $methods);
    }

    public function testRecentPostsWithCredentials(): void
    {
        $login = getenv("CHYRP_TEST_LOGIN");
        $password = getenv("CHYRP_TEST_PASSWORD");
        if (!$login or $password === false)
            $this->markTestSkipped("Set CHYRP_TEST_LOGIN and CHYRP_TEST_PASSWORD to run admin tests.");

        $title = self::marker("xmlrpc");
        $id = $this->createPost($title, "Seen over XML-RPC.");

        $result = $this->call("metaWeblog.getRecentPosts", ["1", $login, $password, 10]);
        $titles = array_map("strval", $result->xpath("//member[name='title']/value/string"));
        $this->assertContains($title, $titles);

        $this->deletePost($id);
    }
}
