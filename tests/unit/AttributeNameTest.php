<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** Posts only save options, and exports only write attributes, whose names can be the names of XML elements. */
#[RunTestsInSeparateProcesses]
final class AttributeNameTest extends UnitTestCase {
    public static function setUpBeforeClass(): void {
        parent::setUpBeforeClass();
        $level = error_reporting(E_ALL & ~E_DEPRECATED);
        self::load('class/Model.php');
        self::load('model/Post.php');
        error_reporting($level);
    }

    public function testNames(): void {
        foreach (['title', 'category_id', 'alt_text', '_x', 'A-b.2', 'comment_status'] as $name)
            $this->assertTrue(\Post::is_attribute_name($name), $name);

        foreach (['', '1st', 0, 'a b', "a\n", 'a>b', 'a/b', 'a:b', 'a"b', '<a', 'é', '-a'] as $name)
            $this->assertFalse(\Post::is_attribute_name($name), (string) $name);
    }

    public function testExportsSkipOtherNames(): void {
        $this->assertStringContainsString("if (\$key != 'pending_trackbacks' and Post::is_attribute_name(\$key))",
                                          file_get_contents(self::ROOT.'/includes/controller/admin/Export.php'));
    }
}
