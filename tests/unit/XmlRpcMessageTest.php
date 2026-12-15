<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;

/** The XML-RPC parser raises no deprecations or warnings on PHP 8.3–8.6. */
final class XmlRpcMessageTest extends UnitTestCase {
    public static function setUpBeforeClass(): void {
        parent::setUpBeforeClass();
        self::load('lib/ixr.php');
    }

    /** @return array{0: bool, 1: \IXR_Message, 2: string[]} */
    private static function parse(string $xml): array {
        $errors = [];
        set_error_handler(function (int $level, string $text, string $file, int $line) use (&$errors): bool {
            $errors[] = basename($file).':'.$line.' '.$text;
            return true;
        });

        try {
            $message = new \IXR_Message($xml);
            $parsed = $message->parse();
        } finally {
            restore_error_handler();
        }

        return [$parsed, $message, $errors];
    }

    private static function call(string $params): string {
        return '<?xml version="1.0"?><methodCall><methodName>demo.test</methodName><params>'.$params.'</params></methodCall>';
    }

    public function testParsingRaisesNothing(): void {
        [$parsed, $message, $errors] = self::parse(self::call(
            '<param><value><struct><member><name>title</name><value><string>Hello</string></value></member></struct></value></param>'.
            '<param><value><array><data><value><int>1</int></value><value><boolean>1</boolean></value></data></array></value></param>'
        ));

        $this->assertSame([], $errors);
        $this->assertTrue($parsed);
        $this->assertSame('methodCall', $message->messageType);
        $this->assertSame('demo.test', $message->methodName);
        $this->assertSame([['title' => 'Hello'], [1, true]], $message->params);
    }

    public function testParsingALargeMessageRaisesNothing(): void {
        $text = str_repeat('a', 300000);
        [$parsed, $message, $errors] = self::parse(self::call('<param><value><string>'.$text.'</string></value></param>'));

        $this->assertSame([], $errors);
        $this->assertTrue($parsed);
        $this->assertSame([$text], $message->params);
    }

    public function testMalformedXmlIsRefused(): void {
        [$parsed, $message, $errors] = self::parse(self::call('<param><value><string>unclosed</value></param>'));

        $this->assertSame([], $errors);
        $this->assertFalse($parsed);
        $this->assertSame([], $message->params);
    }
}
