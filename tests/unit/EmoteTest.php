<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * emote() (includes/helpers/text.php): emoticons in text become emoji, while
 * tags, attributes, addresses and code are left as they are.
 */
final class EmoteTest extends UnitTestCase {
    private const SMILE = '<span class="emoji">&#x1f600;</span>';
    private const GRIN = '<span class="emoji">&#x1f603;</span>';
    private const CAT = '<span class="emoji">&#x1f638;</span>';
    private const LOVE = '<span class="emoji">&#x1f60d;</span>';
    private const WINK = '<span class="emoji">&#x1f609;</span>';

    public static function setUpBeforeClass(): void {
        parent::setUpBeforeClass();
        self::load('class/Markup.php');
        self::load('helpers/text.php');
    }

    public static function unchanged(): array {
        return [
            'picture address' => ['<img src="http://localhost:34435/uploads/a.png" alt="">'],
            'link address' => ['<a href="http://example.com:3000/">here</a>'],
            'address in text' => ['See http://host:3000 or www.example.com/8) today.'],
            'title and alt' => ['<img src="a.png" alt="8) :D" title=\'x_x <3\'>'],
            'code' => ['<pre><code>if (a :D b) { c :) }</code></pre> <kbd>:P</kbd>'],
            'lower case' => ['chyrp:develop, a) b) c), :d and =d'],
            'glued to words' => ['localhost:3000, :Data, ratio 1:3, Matthew 3:3, Re:Dave and a:D'],
            'unclosed and nested code' => ['<CODE>:) <code>:D</code> :P</CODE> <pre>8)'],
            'comment' => ['<!-- :) -->'],
            'mail address' => ['mailto:a:D@example.com'],
            'entities' => ['Tom &amp;) and &#33;) &#x1f60e;)'],
        ];
    }

    #[DataProvider('unchanged')]
    public function testLeavesWhatIsNotText(string $html): void {
        $this->assertSame($html, emote($html));
    }

    public function testTextGetsEmoji(): void {
        $this->assertSame('<p>Hi '.self::SMILE.' and '.self::GRIN.'</p>', emote('<p>Hi :) and :D</p>'));
        $this->assertSame('cats '.self::CAT.', '.self::LOVE.' and '.self::LOVE.' '.self::WINK, emote('cats :3, <3 and &lt;3 ;)'));
        $this->assertSame('<a href="http://x/">see '.self::SMILE.'</a>', emote('<a href="http://x/">see :)</a>'));
        $this->assertSame('<p>'.self::SMILE.'</p>', emote('<p>:-)</p>'));
        $this->assertSame('mailto:a@b.c '.self::SMILE, emote('mailto:a@b.c :)'));
    }

    public function testEmojiAreNotReplacedAgain(): void {
        $once = emote(':) 8) :3');
        $this->assertSame(3, substr_count($once, '<span class="emoji">'));
        $this->assertSame($once, emote($once));
    }

    public function testDoesNotDependOnTheUserAgent(): void {
        $agent = $_SERVER['HTTP_USER_AGENT'] ?? null;
        unset($_SERVER['HTTP_USER_AGENT']);
        $without = emote(':)');
        $_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 Chrome/140.0';
        $chrome = emote(':)');

        if ($agent === null)
            unset($_SERVER['HTTP_USER_AGENT']);
        else
            $_SERVER['HTTP_USER_AGENT'] = $agent;

        $this->assertSame(self::SMILE, $without);
        $this->assertSame(self::SMILE, $chrome);
    }
}
