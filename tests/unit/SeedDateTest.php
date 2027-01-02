<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;

/** `php tools/seed.php --date=…` dates the sample content as if that day were today, on a site of its own in a temporary folder. */
#[RequiresPhpExtension('pdo_sqlite')]
#[RequiresPhpExtension('gd')]
final class SeedDateTest extends UnitTestCase {
    private string $site;

    protected function setUp(): void {
        $this->site = sys_get_temp_dir().'/chyrp-seed-'.bin2hex(random_bytes(6));
        mkdir($this->site.'/uploads', 0755, true);
        copy(self::ROOT.'/install.php', $this->site.'/install.php');
        foreach (['includes', 'modules', 'feathers', 'themes', 'tools/seed'] as $folder)
            $this->copyFolder(realpath(self::ROOT).'/'.$folder, $this->site.'/'.$folder);
        copy(self::ROOT.'/tools/seed.php', $this->site.'/tools/seed.php');

        [$status, $output] = $this->php(['install.php', '--db-adapter=sqlite', '--db-name='.$this->site.'/chyrp.db', '--site-url=http://blog.example.test',
                                         '--timezone=Europe/Tirane', '--admin-email=owner@example.test', '--admin-password=seed-date-test']);
        $this->assertSame(0, $status, $output);
    }

    protected function tearDown(): void {
        exec('rm -rf '.escapeshellarg($this->site));
    }

    private function copyFolder(string $from, string $to): void {
        mkdir($to, 0755, true);
        foreach (new \DirectoryIterator($from) as $file) {
            if ($file->isDot() or preg_match('/^(config|database|backup-).*\.php$|^caches$/', $file->getFilename()))
                continue;

            if ($file->isDir())
                $this->copyFolder($file->getPathname(), $to.'/'.$file->getFilename());
            else
                copy($file->getPathname(), $to.'/'.$file->getFilename());
        }

        if (basename($to) == 'includes')
            mkdir($to.'/caches');
    }

    /** @return array{int, string} The exit status, and what was printed. */
    private function php(array $arguments): array {
        exec('cd '.escapeshellarg($this->site).' && '.implode(' ', array_map('escapeshellarg', [PHP_BINARY, ...$arguments])).' 2>&1', $output, $status);
        return [$status, implode("\n", $output)];
    }

    private function rows(string $query): array {
        return (new \PDO('sqlite:'.$this->site.'/chyrp.db'))->query($query)->fetchAll(\PDO::FETCH_COLUMN);
    }

    private function dates(): array {
        return ['posts' => $this->rows("SELECT created_at || ' ' || updated_at || ' ' || clean FROM posts ORDER BY clean"),
                'pages' => $this->rows("SELECT created_at || ' ' || updated_at || ' ' || clean FROM pages ORDER BY clean"),
                'comments' => $this->rows("SELECT created_at || ' ' || updated_at || ' ' || body FROM comments ORDER BY created_at, body"),
                'likes' => $this->rows('SELECT timestamp FROM likes ORDER BY timestamp'),
                'users' => $this->rows("SELECT joined_at || ' ' || login FROM users WHERE id != 1 ORDER BY login")];
    }

    public function testEveryDateComesFromTheGivenDay(): void {
        [$status, $output] = $this->php(['tools/seed.php', '--date=2019-12-01']);
        $this->assertSame(0, $status, $output);

        $dates = $this->dates();
        foreach ($dates as $table => $values)
            $this->assertNotEmpty($values, $table);

        $this->assertSame(['2019-05-15 12:00:00'], $this->rows('SELECT DISTINCT joined_at FROM users WHERE id != 1'));
        $this->assertSame(['2019-05-20 10:00:00'], $this->rows('SELECT DISTINCT created_at FROM pages'));

        $content = require self::ROOT.'/tools/seed/content.php';
        $days = array_column($content['posts'], 'days_ago');
        $newest = new \DateTime('2019-12-01');
        $newest->modify('-'.min($days).' days');
        $oldest = new \DateTime('2019-12-01');
        $oldest->modify('-'.max($days).' days');
        $this->assertSame([$oldest->format('Y-m-d').' '.$newest->format('Y-m-d')],
                          $this->rows("SELECT substr(MIN(created_at), 1, 10) || ' ' || substr(MAX(created_at), 1, 10) FROM posts WHERE status != 'scheduled'"));
        $this->assertSame(['2999-01-01 11:00:00'], $this->rows("SELECT created_at FROM posts WHERE status = 'scheduled'"));
        $this->assertSame(['2019'], $this->rows('SELECT DISTINCT substr(created_at, 1, 4) FROM comments'));
        $this->assertSame(['2019'], $this->rows('SELECT DISTINCT substr(timestamp, 1, 4) FROM likes'));

        sleep(1);
        [$status, $output] = $this->php(['tools/seed.php', '--fresh', '--date=2019-12-01']);
        $this->assertSame(0, $status, $output);
        $this->assertSame($dates, $this->dates());

        [$status, $output] = $this->php(['tools/seed.php', '--fresh']);
        $this->assertSame(0, $status, $output);
        $joined = strtotime($this->rows('SELECT joined_at FROM users WHERE id != 1')[0].' Europe/Tirane');
        $this->assertEqualsWithDelta(strtotime('-200 days'), $joined, 2 * 3600);
        $this->assertSame([(date('Y') + 1).'-01-01 11:00:00'], $this->rows("SELECT created_at FROM posts WHERE status = 'scheduled'"));
    }

    #[DataProvider('wrongDates')]
    public function testAnythingElseThanADateStopsTheSeed(string $argument): void {
        [$status, $output] = $this->php(['tools/seed.php', '--fresh', $argument]);

        $this->assertSame(1, $status);
        $this->assertStringContainsString('--date=YYYY-MM-DD', $output);
        $this->assertSame([0], $this->rows("SELECT COUNT(*) FROM users WHERE login = 'mara'"));
        $this->assertStringNotContainsString('markdown', file_get_contents($this->site.'/includes/config.yaml.php'));
    }

    public static function wrongDates(): array {
        return [['--date'], ['--date='], ['--date=2026-13-01'], ['--date=2026-02-30'], ['--date=1.12.2026'], ['--date=tomorrow']];
    }
}
