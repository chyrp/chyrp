<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;

/**
 * Post::filter(), which runs a post's fields through its feather's filters:
 * the feather's own (Chat's dialogue formatting) and the markup filters. The
 * post is built without the database and filtered with the real feathers.
 */
final class PostFilterTest extends UnitTestCase
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        require_once __DIR__.'/../src/twig_stubs.php';
        require_once INCLUDES_DIR.'/class/Model.php';
        require_once INCLUDES_DIR.'/model/Post.php';
        require_once INCLUDES_DIR.'/class/Feathers.php';
        require_once INCLUDES_DIR.'/interface/Feather.php';

        foreach (array('chat', 'quote') as $feather) {
            require_once self::ROOT."/feathers/$feather/$feather.php";
            $class = ucfirst($feather);
            if (!isset(\Feathers::$instances[$feather])) {
                \Feathers::$instances[$feather] = new $class;
                \Feathers::$instances[$feather]->__init();
            }
        }
    }

    private static function filtered(string $feather, array $fields): \Post
    {
        $post = (new \ReflectionClass(\Post::class))->newInstanceWithoutConstructor();
        $post->feather = $feather;
        foreach ($fields as $name => $value)
            $post->$name = $value;

        (new \ReflectionMethod(\Post::class, 'filter'))->invoke($post);
        return $post;
    }

    #[IgnoreDeprecations]
    public function testChatDialogueIsFormatted(): void
    {
        $dialogue = "[19:02] Teo (me): Right, from the top.\n[19:02] Annie: I did start.";
        $post = self::filtered('chat', ['title' => 'Band practice', 'dialogue' => $dialogue]);

        $this->assertStringStartsWith('<ul class="dialogue">', $post->dialogue);
        $this->assertStringContainsString('<li class="odd me"><span class="label">Teo:</span> Right, from the top.', $post->dialogue);
        $this->assertStringContainsString('<li class="even"><span class="label">Annie:</span> I did start.', $post->dialogue);
        $this->assertStringNotContainsString('19:02', $post->dialogue);
    }

    #[IgnoreDeprecations]
    public function testUnfilteredCopiesKeepTheOriginalText(): void
    {
        $dialogue = "Customer: Do you have that blue book?\nJune (me): Which one?";
        $chat = self::filtered('chat', ['title' => 'Overheard', 'dialogue' => $dialogue]);
        $quote = self::filtered('quote', ['quote' => 'True places never are.', 'source' => 'Melville']);

        $this->assertSame($dialogue, $chat->dialogue_unfiltered);
        $this->assertSame('Overheard', $chat->title_unfiltered);
        $this->assertSame('Melville', $quote->source_unfiltered);
        $this->assertSame('True places never are.', $quote->quote_unfiltered);
    }
}
