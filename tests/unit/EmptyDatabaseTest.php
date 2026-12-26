<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;

/**
 * An installed site whose database has no tables shows Chyrp's database error page on the home page, also when
 * Route was loaded before the error and the page builds the main controller before startup knows about theme previews.
 * The site is installed with `php install.php` on SQLite in a temporary folder, then its database is emptied.
 */
#[RequiresPhpExtension('pdo_sqlite')]
final class EmptyDatabaseTest extends UnitTestCase {
    private static string $site;

    public static function setUpBeforeClass(): void {
        parent::setUpBeforeClass();
        self::$site = sys_get_temp_dir().'/chyrp-empty-'.bin2hex(random_bytes(6));
        mkdir(self::$site.'/includes/caches', 0755, true);

        foreach (['index.php', 'install.php', 'includes/common.php'] as $file)
            copy(self::ROOT.'/'.$file, self::$site.'/'.$file);

        foreach (glob(realpath(self::ROOT.'/includes').'/*') as $path)
            if (!preg_match('/^(config|database|backup-).*\.php$|^caches$|^common\.php$/', basename($path)))
                symlink($path, self::$site.'/includes/'.basename($path));

        foreach (['admin', 'feathers', 'modules', 'themes'] as $folder)
            symlink(realpath(self::ROOT.'/'.$folder), self::$site.'/'.$folder);

        [$status, $out] = self::php(['install.php', '--db-adapter=sqlite', '--db-name='.self::$site.'/chyrp.db',
                                     '--site-url=http://blog.example.test', '--admin-email=owner@example.test',
                                     '--admin-password=Adm1n-pass-for-the-empty-test']);
        if ($status !== 0)
            self::fail('php install.php failed: '.$out);

        file_put_contents(self::$site.'/chyrp.db', '');
    }

    public static function tearDownAfterClass(): void {
        exec('rm -rf '.escapeshellarg(self::$site));
    }

    /** Runs PHP in the site's folder. @return array{int, string} The exit status, and stdout and stderr together. */
    private static function php(array $arguments): array {
        $options = ['-d', 'display_errors=1', '-d', 'log_errors=0', '-d', 'error_reporting='.(E_ALL & ~E_DEPRECATED)];
        $process = proc_open(array_merge([PHP_BINARY], $options, $arguments), [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes, self::$site,
                             array_filter(getenv(), fn($name) => !str_starts_with($name, 'CHYRP_'), ARRAY_FILTER_USE_KEY));
        $out = stream_get_contents($pipes[1]);
        fclose($pipes[1]);

        return [proc_close($process), $out];
    }

    /** The home page as a guest gets it, with the given code run before index.php. */
    private function home(string $before = ''): string {
        $code = '$_SERVER["HTTP_HOST"] = "blog.example.test"; $_SERVER["REQUEST_URI"] = "/"; $_SERVER["SCRIPT_NAME"] = "/index.php";'.
                '$_SERVER["SERVER_PORT"] = 80; $_SERVER["REQUEST_METHOD"] = "GET"; '.$before.' require "index.php";';

        return self::php(['-r', $code])[1];
    }

    private function assertDatabaseErrorPage(string $page): void {
        $this->assertStringContainsString('<h1>Database Error</h1>', $page);
        $this->assertStringContainsString('The database couldn\'t answer this request.', html_entity_decode($page, ENT_QUOTES));
        foreach (['Fatal error', 'Warning:', 'Notice:', 'Uncaught', 'Undefined'] as $message)
            $this->assertStringNotContainsString($message, $page);
    }

    public function testTheHomePageShowsTheDatabaseError(): void {
        $this->assertDatabaseErrorPage($this->home());
    }

    public function testTheErrorPageWorksWithRouteAlreadyLoaded(): void {
        $page = $this->home('require "includes/class/Route.php";');

        $this->assertDatabaseErrorPage($page);
        $this->assertStringContainsString('class="big login"', $page);
    }
}
