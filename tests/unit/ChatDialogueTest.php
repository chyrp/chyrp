<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** The links on names in Chat posts. */
#[RunTestsInSeparateProcesses]
final class ChatDialogueTest extends UnitTestCase {
    protected function setUp(): void {
        $level = error_reporting(E_ALL & ~E_DEPRECATED);
        self::load('class/Feathers.php');
        if (is_file(self::ROOT.'/includes/class/Feather.php'))
            self::load('class/Feather.php');
        require_once self::ROOT.'/feathers/chat/chat.php';
        error_reporting($level);
    }

    public static function addresses(): array {
        return [
            'a web address' => ['https://example.org/?a=1&b=2', ['href' => 'https://example.org/?a=1&b=2']],
            'an address with an entity' => ['https://example.org/?a=1&amp;b=2', ['href' => 'https://example.org/?a=1&b=2']],
            'an address on the site' => ['/about', ['href' => '/about']],
            'a mail address' => ['mailto:ann@example.org', ['href' => 'mailto:ann@example.org']],
            'a quote' => ['https://example.org/"title="x', ['href' => 'https://example.org/"title="x']],
            'a script' => ['javascript:marker', []],
            'an encoded script' => ['javascript&#58;marker', []],
        ];
    }

    #[DataProvider('addresses')]
    public function testLinksOnNames(string $address, array $attributes): void {
        $chat = (new \ReflectionClass('Chat'))->newInstanceWithoutConstructor();
        $document = new \DOMDocument();
        $document->loadHTML($chat->format_dialogue("Ann ($address): Hello"));
        $link = $document->getElementsByTagName('a')->item(0);
        $found = [];
        foreach ($link->attributes as $attribute)
            $found[$attribute->nodeName] = $attribute->nodeValue;

        $this->assertSame($attributes, $found);
        $this->assertSame('Ann', $link->textContent);
    }
}
