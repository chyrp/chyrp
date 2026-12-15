<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Adding and updating users with values left out raises nothing and stores
 * what it did before, on an in-memory SQLite database. Each test runs in its
 * own process with the Attachments stand-ins (attachment_stubs.php).
 */
#[RunTestsInSeparateProcesses]
#[RequiresPhpExtension('pdo_sqlite')]
final class UserNullValuesTest extends UnitTestCase {
    protected function setUp(): void {
        $level = error_reporting(E_ALL & ~E_DEPRECATED);
        self::load('class/Model.php');
        require_once __DIR__.'/../src/attachment_stubs.php';
        self::load('class/SQL.php');
        self::load('helpers/schema.php');
        self::load('lib/PasswordHash.php');
        self::load('model/User.php');
        error_reporting($level);

        \SQL::current()->connect();
        \SQL::current()->query('CREATE TABLE users (id INTEGER PRIMARY KEY, login VARCHAR(64) DEFAULT \'\', password VARCHAR(60) DEFAULT \'\',
                                                    email VARCHAR(128) DEFAULT NULL, full_name VARCHAR(250) DEFAULT \'\',
                                                    bio VARCHAR(250) DEFAULT \'\', website VARCHAR(128) DEFAULT \'\',
                                                    avatar VARCHAR(250) DEFAULT \'\', approved BOOLEAN DEFAULT 1,
                                                    token VARCHAR(40) DEFAULT NULL, group_id INTEGER DEFAULT 0,
                                                    joined_at DATETIME DEFAULT NULL, UNIQUE (login))');
        \SQL::current()->query('CREATE TABLE sessions (id VARCHAR(40), user_id INTEGER)');
        \Config::current()->set('default_group', 2);
    }

    /** @return string[] */
    private static function errors(callable $run): array {
        $errors = [];
        set_error_handler(function (int $level, string $text, string $file, int $line) use (&$errors): bool {
            $errors[] = basename($file).':'.$line.' '.$text;
            return true;
        });

        try {
            $run();
        } finally {
            restore_error_handler();
        }

        return $errors;
    }

    /** @return array<string, mixed> */
    private static function row(int $id): array {
        return \SQL::current()->select('users', 'full_name, bio, avatar, email', ['id' => $id])->fetch();
    }

    public function testAddingAUserWithoutOptionalValuesRaisesNothing(): void {
        $user = null;

        $this->assertSame([], self::errors(function () use (&$user): void {
            $user = \User::add('dana', 'secret', '', null, null);
        }));
        $this->assertSame(['full_name' => '', 'bio' => '', 'avatar' => '', 'email' => null], self::row((int) $user->id));
        $this->assertSame((int) $user->id, (int) \User::check('dana', 'secret')->id);
    }

    public function testUpdatingAUserRaisesNothing(): void {
        $user = \User::add('erin', 'secret', '');

        $this->assertSame([], self::errors(function () use ($user): void {
            $user->update(null, null, 'erin@example.test');
        }));
        $this->assertSame(['full_name' => '', 'bio' => '', 'avatar' => '', 'email' => 'erin@example.test'], self::row((int) $user->id));
    }
}
