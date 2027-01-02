<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** How Chat posts show their dialogue, and the titles of those without one (#753). */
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

    private static function call(string $method, mixed ...$arguments): string {
        return (new \ReflectionClass('Chat'))->newInstanceWithoutConstructor()->$method(...$arguments);
    }

    /** The lines of a dialogue as the preview shows them, as "[class] {label} text" with the HTML inside. */
    private static function lines(string $dialogue): array {
        preg_match_all('~<li class="([^"]*)">(.*?)\n</li>~s', self::call('format_dialogue', $dialogue), $items, PREG_SET_ORDER);
        return array_map(fn($item) => "[$item[1]] ".str_replace(['<span class="label">', '</span>'], ['{', '}'], $item[2]), $items);
    }

    public static function dialogues(): array {
        return [
            'a time in a line' => ['Teo: Meet at 10:30', ['[odd] {Teo:} Meet at 10:30']],
            'a time in front and in a line' => ["[19:02] Teo: At 10:30\r\n(7:03 pm) Ann: Fine: 10:30", ['[odd] {Teo:} At 10:30', '[even] {Ann:} Fine: 10:30']],
            'a colon and an address in a line' => ['Ann: Note: see https://example.org/', ['[odd] {Ann:} Note: see https://example.org/']],
            'no space after the colon' => ['Ann:Hi', ['[odd] {Ann:} Hi']],
            'a name in angle brackets' => ["<Ann> Hi: there\n<Bob (me)> Hi\n<Bob> Bye", ['[odd] {&lt;Ann&gt;} Hi: there', '[even me] {<strong>&lt;Bob&gt;</strong>} Hi', '[odd me] {<strong>&lt;Bob&gt;</strong>} Bye']],
            'an escaped name in angle brackets' => ['&lt;Ann&gt; Hi', ['[odd] {&lt;Ann&gt;} Hi']],
            'a name with an address' => ["<Ann (https://example.org/)> Hi\nAnn: Bye", ['[odd] {&lt;<a href="https://example.org/">Ann</a>&gt;} Hi', '[even] {<a href="https://example.org/">Ann</a>:} Bye']],
            'lines without a name' => ["Ann: Hi\nMeet at 10:30\n\nhttps://example.org/\n* Bob waves",
                                       ['[odd] {Ann:} Hi', '[even] Meet at 10:30', '[odd] https://example.org/', '[even] * Bob waves']],
            'a line without a name isn\'t mine' => ["Waves\nAnn (me): Hi", ['[odd] Waves', '[even me] {<strong>Ann:</strong>} Hi']],
            'special characters' => ['R&D <x>: 1 < 2 & 3 > 2 &amp; &copy; <Bob> <3', ['[odd] {R&amp;D &lt;x&gt;:} 1 &lt; 2 &amp; 3 &gt; 2 &amp; &copy; &lt;Bob&gt; &lt;3']],
            'HTML in a line' => ['Ann: <a href="/?a=1&b=2">Look & see</a> <em>here</em>', ['[odd] {Ann:} <a href="/?a=1&b=2">Look &amp; see</a> <em>here</em>']],
            'HTML around a name' => ["<b>Ann</b>: Hi <i>you</i>\n<strong>Bob:</strong> Hi\n<a href=\"https://example.org/\">A link</a>",
                                     ['[odd] {Ann:} Hi <i>you</i>', '[even] {Bob:} Hi', '[odd] <a href="https://example.org/">A link</a>']],
            'a read more comment on its own line' => ["Ann: Hi\n<!--more-->\nBob: Hi", ['[odd] {Ann:} Hi', '[even] {Bob:} Hi']],
            'from the visual editor, a paragraph a line' => ['<p>[19:02] Ann (me): Hi &amp; bye at 10:30</p><p></p><p>&lt;Bob&gt; <strong>So</strong> soon?</p>',
                                                             ['[odd me] {<strong>Ann:</strong>} Hi &amp; bye at 10:30', '[even] {&lt;Bob&gt;} <strong>So</strong> soon?']],
            'from the visual editor, with line breaks' => ['<p>Ann: Hi<br>Bob: Hi</p>', ['[odd] {Ann:} Hi', '[even] {Bob:} Hi']],
            'from the visual editor, with a linked address' => ['<p>Ann (<a href="https://example.org/">https://example.org/</a>): Hi <em>you</em></p>',
                                                                ['[odd] {<a href="https://example.org/">Ann</a>:} Hi <em>you</em>']],
        ];
    }

    #[DataProvider('dialogues')]
    public function testLines(string $dialogue, array $lines): void {
        $this->assertSame($lines, self::lines($dialogue));
    }

    public static function titles(): array {
        return [
            'a time in front' => ["[19:02] Teo: Right, at 10:30.\n[19:02] Ann: Fine", 'Teo: Right, at 10:30.'],
            'my name' => ['Teo (me): Right', 'Teo: Right'],
            'a name in angle brackets' => ['19:02 <Teo> 1 < 2 <em>now</em>', '&lt;Teo&gt; 1 &lt; 2 now'],
            'no name' => ["\nJust text & more", 'Just text &amp; more'],
            'from the visual editor' => ['<p>19:02 Teo: Right &amp; good</p><p>Ann: Fine</p>', 'Teo: Right &amp; good'],
        ];
    }

    #[DataProvider('titles')]
    public function testAnUntitledChatIsNamedAfterItsFirstLine(string $dialogue, string $title): void {
        $this->assertSame($title, self::call('title', (object) ['title' => '', 'dialogue_unformatted' => $dialogue, 'dialogue' => 'formatted']));
        $this->assertSame('A title', self::call('title', (object) ['title' => 'A title', 'dialogue_unformatted' => $dialogue, 'dialogue' => 'formatted']));
    }

    public function testLongLinesAreShown(): void {
        foreach ([str_repeat('a', 300000), str_repeat('<a', 100000), 'Ann: <b '.str_repeat('x', 300000).'>y</b>'] as $line)
            $this->assertCount(1, self::lines($line));
    }
}
