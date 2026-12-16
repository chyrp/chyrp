<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/** Zip in includes/class/Zip.php, which packs the export. */
final class ZipTest extends UnitTestCase {
    private string $timezone;

    public static function setUpBeforeClass(): void {
        parent::setUpBeforeClass();
        self::load('class/Zip.php');
    }

    protected function setUp(): void {
        parent::setUp();
        $this->timezone = date_default_timezone_get();
        date_default_timezone_set('Asia/Kathmandu');
    }

    protected function tearDown(): void {
        date_default_timezone_set($this->timezone);
        parent::tearDown();
    }

    /** Zips [name, content, time] lists and returns the entries read back. */
    private function zip(array ...$files): array {
        $zip = new \Zip();
        foreach ($files as $file)
            $zip->add(...$file);
        return $this->read($zip->contents());
    }

    /** Reads a zip file with unpack(), checking every field, and with ZipArchive if it's there. */
    private function read(string $zip): array {
        $fields = 'vversion/vflags/vmethod/Vtime/Vcrc/Vpacked/Vlength/vname/vextra';
        $end = unpack('a4signature/vdisk/vfirst/vhere/vcount/Vsize/Voffset/vcomment', $zip, strlen($zip) - 22);
        $this->assertSame(['signature' => "PK\x05\x06", 'disk' => 0, 'first' => 0, 'here' => $end['count'], 'count' => $end['count'],
                           'size' => strlen($zip) - 22 - $end['offset'], 'offset' => $end['offset'], 'comment' => 0], $end);

        $entries = [];
        $local = 0;
        $central = $end['offset'];
        for ($i = 0; $i < $end['count']; $i++) {
            $entry = unpack("a4signature/vmade/$fields/vcomment/vdisk/vinternal/Vexternal/Voffset", $zip, $central);
            $name = substr($zip, $central + 46, $entry['name']);
            $central += 46 + $entry['name'];
            $this->assertSame("PK\x01\x02", $entry['signature']);
            $this->assertSame($local, $entry['offset'], "$name isn't where the directory says.");
            $this->assertSame([0x0314, 0, 0, 0, 0, 0100644 << 16], [$entry['made'], $entry['extra'], $entry['comment'], $entry['disk'], $entry['internal'], $entry['external']]);

            $header = unpack("a4signature/$fields", $zip, $local);
            $this->assertSame("PK\x03\x04", $header['signature']);
            unset($header['signature']);
            $this->assertSame($header, array_intersect_key($entry, $header), "The two headers of $name differ.");
            $this->assertSame($name, substr($zip, $local + 30, $header['name']));

            $data = substr($zip, $local + 30 + $header['name'], $header['packed']);
            $local += 30 + $header['name'] + $header['packed'];
            $this->assertContains($header['method'], [0, 8]);
            $this->assertSame($header['method'] ? 20 : 10, $header['version']);
            $content = $header['method'] ? gzinflate($data, $header['length']) : $data;
            $this->assertSame($header['length'], strlen($content));
            $this->assertSame(crc32($content), $header['crc']);
            $this->assertSame(preg_match('/[\x80-\xFF]/', $name) ? 0x0800 : 0, $header['flags']);

            $this->assertArrayNotHasKey($name, $entries);
            $entries[$name] = ['content' => $content, 'deflated' => $header['method'] === 8, 'time' => $header['time']];
        }
        $this->assertSame($end['offset'], $local);
        $this->assertSame(strlen($zip) - 22, $central);

        if (extension_loaded('zip'))
            $this->readWithExtension($zip, $entries);
        return $entries;
    }

    private function readWithExtension(string $zip, array $entries): void {
        $path = tempnam(sys_get_temp_dir(), 'chyrp');
        try {
            file_put_contents($path, $zip);
            $archive = new \ZipArchive();
            $this->assertTrue($archive->open($path, \ZipArchive::CHECKCONS));
            $this->assertSame(count($entries), $archive->numFiles);
            foreach (array_keys($entries) as $index => $name) {
                $this->assertSame((string) $name, $archive->getNameIndex($index));
                $this->assertTrue($entries[$name]['content'] === $archive->getFromIndex($index), "ZipArchive reads $name differently.");
            }
            $archive->close();
        } finally {
            unlink($path);
        }
    }

    private static function names(array $entries): array {
        return array_map('strval', array_keys($entries));
    }

    public function testFiles(): void {
        $posts = str_repeat("<entry>\r", 500);
        $entries = $this->zip(['posts.atom', $posts], ['modules/links.yaml', "---\n"], ['2026', 'year']);
        $this->assertSame(['posts.atom', 'modules/links.yaml', '2026'], self::names($entries));
        $this->assertSame([$posts, "---\n", 'year'], array_column($entries, 'content'));
        $this->assertSame([true, false, false], array_column($entries, 'deflated'));
    }

    public function testNoFiles(): void {
        $this->assertSame([], $this->read((new \Zip())->contents()));
        $this->assertSame("PK\x05\x06".str_repeat("\0", 18), (new \Zip())->contents());
    }

    public function testFilesCanBeAddedAfterReading(): void {
        $zip = new \Zip();
        $zip->add('a', '1');
        $this->assertSame(['a'], self::names($this->read($zip->contents())));
        $zip->add('b', '2');
        $this->assertSame(['a', 'b'], self::names($this->read($zip->contents())));
    }

    public static function namesToClean(): array {
        return [
            'chinese' =>          ['文章.atom', '文章.atom'],
            'arabic' =>           ['مقالات.atom', 'مقالات.atom'],
            'umlauts' =>          ['Übergröße.yaml', 'Übergröße.yaml'],
            'decomposed' =>       ["U\u{308}ber.yaml", "U\u{308}ber.yaml"],
            'emoji' =>            ['👩‍💻/🎉.txt', '👩‍💻/🎉.txt'],
            'spaces and dots' =>  ['My .hidden file..txt', 'My .hidden file..txt'],
            'number' =>           [42, '42'],
            'absolute' =>         ['/etc/passwd', 'etc/passwd'],
            'network share' =>    ['\\\\server\\share\\a.txt', 'server/share/a.txt'],
            'drive' =>            ['C:\\Windows\\a.txt', 'C_/Windows/a.txt'],
            'drive, relative' =>  ['c:a.txt', 'c_a.txt'],
            'parents' =>          ['../../a/./../b.txt', 'a/b.txt'],
            'parents, windows' => ['..\\..\\a.txt', 'a.txt'],
            'parents, spaced' =>  ['.. /. ./.../a.txt', 'a.txt'],
            'folder' =>           ['a//b/', 'a/b'],
            'control' =>          ["a\0b\r\n\x7F\u{85}.txt", 'a_b____.txt'],
            'not for windows' =>  ['a<b>c"d|e?f*g', 'a_b_c_d_e_f_g'],
            'not utf-8' =>        ["\xDCber/caf\xE9.txt", '_ber/caf_.txt'],
            'empty' =>            ['', 'file'],
            'nothing left' =>     ['/../', 'file'],
        ];
    }

    #[DataProvider('namesToClean')]
    public function testNames(string|int $name, string $expected): void {
        $this->assertSame([$expected], self::names($this->zip([$name, 'content'])));
    }

    public function testFilesWithTheSameNameAreNumbered(): void {
        $entries = $this->zip(['posts.atom', '1'], ['posts.atom', '2'], ['POSTS.atom', '3'], ['a.b/c', '4'], ['a.b/c', '5'], ['../a.b/c', '6'], ['posts-2.atom', '7']);
        $this->assertSame(['posts.atom', 'posts-2.atom', 'POSTS-3.atom', 'a.b/c', 'a.b/c-2', 'a.b/c-3', 'posts-2-2.atom'], self::names($entries));
        $this->assertSame(['1', '2', '3', '4', '5', '6', '7'], array_column($entries, 'content'));
    }

    public function testContentIsDeflatedOnlyIfThatMakesItSmaller(): void {
        $random = random_bytes(100000);
        $bytes = implode('', array_map('chr', range(0, 255)));
        $entries = $this->zip(['empty', ''], ['short', 'abc'], ['random', $random], ['bytes', str_repeat($bytes, 20)]);
        $this->assertSame(['', 'abc', $random, str_repeat($bytes, 20)], array_column($entries, 'content'));
        $this->assertSame([false, false, false, true], array_column($entries, 'deflated'));
    }

    public function testLargeContent(): void {
        $text = '';
        for ($i = 0; strlen($text) < 20000000; $i++)
            $text .= "Entry $i: ".md5((string) $i)."\n";
        $entries = $this->zip(['large.txt', $text], ['exact.txt', substr($text, 0, 2097152)], ['after.txt', 'after']);
        $this->assertTrue($text === $entries['large.txt']['content']);
        $this->assertTrue(substr($text, 0, 2097152) === $entries['exact.txt']['content']);
        $this->assertTrue($entries['large.txt']['deflated']);
        $this->assertSame('after', $entries['after.txt']['content']);
    }

    public static function times(): array {
        return [
            'in between' =>   ['2026-12-16 21:43:58', [2026, 12, 16, 21, 43, 58]],
            'odd second' =>   ['2026-02-03 04:05:07', [2026, 2, 3, 4, 5, 6]],
            'first' =>        ['1980-01-01 00:00:00', [1980, 1, 1, 0, 0, 0]],
            'before 1980' =>  ['1979-12-31 23:59:59', [1980, 1, 1, 0, 0, 0]],
            'before 1970' =>  ['1905-06-07 08:09:10', [1980, 1, 1, 0, 0, 0]],
            'last' =>         ['2107-12-31 23:59:59', [2107, 12, 31, 23, 59, 58]],
            'after 2107' =>   ['2108-01-01 00:00:00', [2107, 12, 31, 23, 59, 58]],
            'five digits' =>  ['@300000000000', [2107, 12, 31, 23, 59, 58]],
        ];
    }

    private static function date(int $time): array {
        return [($time >> 25) + 1980, $time >> 21 & 15, $time >> 16 & 31, $time >> 11 & 31, $time >> 5 & 63, ($time & 31) * 2];
    }

    #[DataProvider('times')]
    public function testTimes(string $time, array $expected): void {
        $this->assertSame($expected, self::date($this->zip(['a', 'b', strtotime($time)])['a']['time']));
    }

    public function testTheTimeIsNowByDefault(): void {
        $before = time() - 1;
        $time = vsprintf('%d-%d-%d %d:%d:%d', self::date($this->zip(['a', 'b'])['a']['time']));
        $this->assertGreaterThanOrEqual($before, strtotime($time));
        $this->assertLessThanOrEqual(time(), strtotime($time));
    }

    public function testContentThatIsNotAString(): void {
        $text = new class { public function __toString(): string { return 'text'; } };
        $values = [null, 0, 42, 1.5, true, false, $text, ['a'], new \stdClass];
        $entries = $this->zip(...array_map(fn($value) => ['a', $value], $values));
        $this->assertSame(['', '0', '42', '1.5', '1', '', 'text', '', ''], array_column($entries, 'content'));
    }

    public function testWithoutZlib(): void {
        $code = 'require $argv[1]; $zip = new Zip(); $zip->add("a.txt", str_repeat("a", 5000)); echo base64_encode($zip->contents());';
        $output = shell_exec(implode(' ', array_map('escapeshellarg', [PHP_BINARY, '-d', 'disable_functions=deflate_init', '-r', $code, realpath(self::ROOT.'/includes/class/Zip.php')])));
        $this->assertNotEmpty($output, 'PHP without zlib gave no zip file.');
        $entry = $this->read(base64_decode($output, true))['a.txt'];
        $this->assertSame(str_repeat('a', 5000), $entry['content']);
        $this->assertFalse($entry['deflated']);
    }

    public function testTooManyFiles(): void {
        $zip = new \Zip();
        for ($i = 0; $i < 65535; $i++)
            $zip->add((string) $i, '');
        $this->assertSame(65535, unpack('v', $zip->contents(), strlen($zip->contents()) - 12)[1]);
        $this->expectException(\LengthException::class);
        $zip->add('one more', '');
    }

    public function testTooLongName(): void {
        $zip = new \Zip();
        $zip->add(str_repeat('a', 65535), '');
        $this->expectException(\LengthException::class);
        $zip->add(str_repeat('b', 65536), '');
    }
}
