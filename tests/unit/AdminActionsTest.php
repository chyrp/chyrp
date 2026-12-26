<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\AdminActions;
use Chyrp\Tests\UnitTestCase;

/**
 * Every admin action is still a public method of AdminController that takes
 * no required parameters, which is what Route asks of a responder (#851).
 * The list is AdminActions, the one the HTTP test requests.
 */
final class AdminActionsTest extends UnitTestCase {
    public static function setUpBeforeClass(): void {
        parent::setUpBeforeClass();
        self::load('controller/Admin.php');
    }

    public function testEveryActionIsAResponder(): void {
        $this->assertCount(52, AdminActions::answers());

        foreach (array_keys(AdminActions::answers()) as $action) {
            $this->assertTrue(method_exists(\AdminController::class, $action), $action);
            $method = new \ReflectionMethod(\AdminController::class, $action);
            $this->assertTrue($method->isPublic(), $action);
            $this->assertFalse($method->isStatic(), $action);
            $this->assertSame(0, $method->getNumberOfRequiredParameters(), $action);
        }
    }

    public function testPartIsNotAnAction(): void {
        $this->assertFalse((new \ReflectionMethod(\AdminController::class, 'part'))->isPublic());
        $this->assertStringContainsString("'parse', 'part', 'subnav_context'", file_get_contents(self::ROOT.'/includes/controller/Admin.php'));
    }
}
