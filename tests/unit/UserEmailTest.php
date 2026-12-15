<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Finding a user by username or e-mail address, keeping addresses unique and
 * storing no address as NULL, on an in-memory SQLite database. Each test runs
 * in its own process with the Attachments stand-ins (attachment_stubs.php).
 */
#[RunTestsInSeparateProcesses]
#[RequiresPhpExtension('pdo_sqlite')]
final class UserEmailTest extends UnitTestCase {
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

    private static function user(string $login, ?string $email, string $password = 'secret'): int {
        \SQL::current()->insert('users', ['login' => $login, 'password' => \User::hashPassword($password), 'email' => $email]);
        return (int) \SQL::current()->latest('users');
    }

    private static function email(int $id): ?string {
        $email = \SQL::current()->select('users', 'email', ['id' => $id])->fetchColumn();
        return ($email === false) ? null : $email;
    }

    public function testAUserIsFoundByUsernameOrAddressInAnyCase(): void {
        $id = self::user('alice', 'Alice@Example.test');

        $this->assertSame($id, (int) \User::identify('alice')->id);
        $this->assertSame($id, (int) \User::identify('alice@example.TEST')->id);
        $this->assertSame($id, (int) \User::check('ALICE@example.test', 'secret')->id);
        $this->assertFalse(\User::check('alice@example.test', 'wrong'));
        $this->assertFalse(\User::identify('nobody@example.test'));
        $this->assertFalse(\User::identify(''));
    }

    public function testTheUsernameComesFirstAndTheAddressStillWorks(): void {
        $owner = self::user('bob', 'bob@example.test', 'bobs');
        $other = self::user('bob@example.test', 'other@example.test', 'others');

        $this->assertSame($other, (int) \User::identify('bob@example.test')->id);
        $this->assertSame($other, (int) \User::check('bob@example.test', 'others')->id);
        $this->assertSame($owner, (int) \User::check('bob@example.test', 'bobs')->id);
    }

    public function testASharedAddressFindsNoOne(): void {
        self::user('carol', 'shared@example.test');
        self::user('dave', 'SHARED@example.test');

        $this->assertFalse(\User::identify('shared@example.test'));
        $this->assertFalse(\User::check('shared@example.test', 'secret'));
        $this->assertNotFalse(\User::check('dave', 'secret'));
    }

    public function testAnAddressIsUsedByAnotherUserInAnyCase(): void {
        $id = self::user('erin', 'erin@example.test');

        $this->assertTrue(\User::email_used('ERIN@example.test'));
        $this->assertFalse(\User::email_used('erin@example.test', $id));
        $this->assertFalse(\User::email_used('frank@example.test'));
        $this->assertFalse(\User::email_used(''));
    }

    public function testNoAddressIsStoredAsNull(): void {
        $user = \User::add('grace', 'secret', '');
        $this->assertNull(self::email((int) $user->id));

        $user->update(null, null, 'grace@example.test');
        $this->assertSame('grace@example.test', self::email((int) $user->id));

        (new \User($user->id))->update(null, null, '');
        $this->assertNull(self::email((int) $user->id));

        $id = self::user('heidi', null);
        (new \User($id))->update(null, null, null, 'Heidi');
        $this->assertNull(self::email($id));
    }

    public function testTheIndexKeepsAddressesUnique(): void {
        self::user('heidi', null);
        self::user('ivan', 'ivan@example.test');

        $this->assertTrue(add_users_email_index());
        $this->assertNull(add_users_email_index());

        self::user('judy', null);
        $this->expectExceptionMessage('UNIQUE');
        \SQL::current()->query('INSERT INTO users (login, email) VALUES (\'mallory\', \'ivan@example.test\')', [], true);
    }

    public function testSharedAddressesAreFoundWithTheirUsers(): void {
        self::user('kim', 'kim@example.test');
        self::user('lee', 'Shared@example.test');
        self::user('max', 'shared@EXAMPLE.test');
        self::user('ned', null);
        self::user('oli', null);

        $this->assertSame(['shared@example.test' => ['lee', 'max']], shared_user_emails());

        \SQL::current()->update('users', ['login' => 'max'], ['email' => 'max@example.test']);
        $this->assertSame([], shared_user_emails());
        $this->assertTrue(add_users_email_index());
    }
}
