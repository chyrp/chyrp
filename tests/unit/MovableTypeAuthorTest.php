<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** Which MovableType author is taken to be the person doing the import. */
#[RunTestsInSeparateProcesses]
final class MovableTypeAuthorTest extends UnitTestCase {
    private static function is_importer(array $author, array $visitor): bool {
        self::load('controller/admin/Import.php');

        $author += array('author_name' => 'other', 'author_nickname' => '', 'author_url' => '', 'author_email' => '');
        $visitor += array('login' => 'admin', 'full_name' => '', 'website' => '', 'email' => '');

        return (new \ReflectionMethod(\AdminImport::class, 'is_importer'))->invoke(null, $author, (object) $visitor);
    }

    public function testEmptyFieldsNeverMatch(): void {
        $this->assertFalse(self::is_importer(array(), array()));
        $this->assertFalse(self::is_importer(array('author_nickname' => null, 'author_url' => null, 'author_email' => null),
                                             array('full_name' => null, 'website' => null, 'email' => null)));
    }

    public function testTheSameLoginOrAddressStillMatches(): void {
        $this->assertTrue(self::is_importer(array('author_name' => 'admin'), array()));
        $this->assertTrue(self::is_importer(array('author_nickname' => 'admin'), array()));
        $this->assertTrue(self::is_importer(array('author_email' => 'a@example.org'), array('email' => 'a@example.org')));
    }
}
