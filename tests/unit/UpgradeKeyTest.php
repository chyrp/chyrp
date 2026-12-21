<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;

/**
 * upgrade.php runs only for someone who enters the site's secure_hashkey, also
 * on sites from before Chyrp had one, and prints the names of the settings it
 * changes, never their values.
 */
final class UpgradeKeyTest extends UnitTestCase {
    private const PROTECTION = "<?php header(\"Status: 403\"); exit(\"Access denied.\"); ?>\n";

    private const SITE = ['name' => 'Old Blog Title', 'description' => 'Old blog description', 'url' => 'http://old-blog.example.test',
                          'email' => 'owner@old-blog.example.test', 'theme' => 'default', 'locale' => 'en_US',
                          'post_url' => '/(year)/(month)/(day)/(url)/', 'enabled_modules' => [], 'enabled_feathers' => ['text']];

    private const DATABASE = ['host' => 'db.invalid', 'username' => 'old_db_user', 'password' => 'Pa55-old-db-word',
                              'database' => 'old_db_name', 'prefix' => 'oldpre_'];

    private const KEY = 'Ke7-of-the-old-blog';

    private string $site;

    public static function setUpBeforeClass(): void {
        parent::setUpBeforeClass();
        require_once self::ROOT.'/includes/lib/YAML.php';
    }

    protected function setUp(): void {
        $this->site = sys_get_temp_dir().'/chyrp-upgrade-'.bin2hex(random_bytes(6));
        mkdir($this->site);
        copy(self::ROOT.'/upgrade.php', $this->site.'/upgrade.php');
        exec('cp -R '.escapeshellarg(realpath(self::ROOT.'/includes')).' '.escapeshellarg($this->site.'/includes'), $output, $status);
        $this->assertSame(0, $status);
        foreach (glob($this->site.'/includes/{config,database}*.php', GLOB_BRACE) as $file)
            unlink($file);
    }

    protected function tearDown(): void {
        exec('rm -rf '.escapeshellarg($this->site));
    }

    private static function vars(array $values): string {
        $lines = '';
        foreach ($values as $name => $value)
            $lines.= '        var $'.$name.' = '.var_export($value, true).";\n";

        return $lines;
    }

    /** A Chyrp 1.0.x site: settings and database in PHP classes. */
    private function oldPhpSite(array $extra = []): void {
        file_put_contents($this->site.'/includes/config.php',
                          "<?php\n    class Config {\n".self::vars(self::SITE + $extra)."    }\n    \$config = new Config();\n?>");
        file_put_contents($this->site.'/includes/database.php',
                          "<?php\n    class SQL {\n".self::vars(self::DATABASE)."    }\n    \$sql = new SQL();\n?>");
    }

    /** A Chyrp 1.1.x site: config.yml.php and database.yml.php, the database without an adapter. */
    private function oldYamlSite(string $name, array $extra = []): void {
        file_put_contents($this->site.'/includes/config.'.$name.'.php', self::PROTECTION.\YAML::dump(self::SITE + $extra));
        file_put_contents($this->site.'/includes/database.'.$name.'.php', self::PROTECTION.\YAML::dump(self::DATABASE));
    }

    /** A Chyrp 2.x site with its key. */
    private function newSite(): void {
        file_put_contents($this->site.'/includes/config.yaml.php',
                          self::PROTECTION.\YAML::dump(self::SITE + ['secure_hashkey' => self::KEY, 'chyrp_url' => self::SITE['url'],
                                                                     'sql' => ['adapter' => 'sqlite', 'database' => $this->site.'/db.sqlite', 'prefix' => '']]));
    }

    /** upgrade.php's page for a GET request, or a POST with these fields. */
    private function upgrade(?array $post = null): string {
        $code = '$_SERVER["HTTP_HOST"] = "old-blog.example.test"; $_SERVER["REQUEST_URI"] = "/upgrade.php";'.
                '$_SERVER["REQUEST_METHOD"] = ($argv[2] === "null") ? "GET" : "POST"; $_POST = (array) json_decode($argv[2], true);'.
                'require $argv[1];';
        $process = proc_open([PHP_BINARY, '-d', 'display_errors=1', '-d', 'error_reporting=-1', '-r', $code, $this->site.'/upgrade.php', json_encode($post)],
                             [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes, $this->site);
        $page = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        proc_close($process);

        return $page;
    }

    private function assertNoValues(string $page): void {
        $values = ['username', 'password', 'database', 'prefix'];
        foreach (array_intersect_key(self::DATABASE, array_flip($values)) + ['key' => self::KEY] as $setting => $value)
            $this->assertStringNotContainsString($value, $page, "The page shows the $setting setting's value.");

        foreach (['name', 'description', 'email'] as $setting)
            $this->assertStringNotContainsString(self::SITE[$setting], $page, "The page shows the $setting setting's value.");

        $this->assertStringNotContainsString(' to Array', $page);
    }

    private function assertRefused(string $page, string $file): void {
        $this->assertStringContainsString('Add a key first', $page);
        $this->assertStringContainsString("<code>includes/$file</code>", $page);
        $this->assertStringNotContainsString('name="key"', $page);
        $this->assertStringNotContainsString('Setting ', $page);
        $this->assertStringNotContainsString('class="pane"', $page);
        $this->assertNoValues($page);
        $this->assertFileDoesNotExist($this->site.'/includes/config.yaml.php');
    }

    public function testASiteFromChyrp10WithoutAKeyIsRefused(): void {
        $this->oldPhpSite();

        foreach ([null, ['upgrade' => 'yes'], ['upgrade' => 'yes', 'key' => '']] as $post)
            $this->assertRefused($page = $this->upgrade($post), 'config.php');

        $this->assertStringContainsString('var $secure_hashkey = "your-key";', $page);
    }

    public function testASiteFromChyrp11WithoutAKeyIsRefused(): void {
        $this->oldYamlSite('yml');

        foreach ([null, ['upgrade' => 'yes'], ['upgrade' => 'yes', 'key' => '']] as $post)
            $this->assertRefused($page = $this->upgrade($post), 'config.yml.php');

        $this->assertStringContainsString('secure_hashkey: your-key', $page);
    }

    public function testAnEmptyKeyIsRefused(): void {
        foreach (['', '   ', null] as $empty) {
            $this->oldYamlSite('yml', ['secure_hashkey' => $empty]);

            foreach ([['upgrade' => 'yes'], ['upgrade' => 'yes', 'key' => ''], ['upgrade' => 'yes', 'key' => ' ']] as $post)
                $this->assertRefused($this->upgrade($post), 'config.yml.php');
        }
    }

    public function testANewSiteStillAsksForItsKey(): void {
        $this->newSite();
        $config = file_get_contents($this->site.'/includes/config.yaml.php');

        foreach ([null, ['upgrade' => 'yes'], ['upgrade' => 'yes', 'key' => 'wrong']] as $post) {
            $page = $this->upgrade($post);
            $this->assertStringContainsString('name="key"', $page);
            $this->assertStringContainsString('<code>includes/config.yaml.php</code>', $page);
            $this->assertStringNotContainsString('class="pane"', $page);
            $this->assertStringNotContainsString('Add a key first', $page);
            $this->assertSame($config, file_get_contents($this->site.'/includes/config.yaml.php'));
        }

        $this->assertStringContainsString('That is not this site&rsquo;s security key.', $page);
    }

    public function testTheKeyHolderSeesNoValues(): void {
        $this->oldYamlSite('yaml', ['secure_hashkey' => self::KEY]);

        foreach ([1, 2] as $run) {
            $pages[$run] = $this->upgrade(['upgrade' => 'yes', 'key' => self::KEY]);
            $this->assertStringContainsString('class="pane"', $pages[$run], "Run $run did not start.");
            $this->assertStringContainsString('Connecting to the database... <span class="boo">failed!</span>', $pages[$run]);
            $this->assertStringContainsString('What now?', $pages[$run], "Run $run did not finish.");
            $this->assertNoValues($pages[$run]);
        }

        $this->assertStringContainsString('Setting sql...', $pages[1]);
        $this->assertSame(self::DATABASE['password'],
                          \YAML::loadString(str_replace(self::PROTECTION, '', file_get_contents($this->site.'/includes/config.yaml.php')))['sql']['password']);
    }

    public function testAKeyAddedToAChyrp10SiteIsAskedFor(): void {
        $this->oldPhpSite(['secure_hashkey' => self::KEY]);

        $page = $this->upgrade(['upgrade' => 'yes']);
        $this->assertStringContainsString('name="key"', $page);
        $this->assertStringContainsString('<code>includes/config.php</code>', $page);
        $this->assertNoValues($page);

        $page = $this->upgrade(['upgrade' => 'yes', 'key' => self::KEY]);
        $this->assertStringContainsString('Setting sql...', $page);
        $this->assertStringContainsString('What now?', $page);
        $this->assertNoValues($page);
    }
}
