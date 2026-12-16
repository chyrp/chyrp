<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;

/** exception_origin(): the file and line shown for an error in a template. */
final class ExceptionOriginTest extends UnitTestCase {
    public static function setUpBeforeClass(): void {
        parent::setUpBeforeClass();
        self::loadTwig();
    }

    public function testATemplateSyntaxErrorGivesTheTemplate(): void {
        $this->assertSame(['file' => 'pages/index.twig', 'line' => 3],
                          exception_origin(new \Twig_SyntaxError('unexpected token', 3, 'pages/index.twig')));
    }

    public function testOthersGiveWhereTheyWereThrown(): void {
        foreach ([new \Twig_TemplateNotFound('missing.twig'), new \Twig_RuntimeError('failed'), new \Twig_SyntaxError('failed', null)] as $exception)
            $this->assertSame(['file' => __FILE__, 'line' => $exception->getLine()], exception_origin($exception));
    }
}
