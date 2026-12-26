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
        $this->assertFalse(\GhostImport::needs_address(\GhostImport::read(self::fixture('ghost-0.json'))));

        $body = self::entries('ghost-5.json', 'https://old.example.test/')['Ghost published t']['body'];
        $this->assertStringNotContainsString('__GHOST_URL__', $body);
        $this->assertStringContainsString('<a href="https://old.example.test/ghost-page-t/">About</a>', $body);
        $this->assertStringContainsString('<img src="https://old.example.test/content/images/2024/01/photo.jpg"', $body);

        $this->assertStringContainsString('__GHOST_URL__', \GhostImport::entries($export)[0]['body']);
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
