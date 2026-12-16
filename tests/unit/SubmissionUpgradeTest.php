<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** The Submission module's upgrader corrects the name of its permission, and leaves everything else alone. */
#[RunTestsInSeparateProcesses]
#[RequiresPhpExtension('pdo_sqlite')]
final class SubmissionUpgradeTest extends UnitTestCase {
    protected function setUp(): void {
        $level = error_reporting(E_ALL & ~E_DEPRECATED);
        self::load('helpers/i18n.php');
        require_once __DIR__.'/../src/upgrade_stubs.php';
        self::load('class/Model.php');
        require_once __DIR__.'/../src/attachment_stubs.php';
        self::load('class/SQL.php');
        error_reporting($level);

        $sql = \SQL::current();
        $sql->connect();
        $sql->query('CREATE TABLE __permissions (id VARCHAR(100), name VARCHAR(100), group_id INTEGER, PRIMARY KEY (id, group_id))');
        foreach ([['submit_article', 'Submit Aritcles', 0], ['submit_article', 'Submit Aritcles', 3], ['view_site', 'View Site', 0]] as [$id, $name, $group])
            $sql->insert('permissions', ['id' => $id, 'name' => $name, 'group_id' => $group]);
    }

    public function testTheNameIsCorrectedOnce(): void {
        ob_start();
        require self::ROOT.'/modules/submission/upgrades.php';
        $first = ob_get_clean();
        ob_start();
        \rename_submission_permission();
        $second = ob_get_clean();

        $this->assertStringContainsString('done', $first);
        $this->assertSame('', $second);
        $this->assertSame([['submit_article', 'Submit Articles', 0], ['submit_article', 'Submit Articles', 3], ['view_site', 'View Site', 0]],
                          array_map(fn ($row) => [$row['id'], $row['name'], (int) $row['group_id']],
                                    \SQL::current()->select('permissions', ['id', 'name', 'group_id'], null, ['id ASC', 'group_id ASC'])->fetchAll()));
    }
}
