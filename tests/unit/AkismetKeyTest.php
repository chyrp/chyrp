<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** Saving Settings → Comments with an empty Akismet key removes the saved key, and a form without the field keeps it (#723). */
#[RunTestsInSeparateProcesses]
final class AkismetKeyTest extends UnitTestCase {
    private static function save(array $fields): ?string {
        $level = error_reporting(E_ALL & ~E_DEPRECATED);
        self::load('class/Model.php');
        require_once __DIR__.'/../src/attachment_stubs.php';
        eval('class Flash { static function notice() {} static function warning() {} }');
        require_once self::ROOT.'/modules/comments/comments.php';
        error_reporting($level);

        \Group::$permissions = ['change_settings'];
        \Config::current()->akismet_api_key = 'saved';
        $_POST = $fields + ['hash' => 'key', 'allowed_comment_html' => 'em', 'default_comment_status' => 'denied',
                            'comments_per_page' => '25', 'auto_reload_comments' => '30'];
        \Comments::admin_comment_settings(null);

        return \Config::current()->akismet_api_key;
    }

    public function testAnEmptyFieldRemovesTheKey(): void {
        $this->assertNull(self::save(['akismet_api_key' => '']));
    }

    public function testSpacesCountAsEmpty(): void {
        $this->assertNull(self::save(['akismet_api_key' => ' ']));
    }

    public function testWithoutTheFieldTheKeyIsKept(): void {
        $this->assertSame('saved', self::save([]));
    }
}
