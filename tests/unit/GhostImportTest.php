<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;

/**
 * GhostImport reads Ghost's JSON export, from the 0.x shape to the 5.x one,
 * and turns its posts and pages into what Chyrp stores (#890). The exports
 * are in tests/fixtures/.
 */
final class GhostImportTest extends UnitTestCase {
    public static function setUpBeforeClass(): void {
        parent::setUpBeforeClass();
        self::load('class/GhostImport.php');
    }

    private static function fixture(string $name): string {
        return str_replace('TOKEN', 't', file_get_contents(__DIR__.'/../fixtures/'.$name));
    }

    private static function entries(string $name, string $address = 'https://old.example.test'): array {
        $entries = [];
        foreach (\GhostImport::entries(\GhostImport::read(self::fixture($name)), $address) as $entry)
            $entries[$entry['title']] = $entry;

        return $entries;
    }

    private static function post(array $fields): array {
        $export = ['db' => [['meta' => ['version' => '5.0.0'], 'data' => ['posts' => [$fields + ['title' => 'A post', 'html' => '<p>Body</p>']]]]]];
        return \GhostImport::entries(\GhostImport::read(json_encode($export)))[0];
    }

    public function testFilesThatArentGhostExportsAreRefused(): void {
        foreach (['', 'not json', '[]', '"text"', '{"db":"x"}', '{"db":[]}', '{"db":[{"meta":{},"data":{"posts":[]}}]}',
                  '{"meta":{"version":"5.0.0"},"data":{}}', '{"meta":{"version":"5.0.0"},"data":{"posts":"x"}}',
                  '{"posts":[{"title":"A post"}]}', '{"rss":{"channel":{"generator":"wordpress.org"}}}'] as $json)
            $this->assertFalse(\GhostImport::read($json), $json);
    }

    public function testBothShapesAreRead(): void {
        $this->assertSame('5.130.2', \GhostImport::read(self::fixture('ghost-5.json'))['meta']['version']);
        $this->assertSame('003', \GhostImport::read(self::fixture('ghost-0.json'))['meta']['version']);

        $bare = \GhostImport::read('{"meta":{"exported_on":1,"version":"000"},"data":{"posts":[]}}');
        $this->assertSame([], $bare['data']['posts']);
    }

    public function testTheAddressReplacesThePlaceholder(): void {
        $export = \GhostImport::read(self::fixture('ghost-5.json'));
        $this->assertTrue(\GhostImport::needs_address($export));
        $this->assertTrue(\GhostImport::needs_address(\GhostImport::read(self::fixture('ghost-0.json'))));

        $body = self::entries('ghost-5.json', 'https://old.example.test/')['Ghost published t']['body'];
        $this->assertStringNotContainsString('__GHOST_URL__', $body);
        $this->assertStringContainsString('<a href="https://old.example.test/ghost-page-t/">About</a>', $body);
        $this->assertStringContainsString('<img src="https://old.example.test/content/images/2024/01/photo.jpg"', $body);

        $this->assertStringContainsString('__GHOST_URL__', \GhostImport::entries($export)[0]['body']);
    }

    private static function export(array $post, array $meta = []): array {
        return ['meta' => ['version' => '5.0.0'], 'data' => ['posts' => [$post + ['id' => 'p1', 'title' => 'A post', 'html' => '<p>Body</p>']], 'posts_meta' => $meta]];
    }

    public function testTheFeatureImageComesFirst(): void {
        $five = self::entries('ghost-5.json');
        $this->assertStringStartsWith('<figure><img src="https://old.example.test/content/images/2024/01/feature.jpg" alt="Alt t"></figure>'."\n".'<p>Published body t.',
                                      $five['Ghost published t']['body']);
        $this->assertStringNotContainsString('<figure><img', $five['Ghost page t']['body']);

        $old = self::entries('ghost-0.json');
        $this->assertSame('<figure><img src="https://old.example.test/content/images/old.png" alt=""></figure>'."\n".'<p>Old body t</p>',
                          $old['Old Ghost post t']['body']);
        $this->assertSame('<p>Old page body t</p>', $old['Old Ghost page t']['body']);
    }

    public function testTheFeatureImageHasItsAltTextAndCaption(): void {
        $entry = self::post(['feature_image' => 'https://images.example.test/a.jpg?w=1&h=2', 'feature_image_alt' => 'A "quoted" <alt>',
                             'feature_image_caption' => ' <a href="https://example.test/">Photo</a> by <em>me</em> ']);
        $this->assertSame('<figure><img src="https://images.example.test/a.jpg?w=1&amp;h=2" alt="A &quot;quoted&quot; &lt;alt&gt;">'.
                          '<figcaption><a href="https://example.test/">Photo</a> by <em>me</em></figcaption></figure>'."\n".'<p>Body</p>',
                          $entry['body']);

        $meta = [['post_id' => 'p1', 'feature_image_alt' => 'From meta', 'feature_image_caption' => 'Meta <b>caption</b>']];
        $this->assertSame('<figure><img src="https://images.example.test/b.jpg" alt="From meta"><figcaption>Meta <b>caption</b></figcaption></figure>',
                          \GhostImport::entries(self::export(['feature_image' => 'https://images.example.test/b.jpg', 'html' => ''], $meta))[0]['body']);

        $this->assertSame('<figure><img src="https://images.example.test/c.jpg" alt=""></figure>'."\n".'<p>Body</p>',
                          self::post(['feature_image' => 'https://images.example.test/c.jpg', 'feature_image_caption' => '  '])['body']);
    }

    public function testAHiddenFeatureImageIsLeftOut(): void {
        foreach ([0, false, '0'] as $off)
            $this->assertSame('<p>Body</p>', self::post(['feature_image' => 'https://images.example.test/a.jpg', 'show_title_and_feature_image' => $off])['body']);

        foreach ([1, true] as $on)
            $this->assertStringStartsWith('<figure>', self::post(['feature_image' => 'https://images.example.test/a.jpg', 'show_title_and_feature_image' => $on])['body']);

        $this->assertSame('<p>Body</p>', self::post(['feature_image' => '  '])['body']);
    }

    public function testTheAddressReplacesThePlaceholderInTheFeatureImage(): void {
        $export = self::export(['feature_image' => '__GHOST_URL__/content/images/f.jpg', 'feature_image_caption' => 'See <a href="__GHOST_URL__/about/">about</a>']);
        $this->assertTrue(\GhostImport::needs_address(self::export(['feature_image' => '__GHOST_URL__/content/images/f.jpg'])));
        $this->assertSame('<figure><img src="https://old.example.test/content/images/f.jpg" alt=""><figcaption>See <a href="https://old.example.test/about/">about</a></figcaption></figure>'."\n".'<p>Body</p>',
                          \GhostImport::entries($export, 'https://old.example.test')[0]['body']);
    }

    public function testRootRelativeFilesGetTheOldAddress(): void {
        $export = \GhostImport::read(self::fixture('ghost-3.json'));
        $this->assertTrue(\GhostImport::needs_address($export));

        $entries = self::entries('ghost-3.json', 'https://old.example.test/');
        $body = $entries['Ghost three t']['body'];
        foreach (['<figure><img src="https://old.example.test/content/images/2020/01/feature.jpg" alt=""></figure>',
                  '<a href="https://old.example.test/content/files/2020/01/notes.pdf">Notes</a>',
                  '<a href=\'https://old.example.test/content/files/single.pdf\'>Single</a>',
                  '<img src="https://old.example.test/content/images/2020/01/photo.jpg" class="kg-image"',
                  'srcset="https://old.example.test/content/images/size/w600/2020/01/photo.jpg 600w, https://old.example.test/content/images/size/w1000/2020/01/photo.jpg 1000w, https://elsewhere.example.test/content/images/big.jpg 2000w"',
                  '<a href="/about/">About</a>',
                  '<a href="//cdn.example.test/content/x.js">CDN</a>',
                  '<code>&lt;img src="/content/images/sample.jpg"&gt;</code>',
                  '<p>The folder /content/images/ holds them.</p>',
                  '<img data-src="/content/images/lazy.jpg" title="a > b" src="https://old.example.test/content/images/after.jpg" alt="After">'] as $part)
            $this->assertStringContainsString($part, $body);

        $this->assertStringStartsWith('<figure><img src="https://images.example.test/page.jpg" alt=""></figure>', $entries['Ghost three page t']['body']);

        $kept = \GhostImport::entries($export)[0]['body'];
        $this->assertStringNotContainsString('old.example.test', $kept);
        $this->assertStringContainsString('<img src="/content/images/2020/01/photo.jpg"', $kept);
    }

    public function testMoreShapesOfRootRelativeFiles(): void {
        $body = fn(string $html) => \GhostImport::entries(self::export(['html' => $html]), 'https://old.example.test')[0]['body'];

        $this->assertSame('<img srcset="https://old.example.test/content/a.jpg 1x,https://old.example.test/content/b.jpg 2x">', $body('<img srcset="/content/a.jpg 1x,/content/b.jpg 2x">'));
        $this->assertSame('<IMG SRC="https://old.example.test/content/a.jpg">', $body('<IMG SRC="/content/a.jpg">'));
        $this->assertSame('<img data-srcset="/content/a.jpg 1x" src="https://old.example.test/content/a.jpg">', $body('<img data-srcset="/content/a.jpg 1x" src="/content/a.jpg">'));
    }

    public function testHtmlTooLargeToReadIsKeptAsItIs(): void {
        foreach (['<a '.str_repeat('"', 3001), '<p class=a'.str_repeat('b', 200000).'>', '<img '.str_repeat('a="1" ', 5000).'src="/content/a.jpg">'] as $html) {
            $body = \GhostImport::entries(self::export(['html' => $html]), 'https://old.example.test')[0]['body'];
            $this->assertIsString($body);
            $this->assertSame(strlen($html), strlen(str_replace('https://old.example.test', '', $body)));
        }
    }

    public function testOtherRelativeAddressesDontNeedTheAddress(): void {
        $this->assertFalse(\GhostImport::needs_address(self::export(['html' => '<p><a href="/about/">About</a> <img src="//cdn.example.test/content/a.jpg"> /content/images/ <img data-src="/content/b.jpg"></p>'])));
        $this->assertFalse(\GhostImport::needs_address(self::export(['feature_image' => 'https://images.example.test/content/a.jpg'])));
        $this->assertTrue(\GhostImport::needs_address(self::export(['html' => '<p><img src="/content/images/a.jpg"></p>'])));
        $this->assertTrue(\GhostImport::needs_address(self::export(['html' => '<p></p>', 'feature_image' => '/content/images/a.jpg'])));
        $this->assertFalse(\GhostImport::needs_address(self::export(['feature_image' => '/content/images/a.jpg', 'show_title_and_feature_image' => 0])));
    }

    public function testThePlaceholderInPlainTextNeedsTheAddressToo(): void {
        $export = ['meta' => ['version' => '5.0.0'], 'data' => ['posts' => [['html' => null, 'plaintext' => 'See __GHOST_URL__/a/']]]];
        $this->assertTrue(\GhostImport::needs_address($export));

        $export['data']['posts'][0]['html'] = '<p>Nothing to replace</p>';
        $this->assertFalse(\GhostImport::needs_address($export));
    }

    public function testStatuses(): void {
        $entries = self::entries('ghost-5.json');

        $this->assertSame('public', $entries['Ghost published t']['status']);
        $this->assertSame('draft', $entries['Ghost draft t']['status']);
        $this->assertSame('scheduled', $entries['Ghost scheduled t']['status']);
        $this->assertSame(gmmktime(9, 0, 0, 6, 1, 2037), $entries['Ghost scheduled t']['created_at']);
        $this->assertSame('registered_only', $entries['Ghost members t']['status']);
        $this->assertSame('draft', $entries['Ghost paid scheduled t']['status']);
        $this->assertSame('draft', $entries['Ghost odd slug t']['status']);

        $this->assertTrue($entries['Ghost page t']['public']);
        $this->assertFalse($entries['Ghost draft page t']['public']);

        foreach (['tiers' => 'registered_only', 'members' => 'registered_only', 'public' => 'public', '' => 'public'] as $visibility => $status)
            $this->assertSame($status, \GhostImport::status(['status' => 'published', 'visibility' => $visibility]), $visibility);

        $this->assertSame('draft', \GhostImport::status(['status' => 'draft', 'visibility' => 'paid']));
        $this->assertSame('draft', \GhostImport::status([]));
        $this->assertFalse(self::post(['status' => 'published', 'visibility' => 'members', 'type' => 'page'])['public']);
    }

    public function testPagesInBothShapes(): void {
        $new = self::entries('ghost-5.json');
        $this->assertSame('page', $new['Ghost page t']['type']);
        $this->assertSame('page', $new['Ghost draft page t']['type']);
        $this->assertSame('post', $new['Ghost published t']['type']);

        $old = self::entries('ghost-0.json');
        $this->assertSame('page', $old['Old Ghost page t']['type']);
        $this->assertSame('post', $old['Old Ghost post t']['type']);

        $this->assertSame('post', self::post(['type' => 'post', 'page' => true])['type']);
        $this->assertSame('page', self::post(['type' => '', 'page' => true])['type']);
        $this->assertSame('page', self::post(['page' => '1'])['type']);
        $this->assertSame('post', self::post(['page' => 0])['type']);
        $this->assertSame('post', self::post([])['type']);
    }

    public function testInternalTagsAreLeftOut(): void {
        $this->assertSame(['News t', 'Travel & Food t'], self::entries('ghost-5.json')['Ghost published t']['item']['tags']);
        $this->assertSame(['News t'], self::entries('ghost-5.json')['Ghost members t']['item']['tags']);
        $this->assertSame([], self::entries('ghost-5.json')['Ghost draft t']['item']['tags']);
        $this->assertSame(['Getting Started t'], self::entries('ghost-0.json')['Old Ghost post t']['item']['tags']);
    }

    public function testFeaturedPostsArePinned(): void {
        $this->assertTrue(self::entries('ghost-5.json')['Ghost published t']['pinned']);
        $this->assertFalse(self::entries('ghost-5.json')['Ghost draft t']['pinned']);
        $this->assertTrue(self::entries('ghost-0.json')['Old Ghost post t']['pinned']);
        $this->assertTrue(self::post(['featured' => true])['pinned']);
        $this->assertFalse(self::post(['featured' => null])['pinned']);
    }

    public function testAnEmptyHtmlFallsBackToThePlainText(): void {
        $draft = self::entries('ghost-5.json')['Ghost draft t'];
        $this->assertTrue($draft['plaintext']);
        $this->assertSame("<p>Plain first line t &amp; more.</p>\n\n<p>Plain &lt;second&gt; line.</p>", $draft['body']);

        $this->assertFalse(self::entries('ghost-5.json')['Ghost published t']['plaintext']);

        $empty = self::post(['html' => '', 'plaintext' => '']);
        $this->assertSame('', $empty['body']);
        $this->assertFalse($empty['plaintext']);
        $this->assertSame('', self::post(['html' => null])['body']);
    }

    public function testSlugsAreSanitised(): void {
        $entries = self::entries('ghost-5.json');
        $this->assertSame('ghost-published-t', $entries['Ghost published t']['clean']);
        $this->assertSame('ghost-oddslug-t', $entries['Ghost odd slug t']['clean']);
        $this->assertSame('a-title', self::post(['title' => 'A Title!', 'slug' => ''])['clean']);
    }

    public function testDates(): void {
        $new = self::entries('ghost-5.json');
        $this->assertSame(gmmktime(10, 20, 30, 1, 3, 2024), $new['Ghost published t']['created_at']);
        $this->assertSame(gmmktime(12, 30, 0, 1, 5, 2024), $new['Ghost published t']['updated_at']);
        $this->assertSame(gmmktime(8, 0, 0, 2, 1, 2024), $new['Ghost draft t']['created_at']);
        $this->assertNull($new['Ghost draft t']['updated_at']);

        $old = self::entries('ghost-0.json');
        $this->assertSame(1388318310, $old['Old Ghost post t']['created_at']);
        $this->assertSame(1388404710, $old['Old Ghost post t']['updated_at']);
        $this->assertSame(1388318330, $old['Old Ghost draft t']['created_at']);

        $this->assertSame(gmmktime(10, 0, 0, 8, 1, 2017), \GhostImport::time('2017-08-01 10:00:00'));
        $this->assertSame(1500000000, \GhostImport::time('1500000000'));
        $this->assertNull(\GhostImport::time('not a date'));
        $this->assertNull(\GhostImport::time(null));
        $this->assertNull(\GhostImport::time(['2017']));
    }

    public function testAuthors(): void {
        $new = self::entries('ghost-5.json');
        $this->assertSame(['id' => '65a0000000000000000000u2', 'login' => 'jane-t', 'full_name' => 'Jane Writer t',
                           'email' => 'jane-t@example.test', 'website' => 'https://jane.example.test', 'bio' => 'Writes things.',
                           'joined_at' => gmmktime(0, 0, 0, 12, 2, 2023)],
                          $new['Ghost published t']['author']);
        $this->assertSame('ghost-owner-t', $new['Ghost draft t']['author']['login']);
        $this->assertNull($new['Ghost scheduled t']['author']);

        $this->assertSame('old-owner-t', self::entries('ghost-0.json')['Old Ghost post t']['author']['login']);
    }

    public function testTheItemIsGhostsPost(): void {
        $item = self::entries('ghost-5.json')['Ghost published t']['item'];
        $this->assertSame('65a000000000000000000001', $item['id']);
        $this->assertSame('An excerpt t', $item['custom_excerpt']);
    }
}
