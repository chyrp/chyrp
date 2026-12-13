<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;

/** Flash::serve(): served messages leave nothing behind in the session. */
#[\PHPUnit\Framework\Attributes\IgnoreDeprecations]
final class FlashTest extends UnitTestCase
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::load("class/Flash.php");
    }

    protected function tearDown(): void
    {
        $_SESSION = array();
    }

    public function testServedMessagesAreRemovedFromTheSession(): void
    {
        $_SESSION = array("notices" => array("Saved."), "warnings" => array("Careful."), "user_id" => 1);

        $this->assertSame(array("Saved."), \Flash::current()->notices());
        $this->assertSame(array("Careful."), \Flash::current()->warnings());
        $this->assertSame(array("user_id" => 1), $_SESSION, "Served messages were left in the session.");
    }

    public function testServingWithNoMessagesAddsNothing(): void
    {
        $_SESSION = array();
        \Flash::current()->all();
        $this->assertSame(array(), $_SESSION);
    }
}
