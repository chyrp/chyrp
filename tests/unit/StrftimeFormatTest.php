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

    private const NEW_YEAR = 1798761600;    # Friday 2027-01-01 00:00:00 UTC
    private const LAST_WEEK = 1735516800;   # Monday 2024-12-30 00:00:00 UTC

    public static function codes(): array {
        $codes = ['%a' => 'Sun', '%A' => 'Sunday', '%b' => 'Dec', '%B' => 'December', '%C' => '20', '%d' => '13',
                  '%D' => '12/13/26', '%e' => '13', '%F' => '2026-12-13', '%g' => '26', '%G' => '2026', '%h' => 'Dec',
                  '%H' => '16', '%I' => '04', '%j' => '347', '%k' => '16', '%l' => ' 4', '%m' => '12', '%M' => '13',
                  '%p' => 'PM', '%r' => '04:13:20 PM', '%R' => '16:13', '%s' => '1797178400', '%S' => '20',
                  '%T' => '16:13:20', '%u' => '7', '%U' => '50', '%V' => '50', '%w' => '0', '%W' => '49', '%y' => '26',
                  '%Y' => '2026', '%z' => '+0000', '%%' => '%', '%c' => 'Sun Dec 13 16:13:20 2026', '%x' => '12/13/26',
                  '%X' => '16:13:20', '%A, %B %e, %Y at %I:%M %p' => 'Sunday, December 13, 2026 at 04:13 PM'];
        $cases = [];
        foreach ($codes as $format => $expected)
            $cases[$format] = [$format, self::TIME, $expected];

        foreach (['%U' => '00', '%W' => '00', '%V' => '53', '%G' => '2026', '%g' => '26', '%j' => '001', '%e' => ' 1']
                 as $format => $expected)
            $cases["$format on 2027-01-01"] = [$format, self::NEW_YEAR, $expected];

        foreach (['%V' => '01', '%G' => '2025', '%g' => '25', '%U' => '52', '%W' => '53', '%u' => '1']
                 as $format => $expected)
            $cases["$format on 2024-12-30"] = [$format, self::LAST_WEEK, $expected];

        return $cases;
    }

    #[DataProvider('codes')]
    public function testCodes(string $format, int $time, string $expected): void {
        $this->assertSame($expected, strftime_format($format, $time));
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
