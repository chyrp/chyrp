<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;

/**
 * `php install.php` installs Chyrp as the browser does, with options or environment variables, and says with
 * its exit status why it didn't. `php upgrade.php` runs the upgrade without the key and can run twice.
 * Each test has a site of its own in a temporary folder, on SQLite.
 */
#[RequiresPhpExtension('pdo_sqlite')]
final class CommandLineInstallTest extends UnitTestCase {
    private const URL = 'http://blog.example.test/journal';

    private const PASSWORD = 'Adm1n-pass-for-the-cli-test';

    private string $site;

    private array $folders = [];

    public static function setUpBeforeClass(): void {
        parent::setUpBeforeClass();
        require_once self::ROOT.'/includes/lib/YAML.php';
        require_once self::ROOT.'/includes/lib/PasswordHash.php';
    }

    protected function setUp(): void {
        $this->site = $this->folder();
    }

    protected function tearDown(): void {
        foreach ($this->folders as $folder) {
            @chmod($folder.'/includes', 0755);
            exec('rm -rf '.escapeshellarg($folder));
        }
    }

    /** A folder with install.php, upgrade.php and Chyrp's includes/, without settings. */
    private function folder(): string {
        $site = $this->folders[] = sys_get_temp_dir().'/chyrp-cli-'.bin2hex(random_bytes(6));
        mkdir($site.'/includes/caches', 0755, true);
        copy(self::ROOT.'/install.php', $site.'/install.php');
        copy(self::ROOT.'/upgrade.php', $site.'/upgrade.php');

        foreach (glob(realpath(self::ROOT.'/includes').'/*') as $path)
            if (!preg_match('/^(config|database|backup-).*\.php$|^caches$/', basename($path)))
                symlink($path, $site.'/includes/'.basename($path));

        return $site;
    }

    /** Runs a PHP script in the site's folder. @return array{int, string, string} The exit status, stdout and stderr. */
    private function php(array $command, array $env = [], ?string $site = null): array {
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $site ?? $this->site,
                             array_filter(getenv(), fn($name) => !str_starts_with($name, 'CHYRP_'), ARRAY_FILTER_USE_KEY) + $env);
        $out = stream_get_contents($pipes[1]);
        $err = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return [proc_close($process), $out, $err];
    }

    private function install(array $options, array $env = []): array {
        return $this->php(array_merge([PHP_BINARY, 'install.php'], $options), $env);
    }

    private function options(array $extra = []): array {
        $options = ['db-adapter' => 'sqlite', 'db-name' => $this->site.'/chyrp.db', 'site-url' => self::URL,
                    'site-name' => 'Command Line Journal', 'site-description' => 'Notes', 'timezone' => 'Europe/Tirane',
                    'admin-login' => 'owner', 'admin-email' => 'owner@example.test', 'admin-password' => self::PASSWORD];

        return array_map(fn($name, $value) => "--$name=$value", array_keys($extra + $options), $extra + $options);
    }

    /** The answers to the browser's form. */
    private function answers(string $site, array $change = []): array {
        return $change + ['adapter' => 'sqlite', 'host' => '', 'port' => '', 'username' => '', 'password' => '', 'database' => $site.'/chyrp.db',
                          'prefix' => '', 'name' => 'Command Line Journal', 'description' => 'Notes', 'timezone' => 'Europe/Tirane',
                          'login' => 'owner', 'password_1' => self::PASSWORD, 'password_2' => self::PASSWORD, 'email' => 'owner@example.test'];
    }

    /** Requests install.php as a browser would, with these answers, and returns the page. */
    private function browser(string $site, array $post): string {
        $code = '$_SERVER["HTTP_HOST"] = "blog.example.test"; $_SERVER["REQUEST_URI"] = "/journal/install.php";'.
                '$_SERVER["SERVER_PORT"] = 80; $_SERVER["REQUEST_METHOD"] = "POST"; $_POST = json_decode($argv[2], true);'.
                'require $argv[1];';
        return $this->php([PHP_BINARY, '-r', $code, $site.'/install.php', json_encode($post)], [], $site)[1];
    }

    private function state(string $site, bool $exact = false): string {
        exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(self::ROOT.'/tests/site-state.php').' '.escapeshellarg($site).($exact ? ' --exact' : ''),
             $output, $status);
        $this->assertSame(0, $status);

        return implode("\n", $output);
    }

    private function hash(string $site): string {
        return (new \PDO('sqlite:'.$site.'/chyrp.db'))->query('SELECT password FROM users')->fetchColumn();
    }

    private function assertNotInstalled(): void {
        $this->assertFileDoesNotExist($this->site.'/includes/config.yaml.php');
        $this->assertFileDoesNotExist($this->site.'/chyrp.db');
    }

    public function testHelpListsTheOptions(): void {
        [$status, $out, $err] = $this->install(['--help']);

        $this->assertSame(0, $status);
        foreach (['--db-adapter', '--db-port', '--db-password-file', '--site-url', '--admin-password', 'generate', 'CHYRP_DB_HOST'] as $text)
            $this->assertStringContainsString($text, $out);
        $this->assertSame('', $err);
        $this->assertNotInstalled();
    }

    public function testASiteInstalledFromTheCommandLineIsTheSameAsOneFromTheBrowser(): void {
        [$status, $out, $err] = $this->install($this->options());
        $this->assertSame(0, $status, $err);
        $this->assertSame('Chyrp is installed at '.self::URL.".\n", $out);
        $this->assertSame('', $err);

        $browser = $this->folder();
        $page = $this->browser($browser, $this->answers($browser));
        $this->assertStringContainsString('Chyrp has been successfully installed.', $page);

        $this->assertSame($this->state($browser), $this->state($this->site));
        $this->assertStringContainsString('RewriteBase /journal/', file_get_contents($this->site.'/.htaccess'));
        $this->assertTrue((new \PasswordHash(8, false))->CheckPassword(self::PASSWORD, $this->hash($this->site)));
    }

    public function testEnvironmentVariablesAndPasswordFilesWork(): void {
        file_put_contents($this->site.'/password', self::PASSWORD."\n");
        [$status, $out, $err] = $this->install(['--site-url='.self::URL],
                                           ['CHYRP_DB_ADAPTER' => 'sqlite', 'CHYRP_DB_NAME' => 'chyrp.db', 'CHYRP_SITE_URL' => 'http://ignored.example.test',
                                            'CHYRP_SITE_EMAIL' => 'site@example.test', 'CHYRP_ADMIN_PASSWORD_FILE' => $this->site.'/password']);
        $this->assertSame(0, $status, $err);

        $config = \YAML::loadString(preg_replace('/^<\?php.+?\?>\n/', '', file_get_contents($this->site.'/includes/config.yaml.php')));
        $this->assertSame(self::URL, $config['url']);
        $this->assertSame('My Awesome Site', $config['name']);
        $this->assertSame('site@example.test', $config['email']);
        $this->assertSame(realpath($this->site).'/chyrp.db', $config['sql']['database']);
        $this->assertTrue((new \PasswordHash(8, false))->CheckPassword(self::PASSWORD, $this->hash($this->site)));

        $user = (new \PDO('sqlite:'.$this->site.'/chyrp.db'))->query('SELECT login, email FROM users')->fetch(\PDO::FETCH_ASSOC);
        $this->assertSame(['login' => 'admin', 'email' => 'site@example.test'], $user);
    }

    public function testAGeneratedPasswordIsPrintedOnce(): void {
        [$status, $out, $err] = $this->install($this->options(['admin-password' => 'generate']));

        $this->assertSame(0, $status, $err);
        $this->assertSame(1, preg_match('/^Password for owner: ([a-z0-9]{24})$/m', $out, $match));
        $this->assertSame(1, substr_count($out, $match[1]));
        $this->assertTrue((new \PasswordHash(8, false))->CheckPassword($match[1], $this->hash($this->site)));
    }

    public function testPasswordsAreNeverPrinted(): void {
        foreach ([[], ['db-adapter' => 'pgsql', 'db-host' => '127.0.0.1', 'db-port' => '1', 'db-user' => 'chyrp', 'db-password' => 'Db-secret-never-shown']] as $extra) {
            [$status, $out, $err] = $this->install($this->options($extra));
            foreach ([self::PASSWORD, 'Db-secret-never-shown'] as $secret)
                $this->assertStringNotContainsString($secret, $out.$err);
        }
    }

    public function testMissingAndWrongOptionsAreRefused(): void {
        $cases = [[[], 'Missing: --db-adapter, --db-name, --site-url, --admin-password, --site-email or --admin-email'],
                  [['--db-name'], 'The option --db-name needs a value.'],
                  [['--colour=blue'], 'Unknown option: --colour=blue'],
                  [$this->options(['db-adapter' => 'oracle']), 'Unknown database adapter: oracle'],
                  [$this->options(['site-url' => 'blog.example.test']), "The site's address must begin with http:// or https://"],
                  [$this->options(['db-port' => '70000']), 'The database port must be a number: 70000'],
                  [$this->options(['timezone' => 'Mars/Olympus']), 'Unknown time zone: Mars/Olympus'],
                  [array_diff($this->options(['admin-password-file' => '/nonexistent/password']), ['--admin-password='.self::PASSWORD]),
                   "Can't read /nonexistent/password."]];

        foreach ($cases as [$options, $message]) {
            [$status, $out, $err] = $this->install($options);
            $this->assertSame(2, $status, $message);
            $this->assertSame('', $out);
            $this->assertStringContainsString($message, $err);
        }

        $this->assertNotInstalled();
    }

    public function testAnInstalledSiteIsRefused(): void {
        $this->assertSame(0, $this->install($this->options())[0]);
        $config = file_get_contents($this->site.'/includes/config.yaml.php');

        [$status, $out, $err] = $this->install($this->options(['admin-login' => 'intruder']));
        $this->assertSame(3, $status);
        $this->assertSame('', $out);
        $this->assertSame("Chyrp is already correctly installed and configured.\n", $err);
        $this->assertSame($config, file_get_contents($this->site.'/includes/config.yaml.php'));
    }

    public function testInstallingAgainOverTheDatabaseKeepsTheGroups(): void {
        $settings = function(): array {
            $config = \YAML::loadString(preg_replace('/^<\?php.+?\?>\n/', '', file_get_contents($this->site.'/includes/config.yaml.php')));
            return [$config['default_group'], $config['guest_group']];
        };
        $database = fn(string $query) => (new \PDO('sqlite:'.$this->site.'/chyrp.db'))->query($query)->fetchAll(\PDO::FETCH_NUM);

        $this->assertSame(0, $this->install($this->options())[0]);
        $first = $settings();
        $permissions = $database('SELECT id, group_id FROM permissions ORDER BY group_id, id');
        unlink($this->site.'/includes/config.yaml.php');

        [$status, $out, $err] = $this->install($this->options());
        $this->assertSame(0, $status, $err);
        $this->assertSame($first, $settings());
        $this->assertSame([['Member'], ['Guest']],
                          [...$database('SELECT name FROM groups WHERE id = '.$first[0]), ...$database('SELECT name FROM groups WHERE id = '.$first[1])]);
        $this->assertSame($permissions, $database('SELECT id, group_id FROM permissions ORDER BY group_id, id'));
        $this->assertSame([['owner']], $database('SELECT login FROM users'));
    }

    public function testADatabaseThatCantBeReachedIsReported(): void {
        [$status, $out, $err] = $this->install($this->options(['db-name' => '/nonexistent/folder/chyrp.db']));

        $this->assertSame(5, $status);
        $this->assertSame('', $out);
        $this->assertStringContainsString('SQLite database file could not be created.', $err);
        $this->assertNotInstalled();
    }

    public function testUnmetRequirementsAreReported(): void {
        if (function_exists('posix_geteuid') and posix_geteuid() === 0)
            $this->markTestSkipped('Root can write to any folder.');

        chmod($this->site.'/includes', 0555);
        [$status, $out, $err] = $this->install($this->options());
        chmod($this->site.'/includes', 0755);

        $this->assertSame(4, $status);
        $this->assertSame('', $out);
        $this->assertStringContainsString("Chyrp's includes directory is not writable by the server.", $err);
        $this->assertNotInstalled();
    }

    public function testFoldersThatCantBeWrittenToAreExplained(): void {
        if (function_exists('posix_geteuid') and posix_geteuid() === 0)
            $this->markTestSkipped('Root can write to any folder.');

        $docs = 'https://chyrp.net/docs/hosting/writable-folders/';
        chmod($this->site.'/includes', 0555);
        $err = $this->install($this->options())[2];
        $page = $this->browser($this->site, []);
        chmod($this->site.'/includes', 0755);
        $this->assertStringContainsString("make it writable by the web server's user. How to do that: $docs", $err);
        $this->assertStringContainsString("<a href=\"$docs\">", $page);

        chmod($this->site.'/includes/caches', 0555);
        $page = $this->browser($this->site, $this->answers($this->site));
        chmod($this->site.'/includes/caches', 0755);
        $this->assertStringContainsString('Chyrp has been successfully installed.', $page);
        $this->assertStringContainsString("Make the folder <code>/includes/caches</code> writable by the web server's user. How to do that: <a href=\"$docs\">", $page);

        unlink($this->site.'/.htaccess');
        chmod($this->site, 0555);
        [$status, $out] = $this->php([PHP_BINARY, 'upgrade.php']);
        chmod($this->site, 0755);
        $this->assertSame(1, $status);
        $this->assertStringContainsString("writable by the web server's user, then run the upgrader again.\nHow to do that: $docs\n", $out);

        foreach (['install.php', 'upgrade.php', 'includes/helpers/schema.php'] as $file)
            $this->assertDoesNotMatchRegularExpression('/CHMOD|\b777\b(?!;)/', file_get_contents(self::ROOT.'/'.$file), $file);
    }

    public function testTheBrowserTakesAPort(): void {
        $page = $this->browser($this->site, []);
        $this->assertStringContainsString('name="port" value=""', $page);

        $server = $this->answers($this->site, ['adapter' => 'pgsql', 'host' => '127.0.0.1', 'username' => 'chyrp', 'database' => 'chyrp']);
        foreach (['70000', 'x<b>', '-1'] as $port) {
            $page = $this->browser($this->site, ['port' => $port] + $server);
            $this->assertStringContainsString('The database port must be a number: '.htmlspecialchars($port), $page);
            $this->assertStringContainsString('name="port" value="'.htmlspecialchars($port).'"', $page);
        }

        if (in_array('pgsql', \PDO::getAvailableDrivers()))
            foreach ([['port' => '1'], ['host' => '127.0.0.1;port=1', 'port' => '']] as $change)
                $this->assertMatchesRegularExpression('/Could not connect to the specified database:\s.+\bport 1\b/s', $this->browser($this->site, $change + $server));

        $this->assertNotInstalled();
        $this->assertStringContainsString('successfully installed', $this->browser($this->site, $this->answers($this->site, ['port' => 'ignored'])));
    }

    public function testTheUpgradeRunsWithoutTheKeyAndTwice(): void {
        $this->assertSame(0, $this->install($this->options())[0]);
        $installed = $this->state($this->site, true);

        foreach ([1, 2] as $run) {
            [$status, $out, $err] = $this->php([PHP_BINARY, 'upgrade.php']);
            $this->assertSame(0, $status, "Run $run: $out$err");
            $this->assertStringEndsWith("\nDone!\n", $out);
            $this->assertStringNotContainsString('<', $out);
            $this->assertStringContainsString('Checking that the SQLite database is in WAL mode... success!', $out);
            $this->assertSame('', $err);
            $this->assertSame($installed, $this->state($this->site, true), "Run $run changed the site.");
        }

        [$status, $out] = $this->php([PHP_BINARY, 'upgrade.php', '--help']);
        $this->assertSame(0, $status);
        $this->assertStringContainsString('Usage: php upgrade.php', $out);

        [$status, $out, $err] = $this->php([PHP_BINARY, 'upgrade.php', '--key=anything']);
        $this->assertSame(2, $status);
        $this->assertStringContainsString('Unknown option: --key=anything', $err);
    }

    public function testAFailedUpgradeTaskEndsWithAnError(): void {
        file_put_contents($this->site.'/includes/config.yaml.php',
                          "<?php header(\"Status: 403\"); exit(\"Access denied.\"); ?>\n".
                          \YAML::dump(['url' => self::URL, 'chyrp_url' => self::URL, 'secure_hashkey' => 'not-asked-for', 'locale' => 'en_US',
                                       'sql' => ['adapter' => 'sqlite', 'database' => '/nonexistent/folder/chyrp.db', 'prefix' => '']]));

        [$status, $out, $err] = $this->php([PHP_BINARY, 'upgrade.php']);
        $this->assertSame(1, $status);
        $this->assertStringContainsString('Connecting to the database... failed!', $out);
        $this->assertStringContainsString('1 tasks failed.', $err);
        $this->assertStringNotContainsString('not-asked-for', $out.$err);
    }

    public function testAFailedTaskShowsOnlyItsOwnDatabaseError(): void {
        $this->assertSame(0, $this->install($this->options())[0]);
        $db = new \PDO('sqlite:'.$this->site.'/chyrp.db');
        $db->exec('DROP INDEX posts_url');
        foreach ([1, 2] as $id)
            $db->exec("INSERT INTO posts (id, feather, clean, url, status, user_id, created_at) VALUES ($id, 'text', 'shared', 'shared', 'public', 1, '2026-12-01 00:00:00')");

        foreach ([1, 2] as $run) {
            [$status, $out, $err] = $this->php([PHP_BINARY, 'upgrade.php']);
            $this->assertSame(1, $status, "Run $run: $out$err");
            $this->assertStringContainsString("Adding an index that keeps the URLs of posts unique... failed!\n".
                                              'These URLs belong to more than one post (by ID).', $out);
            $this->assertStringContainsString("    shared: 1, 2\nChecking that the SQLite database is in WAL mode... success!\n", $out);
            $this->assertStringNotContainsString('SQLSTATE', $out, "Run $run");
            $this->assertStringContainsString('1 tasks failed.', $err);
        }

        $db->exec("UPDATE posts SET url = 'other' WHERE id = 2");
        $db->exec('CREATE TABLE posts_url (id INTEGER)');

        [$status, $out, $err] = $this->php([PHP_BINARY, 'upgrade.php']);
        $this->assertSame(1, $status, $out.$err);
        $this->assertStringContainsString("Adding an index that keeps the URLs of posts unique... failed!\n\n".
                                          "SQLSTATE[HY000]: General error: 1 there is already a table named posts_url\n", $out);
        $this->assertSame(1, substr_count($out, 'SQLSTATE'));

        $db->exec('DROP TABLE posts_url');
        [$status, $out, $err] = $this->php([PHP_BINARY, 'upgrade.php']);
        $this->assertSame(0, $status, $out.$err);
        $this->assertStringContainsString('Adding an index that keeps the URLs of posts unique... success!', $out);
    }

    public function testTheUpgradeNeedsAnInstalledSite(): void {
        [$status, $out, $err] = $this->php([PHP_BINARY, 'upgrade.php']);

        $this->assertSame(1, $status);
        $this->assertSame('', $out);
        $this->assertStringContainsString("Chyrp isn't installed here", $err);
    }
}
