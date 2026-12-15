<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Logins in any letter case on SQLite, which compares text case-sensitively:
 * finding a user, the "in use" check, the indexes on LOWER(login) and
 * LOWER(email) and the upgrade's list of logins that differ only in case.
 * Each test runs in its own process, with UPGRADING on (so that a failed
 * index is reported, not shown as an error) and the Attachments stand-ins.
 */
#[RunTestsInSeparateProcesses]
#[RequiresPhpExtension('pdo_sqlite')]
final class UserLoginCaseTest extends UnitTestCase {
    protected function setUp(): void {
        define('UPGRADING', true);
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
                                                    email VARCHAR(128) DEFAULT NULL, approved BOOLEAN DEFAULT 1, UNIQUE (login))');
    }

    private static function user(string $login, ?string $email = null, string $password = 'secret'): int {
        \SQL::current()->insert('users', ['login' => $login, 'password' => \User::hashPassword($password), 'email' => $email]);
        return (int) \SQL::current()->latest('users');
    }

    public function testALoginInAnotherCaseFindsTheUser(): void {
        $id = self::user('alice');

        $this->assertSame($id, (int) \User::identify('ALICE')->id);
        $this->assertSame($id, (int) \User::check('Alice', 'secret')->id);
        $this->assertFalse(\User::check('Alice', 'wrong'));
    }

    public function testAnExactLoginComesFirst(): void {
        $upper = self::user('Admin', null, 'upper');
        $lower = self::user('admin', null, 'lower');

        $this->assertSame($upper, (int) \User::check('Admin', 'upper')->id);
        $this->assertSame($lower, (int) \User::check('admin', 'lower')->id);
        $this->assertFalse(\User::identify('ADMIN'), 'A login two users have in other letter cases found one of them.');
    }

    public function testTheAuthorKeywordFindsALoginInAnotherCase(): void {
        $id = self::user('alice');
        self::user('Admin');
        self::user('admin');

        $this->assertSame($id, (int) keywords('author:ALICE', '')[0]['user_id']);
        $this->assertSame(0, keywords('author:ADMIN', '')[0]['user_id'], 'A login two users have in other letter cases found one of them.');
        $this->assertSame(0, keywords('author:nobody', '')[0]['user_id']);
    }

    public function testNamedIgnoresAnArray(): void {
        self::user('alice');

        $this->assertFalse(\User::named(['alice']));
    }

    public function testALoginIsUsedInAnyCase(): void {
        $id = self::user('bob');

        $this->assertTrue(\User::login_used('BOB'));
        $this->assertFalse(\User::login_used('Bob', $id));
        $this->assertFalse(\User::login_used('carol'));
    }

    public function testTheIndexesKeepLoginsAndAddressesUniqueInAnyCase(): void {
        self::user('dave', 'dave@example.test');

        $this->assertTrue(add_users_lower_index('login'));
        $this->assertTrue(add_users_lower_index('email'));
        $this->assertNull(add_users_lower_index('login'));

        $this->assertFalse(\SQL::current()->query("INSERT INTO users (login) VALUES ('DAVE')"));
        $this->assertFalse(\SQL::current()->query("INSERT INTO users (login, email) VALUES ('erin', 'DAVE@example.test')"));
        $this->assertNotFalse(\SQL::current()->query("INSERT INTO users (login) VALUES ('erin')"));
    }

    public function testLoginsThatDifferOnlyInCaseAreListed(): void {
        self::user('Frank');
        $second = self::user('frank');
        self::user('grace');

        $this->assertSame(['frank' => ['Frank', 'frank']], shared_user_logins());
        $this->assertFalse(add_users_lower_index('login'));

        \SQL::current()->update('users', ['id' => $second], ['login' => 'frank2']);
        $this->assertSame([], shared_user_logins());
        $this->assertTrue(add_users_lower_index('login'));
    }
}
