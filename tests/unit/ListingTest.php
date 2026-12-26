<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;

/**
 * Listing::filter() searches a list that isn't read from the database the
 * way keywords() searches one that is: name:value pairs on the fields the
 * list has, and words in its text.
 */
final class ListingTest extends UnitTestCase {
    private const ITEMS = [
        ['name' => 'Travel', 'clean' => 'travel', 'home' => true],
        ['name' => 'Night Photos', 'clean' => 'night-photos', 'home' => false],
        ['name' => 'Photo Walks', 'clean' => 'photo-walks', 'home' => true],
    ];

    public static function setUpBeforeClass(): void {
        parent::setUpBeforeClass();
        self::load('class/Listing.php');
    }

    /** @return string[] */
    private static function names(string $query): array {
        $found = \Listing::filter(self::ITEMS,
                                  $query,
                                  ['name' => fn($item) => $item['name'],
                                   'url'  => fn($item) => $item['clean'],
                                   'home' => fn($item) => $item['home'] ? ['yes', '1'] : ['no', '0']],
                                  fn($item) => [$item['name'], $item['clean']]);

        return array_column($found, 'name');
    }

    public function testAnEmptySearchKeepsEverythingInOrder(): void {
        $this->assertSame(['Travel', 'Night Photos', 'Photo Walks'], self::names(''));
        $this->assertSame(['Travel', 'Night Photos', 'Photo Walks'], self::names('   '));
    }

    public function testWordsAreFoundInTheTextWithoutRegardToCase(): void {
        $this->assertSame(['Night Photos', 'Photo Walks'], self::names('PHOTO'));
        $this->assertSame(['Night Photos'], self::names('night-ph'));
        $this->assertSame(['Night Photos'], self::names('night photos'), 'The words are one phrase, as in keywords().');
        $this->assertSame([], self::names('photos night'));
    }

    public function testPairsMatchWholeValues(): void {
        $this->assertSame(['Travel', 'Photo Walks'], self::names('home:yes'));
        $this->assertSame(['Night Photos'], self::names('home:0'));
        $this->assertSame(['Travel'], self::names('url:TRAVEL'));
        $this->assertSame([], self::names('url:trav'));
    }

    public function testQuotedValuesKeepTheirSpaces(): void {
        $this->assertSame(['Night Photos'], self::names('name:"night photos"'));
        $this->assertSame(['Night Photos'], self::names('"night photos"'));
    }

    public function testPairsAndWordsCombine(): void {
        $this->assertSame(['Photo Walks'], self::names('photo home:yes'));
        $this->assertSame(['Photo Walks'], self::names('home:yes url:photo-walks'));
        $this->assertSame([], self::names('travel home:no'));
    }

    public function testANameTheListDoesntHaveMatchesNothing(): void {
        $this->assertSame([], self::names('feather:text'));
        $this->assertSame([], self::names('travel status:public'));
    }
}
