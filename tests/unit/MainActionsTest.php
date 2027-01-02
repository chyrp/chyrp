<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\MainActions;
use Chyrp\Tests\UnitTestCase;

/**
 * Every action of the main controller is still a public method of
 * MainController that takes no required parameters, which is what Route asks
 * of a responder, and the actions that parse() gives arguments keep them
 * (#892). The list is MainActions, the one the HTTP test requests.
 */
final class MainActionsTest extends UnitTestCase {
    public static function setUpBeforeClass(): void {
        parent::setUpBeforeClass();
        self::load('controller/Main.php');
    }

    public function testEveryActionIsAResponder(): void {
        $this->assertCount(19, MainActions::answers());

        foreach (array_keys(MainActions::answers()) as $action) {
            $this->assertTrue(method_exists(\MainController::class, $action), $action);
            $method = new \ReflectionMethod(\MainController::class, $action);
            $this->assertTrue($method->isPublic(), $action);
            $this->assertFalse($method->isStatic(), $action);
            $this->assertSame(0, $method->getNumberOfRequiredParameters(), $action);
        }
    }

    public function testTheActionsThatTakeArgumentsKeepThem(): void {
        $parameters = function (string $action): array {
            $list = [];
            foreach ((new \ReflectionMethod(\MainController::class, $action))->getParameters() as $parameter)
                $list[$parameter->getName()] = $parameter->getDefaultValue();
            return $list;
        };

        $this->assertSame(['attrs' => null, 'rest' => '', 'add_slash' => false], $parameters('view'));
        $this->assertSame(['urls' => null], $parameters('page'));
        $this->assertSame(['posts' => null], $parameters('feed'));
    }

    public function testPartIsNotAnAction(): void {
        $this->assertFalse((new \ReflectionMethod(\MainController::class, 'part'))->isPublic());
        $this->assertStringContainsString("array('__construct', 'parse', 'part', 'post_from_url', 'display', 'current')",
                                          file_get_contents(self::ROOT.'/includes/controller/Main.php'));
    }
}
