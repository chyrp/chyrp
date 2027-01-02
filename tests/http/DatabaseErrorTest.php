<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/** A failed query shows visitors that the database couldn't answer, without the query or where it ran. */
final class DatabaseErrorTest extends TestCase {
    public function testTheErrorPageShowsNoDetails(): void {
        $restore = $this->setModule('test_database', true);
        try {
            foreach ([$this->guest(), $this->admin()] as $client) {
                $response = $client->get('/?action=test_database_error');
                $this->assertSame(500, $response->status);
                $this->assertStringContainsString('Database Error', $response->body);
                $this->assertStringContainsString("The database couldn't answer this request.", html_entity_decode($response->body, ENT_QUOTES));

                foreach (['chyrp_test_missing_table', 'chyrp_test_column', 'SELECT', '.php', '<pre>'] as $detail)
                    $this->assertStringNotContainsString($detail, $response->body, "The error page shows \"$detail\".");
            }
        } finally {
            $restore();
        }
    }

    public function testAnUncaughtExceptionShowsTheErrorPageWithoutDetails(): void {
        $restore = $this->setModule('test_database', true);
        try {
            foreach ([[$this->guest(), '/'], [$this->admin(), '/'], [$this->admin(), '/admin/']] as [$client, $path]) {
                $response = $client->get($path.'?action=test_database_exception');
                $this->assertSame(500, $response->status);
                $this->assertSame([], $response->phpErrors());
                $this->assertStringContainsString('</html>', $response->body);
                $this->assertStringContainsString("Chyrp couldn't answer this request.", html_entity_decode($response->body, ENT_QUOTES));
                foreach (['chyrp_test_secret', 'PDOException', 'TypeError', 'SELECT', '.php'] as $detail)
                    $this->assertStringNotContainsString($detail, $response->body, "The error page shows \"$detail\".");
            }
        } finally {
            $restore();
        }
    }

    public function testXmlRpcAnswersAnUncaughtExceptionItself(): void {
        $this->setXmlRpc(true);
        $restore = $this->setModule('test_database', true);
        try {
            $response = $this->guest()->postRaw('/includes/xmlrpc.php', '<?xml version="1.0"?><methodCall><methodName>mt.supportedMethods</methodName></methodCall>', 'text/xml');
            $answer = @simplexml_load_string($response->body);
            $this->assertNotFalse($answer, 'Not an XML-RPC response: '.substr($response->body, 0, 200));
            $this->assertSame('The request failed because of an error on the server.', (string) $answer->xpath("//member[name='faultString']/value/string")[0]);
        } finally {
            $restore();
        }
    }

    public function testAUserAgentDoesntTurnOnTheTester(): void {
        $restore = $this->setModule('test_database', true);
        try {
            $guest = $this->guest();
            $guest->sendHeader('User-Agent: tester.rb');
            $response = $guest->get('/?action=test_database_error');
            $this->assertSame(500, $response->status);
            $this->assertStringStartsNotWith('ERROR:', ltrim($response->body));
            $this->assertStringContainsString('<html', $response->body);
        } finally {
            $restore();
        }
    }
}
