<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** Group::permission_sections() puts every permission in one section, by subject and action. */
#[RunTestsInSeparateProcesses]
#[RequiresPhpExtension('pdo_sqlite')]
final class PermissionSectionsTest extends UnitTestCase {
    private const PERMISSIONS = ['add_aggregate', 'add_comment', 'add_comment_private', 'add_post', 'change_settings', 'code_in_comments',
                                 'delete_own_post', 'delete_post', 'edit_own_post', 'edit_post', 'like_post', 'manage_attachments',
                                 'view_own_draft', 'view_draft', 'view_page', 'view_private', 'view_scheduled', 'view_site'];

    protected function setUp(): void {
        $level = error_reporting(E_ALL & ~E_DEPRECATED);
        self::load('class/Model.php');
        self::load('model/Group.php');
        require_once __DIR__.'/../src/attachment_stubs.php';
        self::load('class/SQL.php');
        error_reporting($level);

        \Config::current()->enabled_modules = ['plain', 'first', 'second'];
        \Config::current()->enabled_feathers = ['drawing'];

        $sql = \SQL::current();
        $sql->connect();
        $sql->query('CREATE TABLE permissions (id VARCHAR(100), name VARCHAR(100), group_id INTEGER, PRIMARY KEY (id, group_id))');
        foreach (self::PERMISSIONS as $id)
            $sql->insert('permissions', ['id' => $id, 'name' => $id, 'group_id' => 0]);
        $sql->insert('permissions', ['id' => 'view_site', 'name' => 'view_site', 'group_id' => 1]);
    }

    /** @return array<string, array{array<string, string[]>, string[]}> */
    private function sections(): array {
        $sections = [];
        foreach (\Group::permission_sections() as $section)
            $sections[$section['id']] = [array_map(fn ($list) => array_column($list, 'id'), $section['actions']), array_column($section['others'], 'id')];
        return $sections;
    }

    public function testPermissionsAreSortedBySubjectAndAction(): void {
        $none = ['view' => [], 'add' => [], 'edit' => [], 'delete' => []];
        $this->assertSame([
            'site' => [[], ['view_site', 'change_settings']],
            'posts' => [['view' => ['view_private', 'view_scheduled'], 'add' => ['add_post'], 'edit' => ['edit_post', 'edit_own_post'],
                         'delete' => ['delete_post', 'delete_own_post']], ['like_post']],
            'drafts' => [['view' => ['view_draft', 'view_own_draft']] + $none, []],
            'pages' => [['view' => ['view_page']] + $none, []],
            'comments' => [array_replace($none, ['add' => ['add_comment', 'add_comment_private']]), ['code_in_comments']],
            'other' => [array_replace($none, ['add' => ['add_aggregate']]), ['manage_attachments']],
        ], $this->sections());
    }

    public function testEveryPermissionIsListedOnce(): void {
        $listed = [];
        foreach ($this->sections() as [$actions, $others])
            $listed = [...$listed, ...array_merge(...array_values($actions), ...[$others])];

        sort($listed);
        $expected = self::PERMISSIONS;
        sort($expected);
        $this->assertSame($expected, $listed);
    }

    /** A catalogue with these translations, as load_translator() keeps it. */
    private static function catalogue(array $texts): object {
        return new class($texts) {
            public function __construct(private array $texts) {}

            public function text(string $text): string {
                return $this->texts[$text] ?? $text;
            }
        };
    }

    public function testAModulesPermissionsAreTranslatedByTheModule(): void {
        $GLOBALS['l10n'] = ['chyrp' => self::catalogue(['edit_post' => 'Core', 'like_post' => 'Core', 'add_comment' => 'Core']),
                            'plain' => self::catalogue([]),
                            'first' => self::catalogue(['like_post' => 'First', 'edit_post' => 'First']),
                            'second' => self::catalogue(['add_comment' => 'Second']),
                            'drawing' => self::catalogue(['add_aggregate' => 'Drawing']),
                            'disabled' => self::catalogue(['manage_attachments' => 'Disabled'])];

        $domains = [];
        foreach (\Group::permission_sections() as $section)
            foreach ([...array_values($section['actions']), $section['others']] as $permissions)
                $domains += array_column($permissions, 'domain', 'id');

        unset($GLOBALS['l10n']);
        $this->assertSame(['like_post' => 'first', 'add_comment' => 'second', 'add_aggregate' => 'drawing'],
                          array_filter($domains, fn($domain) => $domain != 'chyrp'));
        $this->assertCount(count(self::PERMISSIONS), $domains);
    }
}
