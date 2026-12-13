<?php

namespace Chyrp\Tests;

/**
 * Base class for unit tests of Chyrp's own PHP code. Loads the helper
 * functions and bundled libraries without starting the app: no database,
 * no running site, no network.
 */
abstract class UnitTestCase extends \PHPUnit\Framework\TestCase
{
    protected const ROOT = __DIR__."/../..";

    public static function setUpBeforeClass(): void
    {
        if (!function_exists("fix")) {
            if (!defined("INCLUDES_DIR"))
                define("INCLUDES_DIR", realpath(self::ROOT."/includes"));
            $level = error_reporting(E_ALL & ~E_DEPRECATED);   # as Chyrp itself runs
            require_once INCLUDES_DIR."/helpers.php";
            require_once INCLUDES_DIR."/lib/packages/autoload.php";
            error_reporting($level);
        }
    }

    /**
     * Loads the template engine (includes/class/Twig/) with stand-ins for the
     * Chyrp classes it calls at run time (see twig_stubs.php).
     */
    protected static function loadTwig(): void
    {
        if (!defined("ADMIN"))
            define("ADMIN", false);
        require_once __DIR__."/twig_stubs.php";

        # Twig keeps its filter table and current template in globals. Loaded
        # from inside a method, they would be that method's local variables,
        # so the file is required here, after declaring them global.
        global $twig_filters, $twig_current_template;
        require_once realpath(self::ROOT."/includes/class/Twig.php");
    }

    /** Loads one of Chyrp's class files, e.g. "class/Update.php". */
    protected static function load(string $file): void
    {
        require_once realpath(self::ROOT."/includes/".$file);
    }
}
