<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/** strftime_format(): strftime's conversion codes without the deprecated strftime(). */
final class StrftimeFormatTest extends UnitTestCase {
    private const TIME = 1797178400;    # Sunday 2026-12-13 16:13:20 UTC

    private string $zone;
    private string $locale;

    protected function setUp(): void {
        $this->zone = date_default_timezone_get();
        $this->locale = (string) setlocale(LC_TIME, 0);
        date_default_timezone_set('UTC');
        setlocale(LC_TIME, 'C');
    }

    protected function tearDown(): void {
        date_default_timezone_set($this->zone);
        setlocale(LC_TIME, $this->locale);
    }

    public static function codes(): array {
        return ['%a' => ['%a', 'Sun'], '%A' => ['%A', 'Sunday'], '%b' => ['%b', 'Dec'], '%B' => ['%B', 'December'],
                '%C' => ['%C', '20'], '%d' => ['%d', '13'], '%D' => ['%D', '12/13/26'], '%e' => ['%e', '13'],
                '%F' => ['%F', '2026-12-13'], '%g' => ['%g', '26'], '%G' => ['%G', '2026'], '%h' => ['%h', 'Dec'],
                '%H' => ['%H', '16'], '%I' => ['%I', '04'], '%j' => ['%j', '347'], '%k' => ['%k', '16'],
                '%l' => ['%l', ' 4'], '%m' => ['%m', '12'], '%M' => ['%M', '13'], '%p' => ['%p', 'PM'],
                '%r' => ['%r', '04:13:20 PM'], '%R' => ['%R', '16:13'], '%s' => ['%s', '1797178400'],
                '%S' => ['%S', '20'], '%T' => ['%T', '16:13:20'], '%u' => ['%u', '7'], '%U' => ['%U', '50'],
                '%V' => ['%V', '50'], '%w' => ['%w', '0'], '%W' => ['%W', '49'], '%y' => ['%y', '26'],
                '%Y' => ['%Y', '2026'], '%z' => ['%z', '+0000'], '%%' => ['%%', '%'],
                'text' => ['%A, %B %e, %Y at %I:%M %p', 'Sunday, December 13, 2026 at 04:13 PM']];
    }

    #[DataProvider('codes')]
    public function testCodes(string $format, string $expected): void {
        $this->assertSame($expected, strftime_format($format, self::TIME));
    }

    public function testNamesFollowTheLocaleWithIntl(): void {
        if (!extension_loaded('intl') or !setlocale(LC_TIME, 'fr_FR.UTF-8', 'fr_FR.utf8', 'fr_FR'))
            $this->markTestSkipped('Needs the intl extension and a French locale.');

        $this->assertSame('décembre 2026', strftime_format('%B %Y', self::TIME));
        $this->assertSame('dimanche 13 décembre', strftime_format('%A %d %B', self::TIME));
    }

    public function testEnglishNamesWithoutIntl(): void {
        $php = escapeshellarg(PHP_BINARY);
        if (trim((string) shell_exec("$php -n -r 'echo (int) extension_loaded(\"intl\");'")) !== '0')
            $this->markTestSkipped('PHP without php.ini still has intl.');

        $code = 'define("INCLUDES_DIR", '.var_export(realpath(self::ROOT.'/includes'), true).'); '.
                'require INCLUDES_DIR."/helpers.php"; date_default_timezone_set("UTC"); '.
                'echo strftime_format("%A, %B %e, %Y at %I:%M %p", '.self::TIME.');';
        $this->assertSame('Sunday, December 13, 2026 at 04:13 PM',
                          shell_exec("$php -n -d error_reporting=0 -r ".escapeshellarg($code)));
    }
}
