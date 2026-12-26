<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;

/**
 * TumblrImport reads what Tumblr's /api/read sends and turns its posts into
 * what Chyrp stores (#584, #750). The response is in tests/fixtures/.
 */
final class TumblrImportTest extends UnitTestCase {
    public static function setUpBeforeClass(): void {
        parent::setUpBeforeClass();
        self::load('class/TumblrImport.php');
    }

    private static function fixture(int $total = 8): string {
        return str_replace('total="8"', 'total="'.$total.'"', file_get_contents(__DIR__.'/../fixtures/tumblr.xml'));
    }

    private static function page(string ...$ids): string {
        $posts = '';
        foreach ($ids as $id)
            $posts .= '<post id="'.$id.'" type="Regular" unix-timestamp="1797800000"><regular-title>Post '.$id.'</regular-title><regular-body>Body</regular-body></post>';

        return '<?xml version="1.0" encoding="UTF-8"?><tumblr version="1.0"><tumblelog name="lantern-notes"></tumblelog><posts start="8" total="10">'.$posts.'</posts></tumblr>';
    }

    private static function entries(): array {
        return \TumblrImport::entries(\TumblrImport::posts(fn($start) => self::fixture()));
    }

    private static function feather(string $feather): array {
        return array_values(array_filter(self::entries(), fn($entry) => $entry['feather'] === $feather));
    }

    public function testResponsesThatArentTheApisAreRefused(): void {
        foreach (['', false, 'not xml', '<html><body>Not found</body></html>', '<tumblr><posts total="0"/></tumblr>',
                  '<tumblr><tumblelog name="a"/></tumblr>'] as $api)
            $this->assertFalse(\TumblrImport::read($api), var_export($api, true));

        $this->assertFalse(\TumblrImport::posts(fn($start) => 'not xml'));
    }

    public function testTypesAreReadInAnyLetterCase(): void {
        $text = self::feather('text');
        $this->assertCount(1, $text);
        $this->assertSame(['title' => 'The winter lamp', 'body' => '<p>The lamp was lit at four in the afternoon.</p>', 'imported_from' => 'tumblr'],
                          $text[0]['values']);
        $this->assertSame('the-winter-lamp', $text[0]['clean']);
        $this->assertSame(1797789600, $text[0]['created_at']);

        $lowercase = str_replace('type="Regular"', 'type="regular"', self::fixture());
        $this->assertSame('text', \TumblrImport::entries(\TumblrImport::posts(fn($start) => $lowercase))[5]['feather']);
    }

    public function testAudioPostsAreSkippedAndThePostsAfterThemImported(): void {
        $entries = self::entries();
        $this->assertSame(['photo', 'chat', 'quote', 'video', 'link', 'text'], array_column($entries, 'feather'));
        $this->assertNotContains('790000000000000006', array_map(fn($entry) => (string) $entry['post']->attributes()->id, $entries));
    }

    public function testPostsOfUnknownTypesAreSkipped(): void {
        $entries = self::entries();
        $this->assertNotContains('790000000000000005', array_map(fn($entry) => (string) $entry['post']->attributes()->id, $entries));
        $this->assertCount(1, self::feather('video'));
        $this->assertSame('link', $entries[4]['feather']);
        $this->assertSame('Tide tables', $entries[4]['values']['name']);
    }

    public function testEntriesAreOldestFirst(): void {
        $times = array_column(self::entries(), 'created_at');
        $sorted = $times;
        sort($sorted);
        $this->assertSame($sorted, $times);
    }

    public function testVideoPostsFillTheVideoField(): void {
        $player = '<video controls width="500" height="281"><source src="https://videos.example.test/storm.mp4" type="video/mp4"></video>';
        $this->assertSame(['video' => $player, 'embed' => $player, 'caption' => '<p>Waves over the pier.</p>', 'imported_from' => 'tumblr'],
                          self::feather('video')[0]['values']);
    }

    public function testConversationQuoteAndLinkPosts(): void {
        $chat = self::feather('chat')[0];
        $this->assertSame(['title' => 'Supply boat', 'dialogue' => "Skipper: Two crates of oil.\nKeeper: And the post?", 'imported_from' => 'tumblr'],
                          $chat['values']);
        $this->assertSame('supply-boat', $chat['clean']);

        $old = str_replace(['<conversation><line ', '</line><line ', '</line></conversation>'],
                           ['<conversation-line ', '</conversation-line><conversation-line ', '</conversation-line>'],
                           self::fixture());
        $entries = \TumblrImport::entries(\TumblrImport::posts(fn($start) => $old));
        $this->assertSame("Skipper: Two crates of oil.\nKeeper: And the post?", $entries[1]['values']['dialogue']);

        $this->assertSame(['quote' => '<p>A light is kept, not owned.</p>', 'source' => 'The old keeper', 'imported_from' => 'tumblr'],
                          self::feather('quote')[0]['values']);
        $this->assertSame('', self::feather('quote')[0]['clean']);

        $link = self::feather('link')[0];
        $this->assertSame(['name' => 'Tide tables', 'source' => 'https://tides.example.test/north-cape', 'description' => '<p>Checked every morning.</p>', 'imported_from' => 'tumblr'],
                          $link['values']);
        $this->assertSame('tide-tables', $link['clean']);
    }

    public function testPhotoPostsGetTheirFileOrBecomeALink(): void {
        $photo = self::feather('photo')[0];
        $this->assertSame('https://media.tumblr.example/first-light_1280.jpg', $photo['photo']);

        $uploaded = \TumblrImport::uploaded($photo, 'first-light_1280.jpg');
        $this->assertSame('photo', $uploaded['feather']);
        $this->assertSame(['filename' => 'first-light_1280.jpg', 'caption' => '<p>First light over the rocks.</p>', 'imported_from' => 'tumblr'],
                          $uploaded['values']);

        $failed = \TumblrImport::uploaded($photo, false);
        $this->assertSame('text', $failed['feather']);
        $this->assertSame(['title' => '', 'body' => '<p><a href="https://media.tumblr.example/first-light_1280.jpg">https://media.tumblr.example/first-light_1280.jpg</a></p><p>First light over the rocks.</p>', 'imported_from' => 'tumblr'],
                          $failed['values']);
    }

    public function testFetchingStopsAtTumblrsTotal(): void {
        $starts = [];
        $posts = \TumblrImport::posts(function($start) use (&$starts) {
            $starts[] = $start;
            return ($start === 0) ? self::fixture(10) : self::page('790000000000000009', '790000000000000010');
        });

        $this->assertSame([0, 8], $starts);
        $this->assertCount(10, $posts);
    }

    public function testFetchingStopsWhenAPageBringsNothingNew(): void {
        $starts = [];
        $posts = \TumblrImport::posts(function($start) use (&$starts) {
            $starts[] = $start;
            return self::fixture(100);
        });

        $this->assertSame([0, 8], $starts);
        $this->assertCount(8, $posts);

        $starts = [];
        $posts = \TumblrImport::posts(function($start) use (&$starts) {
            $starts[] = $start;
            return ($start === 0) ? self::fixture(100) : (($start === 8) ? self::page('790000000000000008', '790000000000000009') : '');
        });

        $this->assertSame([0, 8, 9], $starts);
        $this->assertCount(9, $posts);
    }
}
