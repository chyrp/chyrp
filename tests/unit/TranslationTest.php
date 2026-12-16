<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/** Translation reads .mo files. Damaged and hostile ones leave texts untranslated, without warnings. */
final class TranslationTest extends UnitTestCase {
    private const HEADER = "Content-Type: text/plain; charset=UTF-8\nPlural-Forms: nplurals=2; plural=n != 1;\n";
    private const TEXTS = ['' => self::HEADER,
                           'Hello' => 'Përshëndetje',
                           'Posts' => '記事',
                           'Empty' => '',
                           '12' => 'twelve',
                           'Zero' => '0',
                           "%d comment\0%d comments" => "%d koment\0%d komente"];

    private string $folder;
    private int $level;

    public static function setUpBeforeClass(): void {
        parent::setUpBeforeClass();
        self::load('class/Translation.php');
    }

    protected function setUp(): void {
        parent::setUp();
        $this->folder = sys_get_temp_dir().'/chyrp-translation-'.bin2hex(random_bytes(4));
        mkdir($this->folder);
        $this->level = error_reporting(E_ALL);
        set_error_handler(fn(int $type, string $message, string $file, int $line) => throw new \ErrorException($message, 0, $type, $file, $line));
        $GLOBALS['l10n'] = [];
    }

    protected function tearDown(): void {
        restore_error_handler();
        error_reporting($this->level);
        unset($GLOBALS['l10n']);
        array_map('unlink', glob($this->folder.'/*'));
        rmdir($this->folder);
        parent::tearDown();
    }

    /** Packs texts and translations into a .mo file: 'V' is little-endian, 'N' big-endian. */
    private static function mo(array $texts, string $integer = 'V', int $revision = 0): string {
        $count = count($texts);
        $tables = ['', ''];
        $strings = '';
        foreach ([array_keys($texts), array_values($texts)] as $table => $list)
            foreach ($list as $string) {
                $tables[$table].= pack($integer.'2', strlen($string), 28 + $count * 16 + strlen($strings));
                $strings.= $string."\0";
            }

        return pack($integer.'7', 0x950412de, $revision, $count, 28, 28 + $count * 8, 0, 28 + $count * 16).implode($tables).$strings;
    }

    private function write(string $data): string {
        file_put_contents($this->folder.'/test.mo', $data);
        return $this->folder.'/test.mo';
    }

    private function read(string $data): \Translation {
        return new \Translation($this->write($data));
    }

    /** A file with the given plural rule, and the forms '0', '1', '2' and so on up to '9'. */
    private function withRule(string $rule): \Translation {
        return $this->read(self::mo(['' => "Language: xx\nPlural-Forms: ".$rule."\nX-Generator: test\n",
                                     "one\0many" => implode("\0", range(0, 9))]));
    }

    private function assertUntranslated(\Translation $translation, string $message = ''): void {
        foreach (['', 'Hello', 'Posts', '12', '%d comment'] as $text)
            $this->assertSame($text, $translation->text($text), $message);

        $this->assertSame('%d comment', $translation->plural('%d comment', '%d comments', 1), $message);
        $this->assertSame('%d comments', $translation->plural('%d comment', '%d comments', 0), $message);
    }

    public static function byteOrders(): array {
        return ['little-endian' => ['V'], 'big-endian' => ['N']];
    }

    #[DataProvider('byteOrders')]
    public function testTexts(string $integer): void {
        $translation = $this->read(self::mo(self::TEXTS, $integer));
        $this->assertSame('Përshëndetje', $translation->text('Hello'));
        $this->assertSame('記事', $translation->text('Posts'));
        $this->assertSame('twelve', $translation->text('12'));
        $this->assertSame('0', $translation->text('Zero'));
        $this->assertSame('Empty', $translation->text('Empty'));
        $this->assertSame('Missing', $translation->text('Missing'));
        $this->assertSame('hello', $translation->text('hello'));
        $this->assertSame('', $translation->text(''));
    }

    #[DataProvider('byteOrders')]
    public function testPlurals(string $integer): void {
        $translation = $this->read(self::mo(self::TEXTS, $integer));
        $this->assertSame('%d koment', $translation->plural('%d comment', '%d comments', 1));
        $this->assertSame('%d komente', $translation->plural('%d comment', '%d comments', 0));
        $this->assertSame('%d komente', $translation->plural('%d comment', '%d comments', 2));
        $this->assertSame('post', $translation->plural('post', 'posts', 1));
        $this->assertSame('posts', $translation->plural('post', 'posts', 0));
        $this->assertSame('', $translation->plural('', 'posts', 1));
    }

    public function testTheSingularOfAPluralIsATextToo(): void {
        $translation = $this->read(self::mo(self::TEXTS));
        $this->assertSame('%d koment', $translation->text('%d comment'));
        $this->assertSame('%d comments', $translation->text('%d comments'));
        $this->assertSame("%d comment\0%d comments", $translation->text("%d comment\0%d comments"));
    }

    public function testMissingAndEmptyFormsStayUntranslated(): void {
        $translation = $this->read(self::mo(['' => self::HEADER, "cat\0cats" => 'mace', "dog\0dogs" => "\0qen", "cow\0cows" => "lopë\0"]));
        $this->assertSame(['mace', 'cats'], [$translation->plural('cat', 'cats', 1), $translation->plural('cat', 'cats', 2)]);
        $this->assertSame(['dog', 'qen'], [$translation->plural('dog', 'dogs', 1), $translation->plural('dog', 'dogs', 2)]);
        $this->assertSame(['lopë', 'cows'], [$translation->plural('cow', 'cows', 1), $translation->plural('cow', 'cows', 2)]);
        $this->assertSame('dog', $translation->text('dog'));
    }

    public function testEntriesNeedNoOrder(): void {
        $translation = $this->read(self::mo(['b' => 'B', 'c' => 'C', 'a' => 'A', '' => self::HEADER]));
        $this->assertSame(['A', 'B', 'C'], array_map([$translation, 'text'], ['a', 'b', 'c']));
    }

    public function testATextWithAContextIsNotFoundWithoutIt(): void {
        $translation = $this->read(self::mo(["Open\4Menu" => 'Hap']));
        $this->assertSame('Menu', $translation->text('Menu'));
    }

    public static function languages(): array {
        return ['Japanese' => ['nplurals=1; plural=0;', fn(int $n) => 0],
                'French' => ['nplurals=2; plural=n>1;', fn(int $n) => in_array($n, [0, 1]) ? 0 : 1],
                'Russian' => ['nplurals=3; plural=n%10==1 && n%100!=11 ? 0 : n%10>=2 && n%10<=4 && (n%100<10 || n%100>=20) ? 1 : 2;',
                              function(int $n) {
                                  if (preg_match('/1[1-4]$/', (string) $n))
                                      return 2;

                                  return match (substr((string) $n, -1)) { '1' => 0, '2', '3', '4' => 1, default => 2 };
                              }],
                'Polish' => ['nplurals=3; plural=n==1 ? 0 : n%10>=2 && n%10<=4 && (n%100<10 || n%100>=20) ? 1 : 2;',
                             fn(int $n) => ($n === 1) ? 0 : (preg_match('/(^|[^1])[2-4]$/', (string) $n) ? 1 : 2)],
                'Slovenian' => ['nplurals=4; plural=n%100==1 ? 0 : n%100==2 ? 1 : n%100==3 || n%100==4 ? 2 : 3;',
                                fn(int $n) => [1 => 0, 2 => 1, 3 => 2, 4 => 2][(int) substr((string) $n, -2)] ?? 3],
                'Arabic' => ['nplurals=6; plural=n==0 ? 0 : n==1 ? 1 : n==2 ? 2 : n%100>=3 && n%100<=10 ? 3 : n%100>=11 ? 4 : 5;',
                             function(int $n) {
                                 if ($n < 3)
                                     return $n;

                                 $end = (int) substr((string) $n, -2);
                                 return in_array($end, range(3, 10)) ? 3 : (in_array($end, range(11, 99)) ? 4 : 5);
                             }]];
    }

    #[DataProvider('languages')]
    public function testPluralRules(string $rule, \Closure $expected): void {
        $translation = $this->withRule($rule);
        foreach (range(0, 200) as $n)
            $this->assertSame((string) $expected($n), $translation->plural('one', 'many', $n), 'n = '.$n);
    }

    public static function expressions(): array {
        $expressions = ['2 + 3 * 2' => 8, '(2 + 1) * 2' => 6, '9 - 3 - 2' => 4, '4 - 2 + 1' => 3,
                        '8 / 4 / 2' => 1, '8 / 3' => 2, '7 % 4 * 2' => 6, '2 * 7 % 4' => 2, '9 - 4 % 3' => 8,
                        '3 > 2 > 1' => 0, '2 == 1 < 2' => 0, '1 < 2 == 1' => 1, '3 == 3 != 0' => 1, '2 + 1 > 1 + 1' => 1,
                        '2 <= 2' => 1, '2 >= 3' => 0, '1 || 0 && 0' => 1, '5 && 3' => 1, '0 || 4' => 1, '2 == 2 && 3 == 3' => 1,
                        '!0 * 5' => 5, '!5 + 3' => 3, '!!7' => 1, '!(1 == 2)' => 1, '!1 == 0' => 1,
                        '1 ? 2 : 0 ? 3 : 4' => 2, '0 ? 1 : 0 ? 2 : 3' => 3, '1 ? 0 ? 2 : 3 : 4' => 3, '0 || 1 ? 5 : 6' => 5,
                        '1 + 1 ? 2 : 3' => 2, '0 && 1 / 0' => 0, '1 || 1 % 0' => 1, '1 ? 4 : 1 / 0' => 4,
                        'n' => 7, 'n%5' => 2, "\tn  -\t3 " => 4, '007' => 7];

        return array_map(fn(string $expression, int $value) => [$expression, $value], array_keys($expressions), $expressions);
    }

    #[DataProvider('expressions')]
    public function testExpressionsFollowC(string $expression, int $value): void {
        foreach ([';', ''] as $end)
            $this->assertSame((string) $value, $this->withRule('nplurals=10; plural='.$expression.$end)->plural('one', 'many', 7), $expression);
    }

    public static function invalidRules(): array {
        $expressions = ['', ' ', 'system("id")', 'phpinfo()', 'n()', '$n', '`id`', 'n; exit', 'n == 1 ? 0 : 1; exit()', 'n = 1', 'n == = 1', 'n === 1',
                        'n & 1', 'n | 1', 'n ^ 1', '~n', 'n << 1', 'n ++', 'n ! 1', 'N', 'nn', 'n n', 'n 1', '2n', 'm', '-1', '+1', '0x1', '1.0', '1e1', '"1"',
                        'n == 1 ? 0', 'n ? 1 :', 'n ? : 1', 'n : 1', '? 1 : 0', '(n', 'n)', '()', ')', 'n >', '> n', '!', 'n, 1', 'n[0]', 'n \\ 1', "n\0", "n \u{00A0}",
                        '99999999999999999999', 'n ? 1 : 0 ? 1', str_repeat('(', 400).'n'.str_repeat(')', 400), str_repeat('!', 900).'n', str_repeat('n?', 300).'1'.str_repeat(':0', 300),
                        str_repeat('n ? 1 : ', 100).'0', str_repeat('(', 100000), str_repeat('n+', 600).'n', str_repeat('!', 1000000)];
        $rules = array_map(fn(string $expression) => 'nplurals=3; plural='.$expression.';', $expressions);
        array_push($rules, 'nplurals=0; plural=0;', 'nplurals=11; plural=0;', 'nplurals=99999999999999999999; plural=0;', 'nplurals=-1; plural=0;',
                           'nplurals=two; plural=0;', 'nplurals=2;', 'plural=0;', 'nplurals=2 plural=0;', 'nplurals; plural', '');

        return array_map(fn(string $rule) => [$rule], $rules);
    }

    #[DataProvider('invalidRules')]
    public function testInvalidRulesAreReplacedByTheGermanicOne(string $rule): void {
        $translation = $this->withRule($rule);
        $forms = array_map(fn(int $n) => $translation->plural('one', 'many', $n), [0, 1, 2, 7]);
        $this->assertSame(['1', '0', '1', '1'], $forms, substr($rule, 0, 100));
    }

    public function testNestingWithinTheLimitWorks(): void {
        $rule = 'nplurals=2; plural='.str_repeat('(', 49).'n > 1'.str_repeat(')', 49).';';
        $this->assertSame('0', $this->withRule($rule)->plural('one', 'many', 0));
        $this->assertSame('7', $this->withRule('nplurals=10; plural=n'.str_repeat('+0', 490))->plural('one', 'many', 7));
    }

    public static function rulesWithoutResult(): array {
        return array_map(fn(string $rule) => [$rule],
                         ['nplurals=2; plural=2;', 'nplurals=2; plural=n + 2;', 'nplurals=2; plural=1 / 0;', 'nplurals=2; plural=n % 0;',
                          'nplurals=2; plural=0 - 1;', 'nplurals=2; plural=0 * (0 - 1);', 'nplurals=2; plural=999999999999999999 * 999999999999999999;',
                          'nplurals=2; plural=999999999999999999 * 999999999999999999 % 2;', 'nplurals=10; plural=10;']);
    }

    #[DataProvider('rulesWithoutResult')]
    public function testARuleWithoutAValidResultLeavesTextsUntranslated(string $rule): void {
        $translation = $this->withRule($rule);
        foreach ([0, 1, 2, PHP_INT_MAX] as $n)
            $this->assertSame(($n === 1) ? 'one' : 'many', $translation->plural('one', 'many', $n));
    }

    public function testExtremeNumbers(): void {
        $translation = $this->withRule(self::languages()['Russian'][0]);
        $this->assertSame('0', $translation->plural('one', 'many', -21));
        $this->assertSame('2', $translation->plural('one', 'many', PHP_INT_MAX));
        $this->assertSame('2', $translation->plural('one', 'many', PHP_INT_MIN));
    }

    public function testWithoutAHeaderTheGermanicRuleApplies(): void {
        $translation = $this->read(self::mo(["cat\0cats" => "mace\0mace (pl)"]));
        $this->assertSame('mace', $translation->plural('cat', 'cats', 1));
        $this->assertSame('mace (pl)', $translation->plural('cat', 'cats', 0));
    }

    public function testRevisions(): void {
        foreach ([0, 1, 7, 0x10000, 0x10001] as $revision)
            $this->assertSame('Përshëndetje', $this->read(self::mo(self::TEXTS, 'V', $revision))->text('Hello'));

        foreach ([0x20000, 0xffff0000] as $revision)
            $this->assertUntranslated($this->read(self::mo(self::TEXTS, 'V', $revision)));
    }

    public function testOtherFilesHaveNoTranslations(): void {
        $this->assertUntranslated(new \Translation($this->folder.'/missing.mo'));
        $this->assertUntranslated(new \Translation($this->folder));
        $file = substr(self::mo(self::TEXTS), 4);
        foreach (['', "\0", '<?php exit;', str_repeat("\0", 100), str_repeat("\xff", 100), "\xde\x12\x04\x94".$file, "\x04\x95\xde\x12".$file] as $data)
            $this->assertUntranslated($this->read($data));
    }

    public function testAnUnreadableFileHasNoTranslations(): void {
        $file = $this->write(self::mo(self::TEXTS));
        chmod($file, 0);
        if (is_readable($file))
            $this->markTestSkipped('This user can read every file.');

        $this->assertUntranslated(new \Translation($file));
    }

    /** Looks up everything in TEXTS: each result has to be the translation or the text itself. */
    private function assertTranslatedOrNot(\Translation $translation, string $message): int {
        $found = 0;
        foreach (['Hello' => 'Përshëndetje', 'Posts' => '記事', '12' => 'twelve', 'Zero' => '0'] as $text => $expected) {
            $result = $translation->text((string) $text);
            $this->assertContains($result, [(string) $text, $expected], $message);
            $found+= (int) ($result === $expected);
        }

        foreach ([1 => ['%d comment', '%d koment'], 5 => ['%d comments', '%d komente']] as $n => $results)
            $this->assertContains($translation->plural('%d comment', '%d comments', $n), $results, $message);

        return $found;
    }

    #[DataProvider('byteOrders')]
    public function testCutOffFiles(string $integer): void {
        $file = self::mo(self::TEXTS, $integer);
        $found = [];
        for ($length = 0; $length < strlen($file); $length++)
            $found[] = $this->assertTranslatedOrNot($this->read(substr($file, 0, $length)), $length.' bytes');

        $this->assertSame(0, $found[0]);
        $this->assertSame(4, end($found));
        $this->assertSame(4, $this->assertTranslatedOrNot($this->read($file), 'whole'));
    }

    #[DataProvider('byteOrders')]
    public function testAbsurdCountsAndOffsets(string $integer): void {
        $file = self::mo(self::TEXTS, $integer);
        $tables = 28 + count(self::TEXTS) * 16;
        memory_reset_peak_usage();
        $before = memory_get_usage();

        for ($position = 8; $position < $tables; $position+= 4)
            foreach ([0, 1, 27, strlen($file) - 1, strlen($file), strlen($file) + 1, 0x7fffffff, 0x80000000, 0xfffffff8, 0xffffffff] as $value) {
                $translation = $this->read(substr_replace($file, pack($integer, $value), $position, 4));
                foreach (['', 'Hello', 'Posts', 'Missing'] as $text)
                    $this->assertIsString($translation->text($text));

                $this->assertIsString($translation->plural('%d comment', '%d comments', 2));
            }

        $this->assertLessThan(2000000, memory_get_peak_usage() - $before);
        $this->assertSame(4, $this->assertTranslatedOrNot($this->read(substr_replace($file, pack($integer, 0xffffffff), 8, 4)), 'count'));
    }

    public function testADamagedEntryLeavesTheOthers(): void {
        $file = self::mo(self::TEXTS);
        $hello = 28 + array_search('Hello', array_keys(self::TEXTS)) * 8;
        foreach ([$hello, $hello + count(self::TEXTS) * 8] as $position) {
            $translation = $this->read(substr_replace($file, pack('V', 4000000000), $position, 4));
            $this->assertSame('Hello', $translation->text('Hello'));
            $this->assertSame('記事', $translation->text('Posts'));
        }
    }

    public function testOverlappingEntriesUseLittleMemory(): void {
        $count = 50000;
        $end = 28 + $count * 8 + 1000000;
        $table = '';
        for ($i = 0; $i < $count; $i++)
            $table.= pack('V2', 1000000 - $i, $end - 1000000 + $i);

        $file = $this->write(pack('V7', 0x950412de, 0, $count, 28, 28, 0, 28).$table.str_repeat('a', 1000000)."\0");
        unset($table);
        memory_reset_peak_usage();
        $before = memory_get_usage();
        $this->assertSame('Hello', (new \Translation($file))->text('Hello'));
        $this->assertLessThan(16000000, memory_get_peak_usage() - $before);
    }

    public function testRandomDamage(): void {
        $random = new \Random\Randomizer(new \Random\Engine\Mt19937(638));
        for ($round = 0; $round < 4000; $round++) {
            $file = self::mo(self::TEXTS, ($round % 2) ? 'V' : 'N');
            for ($flips = $random->getInt(1, 8); $flips > 0; $flips--)
                $file[$random->getInt(4, strlen($file) - 1)] = chr($random->getInt(0, 255));

            $translation = $this->read($file);
            foreach (array_keys(self::TEXTS) as $text)
                $this->assertIsString($translation->text((string) $text));

            foreach ([0, 1, 2] as $n)
                $this->assertIsString($translation->plural('%d comment', '%d comments', $n));
        }
    }

    public function testTheHelpers(): void {
        $file = $this->write(self::mo(self::TEXTS));
        $this->assertSame('Hello', __('Hello', 'test'));
        $this->assertSame('%d comments', _p('%d comment', '%d comments', 2, 'test'));

        load_translator('test', $this->folder.'/missing.mo');
        $this->assertArrayNotHasKey('test', $GLOBALS['l10n']);

        load_translator('test', $file);
        $this->assertSame('Përshëndetje', __('Hello', 'test'));
        $this->assertSame('Missing', __('Missing', 'test'));
        $this->assertSame('', __('', 'test'));
        $this->assertSame('Hello', __('Hello'));
        $this->assertSame('%d koment', _p('%d comment', '%d comments', '1', 'test'));
        $this->assertSame('%d komente', _p('%d comment', '%d comments', null, 'test'));
        $this->assertSame('%d komente', _p('%d comment', '%d comments', 2, 'test'));
        $this->assertSame('posts', _p('post', 'posts', 2, 'test'));
        $this->assertSame('3 komente', sprintf(_p('%d comment', '%d comments', 3, 'test'), 3));

        $french = $this->write(self::mo(['Hello' => 'Bonjour']));
        load_translator('test', $french);
        $this->assertSame('Përshëndetje', __('Hello', 'test'), 'A domain is loaded once.');

        load_translator('chyrp', $french);
        $this->assertSame('Bonjour', __('Hello'));
    }
}
