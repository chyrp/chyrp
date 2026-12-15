<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;

/** Building XML-RPC values, requests, faults and client calls raises nothing and gives the same XML. */
final class XmlRpcBuildTest extends UnitTestCase {
    public static function setUpBeforeClass(): void {
        parent::setUpBeforeClass();
        self::load('lib/ixr.php');
    }

    /** @return string[] */
    private static function errors(callable $run): array {
        $errors = [];
        $reporting = error_reporting(E_ALL);
        set_error_handler(function (int $level, string $text, string $file, int $line) use (&$errors): bool {
            if (error_reporting() & $level)
                $errors[] = basename($file).':'.$line.' '.$text;

            return true;
        });

        try {
            $run();
        } finally {
            restore_error_handler();
            error_reporting($reporting);
        }

        return $errors;
    }

    public function testValuesOfEveryTypeBuildTheSameXml(): void {
        $xml = '';

        $this->assertSame([], self::errors(function () use (&$xml): void {
            $value = new \IXR_Value([1, -2.5, true, false, 'a<b', ['k' => 3], new \IXR_Date('20261215T12:00:00'), new \IXR_Base64('x')]);
            $xml = $value->getXml();
        }));
        $this->assertSame(<<<'XML'
            <array><data>
              <value><int>1</int></value>
              <value><double>-2.5</double></value>
              <value><boolean>1</boolean></value>
              <value><boolean>0</boolean></value>
              <value><string>a&lt;b</string></value>
              <value><struct>
              <member><name>k</name><value><int>3</int></value></member>
            </struct></value>
              <value><dateTime.iso8601>20261215T12:00:00</dateTime.iso8601></value>
              <value><base64>eA==</base64></value>
            </data></array>
            XML, $xml);
    }

    public function testRequestsBuildTheSameXml(): void {
        $xml = '';

        $this->assertSame([], self::errors(function () use (&$xml): void {
            $xml = (new \IXR_Request('demo.test', [7, 0.5]))->getXml();
        }));
        $this->assertSame(<<<'XML'
            <?xml version="1.0"?>
            <methodCall>
            <methodName>demo.test</methodName>
            <params>
            <param><value><int>7</int></value></param>
            <param><value><double>0.5</double></value></param>
            </params></methodCall>
            XML, $xml);
    }

    public function testFaultsRaiseNothing(): void {
        $xml = '';

        $this->assertSame([], self::errors(function () use (&$xml): void {
            $xml = (new \IXR_Error(32, 'No <title>'))->getXml();
        }));
        $this->assertStringContainsString('<value><int>32</int></value>', $xml);
        $this->assertStringContainsString('<value><string>No &lt;title&gt;</string></value>', $xml);
    }

    public function testAClientCallRaisesNothing(): void {
        $client = new \IXR_Client('http://127.0.0.1:9/xmlrpc.php');
        $client->timeout = 1;
        $result = null;

        $this->assertSame([], self::errors(function () use ($client, &$result): void {
            $result = $client->query('pingback.ping', 'http://example.test/a', 'http://example.test/b');
        }));
        $this->assertFalse($result);
        $this->assertSame(-32300, $client->error->code);
        $this->assertSame('text/xml', $client->headers['Content-Type']);
    }
}
