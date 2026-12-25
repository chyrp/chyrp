<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Listing::build() shows the help's date lines unless a list says it has no
 * dates, names the list's first suggestion in the placeholder, and lets a
 * module change the suggestions through list_keywords.
 */
#[RunTestsInSeparateProcesses]
final class ListingBuildTest extends UnitTestCase {
    protected function setUp(): void {
        eval('class Config { public $enable_emoji = false; static function current() { return new self; } }
              class Modules { static $instances = array(); }');
        self::load('class/Trigger.php');
        self::load('class/Listing.php');
        $_GET = [];
    }

    private static function build(array $options = []): array {
        $paginator = (object) ['total' => 3, 'page' => 1, 'per_page' => 25, 'pages' => 1, 'name' => 'page'];
        return \Listing::build($options + ['action' => 'manage_things', 'paginator' => $paginator, 'title' => 'Things',
                                           'search_label' => 'Search things']);
    }

    public function testTheHelpShowsDatesUnlessTheListHasNone(): void {
        $this->assertTrue(self::build()['dates']);
        $this->assertFalse(self::build(['dates' => false])['dates']);
    }

    public function testThePlaceholderNamesTheFirstSuggestion(): void {
        $this->assertSame('Search things', self::build()['placeholder']);
        $this->assertSame('Search, or type status: …',
                          self::build(['keywords' => [['token' => 'status:draft', 'label' => 'Drafts'],
                                                      ['token' => 'author:me', 'label' => 'Mine']]])['placeholder']);
        $this->assertSame('Search, or type home: …',
                          self::build(['keywords' => [['token' => 'home:yes', 'label' => 'Home']]])['placeholder']);
    }

    public function testListKeywordsChangesTheSuggestionsOfAList(): void {
        \Trigger::current()->priorities['list_keywords'][] = [
            'priority' => 10,
            'function' => function($keywords, $action) {
                if ($action == 'manage_things')
                    array_unshift($keywords, ['token' => 'colour:red', 'label' => 'Red']);

                return $keywords;
            },
        ];

        $listing = self::build(['keywords' => [['token' => 'status:draft', 'label' => 'Drafts']]]);
        $this->assertSame(['colour:red', 'status:draft'], array_column($listing['keywords'], 'token'));
        $this->assertSame('Search, or type colour: …', $listing['placeholder']);
        $this->assertSame(['colour:red', 'status:draft'], array_column($listing['help_keywords'], 'token'));

        $other = self::build(['action' => 'manage_others', 'keywords' => [['token' => 'status:draft', 'label' => 'Drafts']]]);
        $this->assertSame(['status:draft'], array_column($other['keywords'], 'token'));
    }
}
