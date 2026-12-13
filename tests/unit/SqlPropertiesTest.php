<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;

/** SQL and Query declare the properties they set, so PHP 8.2+ reports no dynamic properties. */
final class SqlPropertiesTest extends UnitTestCase {
    /** @return string What the upgrader's database calls print, run in their own PHP process with every error shown. */
    private function run_upgrader_queries(): string {
        $root = addslashes(realpath(self::ROOT));
        $code = 'define("MAIN_DIR", "'.$root.'"); define("INCLUDES_DIR", MAIN_DIR."/includes"); '.
                'define("UPGRADING", true); define("INSTALLING", false); define("DEBUG", true); '.
                'require INCLUDES_DIR."/helpers.php"; '.
                'class Config { static function get($setting) { '.
                'return array("adapter" => "none", "host" => "localhost", "port" => 3306, "username" => "chyrp", '.
                '"password" => "secret", "database" => "chyrp", "prefix" => "chyrp_"); } } '.
                'error_reporting(E_ALL); '.
                'require INCLUDES_DIR."/class/SQL.php"; '.
                '$sql = SQL::current(); $sql->connect(); '.
                '$sql->query("SELECT id FROM __posts WHERE id = :id", array(":id" => true)); '.
                'echo "done";';
        exec(escapeshellarg(PHP_BINARY).' -d error_reporting="E_ALL&~E_DEPRECATED" -d display_errors=1 -r '.escapeshellarg($code).' 2>&1', $out, $status);
        $this->assertSame(0, $status, implode("\n", $out));
        return implode("\n", $out);
    }

    public function testNoDynamicProperties(): void {
        $this->assertSame('done', $this->run_upgrader_queries());
    }
}
