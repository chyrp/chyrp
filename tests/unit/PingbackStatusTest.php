<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;

/** The Comments module refuses pingbacks to posts whose comments aren't open. */
#[\PHPUnit\Framework\Attributes\IgnoreDeprecations]
final class PingbackStatusTest extends UnitTestCase {
    public static function setUpBeforeClass(): void {
        parent::setUpBeforeClass();
        $level = error_reporting(E_ALL & ~E_DEPRECATED);
        require_once __DIR__.'/../src/read_more_stubs.php';
        self::load('class/Model.php');
        self::load('class/Modules.php');
        self::load('lib/ixr.php');
        require_once realpath(self::ROOT.'/modules/comments/comments.php');
        error_reporting($level);
    }

    public function testClosedPostsRefusePingbacks(): void {
        $comments = (new \ReflectionClass(\Comments::class))->newInstanceWithoutConstructor();
        foreach (['closed', 'private', 'registered_only'] as $status) {
            $error = $comments->pingback((object) ['id' => 1, 'comment_status' => $status], 'to', 'from', 'title', 'excerpt');
            $this->assertInstanceOf(\IXR_Error::class, $error, "A post with $status comments took a pingback.");
            $this->assertSame(49, $error->code);
        }
    }
}
