<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;

/**
 * emote() (includes/helpers/text.php) needs little more memory than the text and the result, also for a text that
 * is nothing but tags.
 */
final class EmoteMemoryTest extends UnitTestCase {
    public static function setUpBeforeClass(): void {
        parent::setUpBeforeClass();
        self::load('class/Markup.php');
        self::load('helpers/text.php');
    }

    public function testAMegabyteOfTagsNeedsLittleMemory(): void {
        $text = str_repeat('<a>', 349525);
        memory_reset_peak_usage();
        $before = memory_get_usage();
        $this->assertSame($text, emote($text));
        $this->assertLessThan(8000000, memory_get_peak_usage() - $before);
    }

    public function testAMegabyteOfTagsAndEmoticonsNeedsLittleMemory(): void {
        $text = str_repeat('<b>x</b> :) <code>:)</code>', 37450);
        memory_reset_peak_usage();
        $before = memory_get_usage();
        $html = emote($text);
        $this->assertLessThan(16000000, memory_get_peak_usage() - $before);
        $this->assertSame(37450, substr_count($html, '<span class="emoji">&#x1f600;</span>'));
        $this->assertSame(37450, substr_count($html, '<code>:)</code>'));
    }

    public function testAVeryLongTagGivesText(): void {
        $this->assertIsString(emote(':) <a x='.str_repeat('z', 200000).'> :)'));
    }
}
