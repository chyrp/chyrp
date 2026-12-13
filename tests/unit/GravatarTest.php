<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;

/** User::gravatar() and User::avatar(): the Gravatar address and the Gravatar settings. */
#[\PHPUnit\Framework\Attributes\IgnoreDeprecations]
final class GravatarTest extends UnitTestCase {
    private const HASH = '0bc83cb571cd1c50ba6f3e8a78ef1346';

    public static function setUpBeforeClass(): void {
        parent::setUpBeforeClass();
        require_once __DIR__.'/../src/read_more_stubs.php';
        self::load('class/Model.php');
        self::load('model/User.php');
    }

    protected function setUp(): void {
        $config = \Config::current();
        $config->enable_gravatar = true;
        $config->gravatar_default = 'identicon';
        $config->chyrp_url = 'https://example.test';
        $config->uploads_path = '/uploads/';
    }

    private static function user(string $email, string $avatar = ''): \User {
        $user = (new \ReflectionClass(\User::class))->newInstanceWithoutConstructor();
        $user->email = $email;
        $user->avatar = $avatar;
        return $user;
    }

    public function testTheAddressHashesTheTrimmedLowerCasedEmail(): void {
        $this->assertSame(md5('myemailaddress@example.com'), self::HASH);
        $this->assertSame('https://www.gravatar.com/avatar/'.self::HASH, self::user('myemailaddress@example.com')->gravatar());
        $this->assertSame('https://www.gravatar.com/avatar/'.self::HASH, self::user(" MyEmailAddress@Example.com \n")->gravatar());
    }

    public function testTheAddressIsEmptyWithGravatarOffOrWithoutAnEmail(): void {
        $this->assertSame('', self::user('')->gravatar());

        \Config::current()->enable_gravatar = false;
        $this->assertSame('', self::user('myemailaddress@example.com')->gravatar());
    }

    public function testAvatarPrefersTheUsersOwnImage(): void {
        $this->assertSame('https://example.test/includes/thumb.php?file=../uploads/me.png&amp;max_width=40',
                          self::user('myemailaddress@example.com', 'me.png')->avatar(40));
    }

    public function testAvatarFallsBackToTheGravatarWithTheDefaultImage(): void {
        $user = self::user('MyEmailAddress@example.com');

        $this->assertSame('https://www.gravatar.com/avatar/'.self::HASH.'?s=40&amp;d=identicon', $user->avatar(40));
        $this->assertSame('<img class="avatar" src="https://www.gravatar.com/avatar/'.self::HASH.'?s=40&amp;d=identicon" alt="" />', $user->avatar(40, true));

        \Config::current()->gravatar_default = '';
        $this->assertSame('https://www.gravatar.com/avatar/'.self::HASH.'?s=40', $user->avatar(40));
    }

    public function testAvatarIsEmptyWithGravatarOffAndNoImageOfItsOwn(): void {
        \Config::current()->enable_gravatar = false;

        $this->assertSame('', self::user('myemailaddress@example.com')->avatar(40));
        $this->assertSame('', self::user('myemailaddress@example.com')->avatar(40, true));
    }

    public function testTheHelperBuildsHttpsAddresses(): void {
        $this->assertSame('https://www.gravatar.com/avatar/'.self::HASH.'?s=40&amp;d=identicon&amp;r=g',
                          get_gravatar(' MyEmailAddress@Example.com ', 40, 'identicon'));
        $this->assertSame('https://www.gravatar.com/avatar/'.self::HASH.'?s=40&amp;r=g', get_gravatar('myemailaddress@example.com', 40, ''));
        $this->assertSame('<img src="https://www.gravatar.com/avatar/'.self::HASH.'?s=80&amp;d=mp&amp;r=g" alt="&quot;x&quot;" />',
                          get_gravatar('myemailaddress@example.com', 80, 'mp', 'g', true, ['alt' => '"x"']));
    }
}
