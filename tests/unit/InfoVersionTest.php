<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;

/** Every bundled info.yaml has its version as text, so "1.0" isn't read as the number 1 (#737). */
final class InfoVersionTest extends UnitTestCase {
    public function testVersionsAreText(): void {
        self::load('lib/YAML.php');

        $files = array_merge(glob(self::ROOT.'/{modules,feathers,themes,admin/themes}/*/info.yaml', GLOB_BRACE),
                             glob(__DIR__.'/../{modules,feathers}/*/info.yaml', GLOB_BRACE));
        $this->assertNotEmpty($files);

        foreach ($files as $file) {
            $info = \YAML::load($file);
            $name = str_replace(realpath(self::ROOT).'/', '', realpath($file));
            $this->assertArrayHasKey('version', $info, $name);
            $this->assertIsString($info['version'], "$name has an unquoted version.");
        }
    }
}
