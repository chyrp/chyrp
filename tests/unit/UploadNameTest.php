<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/** Upload destination names (includes/helpers.php), without a database or site. */
final class UploadNameTest extends UnitTestCase
{
    public static function clientNames(): array
    {
        return [
            "dot-dot escapes the uploads directory" => ["../../../shell.php", "shell"],
            "dot-dot into the app tree"             => ["../../includes/pwn.php", "pwn"],
            "backslash separators"                  => ["..\\..\\win.php", "win"],
            "absolute path"                         => ["/etc/passwd", "passwd"],
            "nested directories"                    => ["a/b/c.txt", "c.txt"],
            "a script in the uploads directory"     => ["evil.php", "evil"],
            "a server configuration file"           => [".htaccess", "upload"],
        ];
    }

    #[DataProvider("clientNames")]
    public function testANameCannotReachOutsideTheUploadsDirectory(string $name, string $expected): void
    {
        $safe = \safe_upload_name($name);

        $this->assertSame($expected, $safe);
        $this->assertStringNotContainsString("/", $safe);
        $this->assertStringNotContainsString("\\", $safe);
    }

    public static function executableExtensions(): array
    {
        return [
            ["evil.php", "evil"],
            ["evil.php5", "evil"],
            ["evil.phtml", "evil"],
            ["EVIL.PHP", "EVIL"],
            ["evil.phtm", "evil"],
            ["evil.phar", "evil"],
            ["evil.cgi", "evil"],
            ["evil.py", "evil"],
            ["evil.sh", "evil"],
            ["evil.asp", "evil"],
            ["evil.aspx", "evil"],
            ["evil.jsp", "evil"],
            ["evil.html", "evil"],
            ["evil.shtml", "evil"],
            ["evil.svg", "evil"],
            ["evil.exe", "evil"],
        ];
    }

    #[DataProvider("executableExtensions")]
    public function testTheServerIsNeverGivenAFileItWouldRun(string $name, string $expected): void
    {
        $this->assertSame($expected, \safe_upload_name($name));
    }

    public static function ordinaryExtensions(): array
    {
        return [
            ["photo.jpg", "photo.jpg"],
            ["report.PDF", "report.pdf"],
            ["archive.tar.gz", "archive-tar.gz"],
            ["clip.mp4", "clip.mp4"],
        ];
    }

    #[DataProvider("ordinaryExtensions")]
    public function testAnOrdinaryNameKeepsItsExtension(string $name, string $expected): void
    {
        $this->assertSame($expected, \safe_upload_name($name));
    }

    public function testANonAsciiNameIsNotCutShort(): void
    {
        $this->assertSame("фото.jpg", \safe_upload_name("фото.jpg"));
        $this->assertSame("фото", \safe_upload_name("фото.php"));
    }

    public function testAnEmptyNameFallsBackInsteadOfBecomingEmpty(): void
    {
        $this->assertSame("upload", \safe_upload_name(""));
        $this->assertSame("upload", \safe_upload_name("   "));
        $this->assertSame("upload", \safe_upload_name("..."));
        $this->assertSame("upload", \safe_upload_name("/"));
        $this->assertSame("upload.jpg", \safe_upload_name(".jpg"));
        $this->assertSame("file", \safe_upload_name("", "file"));
    }

    public function testTheFallbackIsReducedLikeAnyOtherName(): void
    {
        $this->assertSame("evilphp", \safe_upload_name("", "../../evil.php"));
        $this->assertStringNotContainsString("/", \safe_upload_name("", "../../evil.php"));
    }

    public function testSomethingThatIsNotANameCannotBreakTheCall(): void
    {
        $this->assertSame("upload", \safe_upload_name(null));
        $this->assertSame("upload", \safe_upload_name(array("name" => "evil.php")));
    }

    public function testANullByteCannotHideAVisibleExtension(): void
    {
        $this->assertSame("shell-php.jpg", \safe_upload_name("shell.php\0.jpg"));
    }

    public function testSpacesBecomeDashesLikeTheFormUploader(): void
    {
        $this->assertSame("my-photo-1.png", \safe_upload_name("my photo (1).png"));
    }

    public function testALongNameIsTruncated(): void
    {
        $safe = \safe_upload_name(str_repeat("a", 150).".jpg");

        $this->assertSame(str_repeat("a", 100).".jpg", $safe);
        $this->assertSame(104, strlen($safe));
    }

    public static function refusedExtensions(): array
    {
        return [
            ["php"], [".php"], ["PHP"], [" phtml "], ["phar"], ["cgi"], ["py"],
            ["sh"], ["asp"], ["aspx"], ["jsp"], ["exe"], ["com"], ["bat"],
            ["html"], ["htm"], ["xhtml"], ["shtml"], ["shtm"], ["svg"], ["svgz"],
            ["xht"], ["js"], ["mjs"], ["htaccess"], ["htpasswd"],
            ["php:"], ['php::$DATA'], ["php."], ["php "]
        ];
    }

    #[DataProvider("refusedExtensions")]
    public function testTheRefusedExtensionListCoversTheExecutableShapes(string $extension): void
    {
        $this->assertTrue(\refused_upload_extension($extension));
    }

    public static function acceptedExtensions(): array
    {
        return [["jpg"], ["jpeg"], ["png"], ["gif"], ["webp"], ["mp4"], ["mp3"], ["pdf"], ["zip"], ["gz"], [""]];
    }

    #[DataProvider("acceptedExtensions")]
    public function testAnOrdinaryExtensionIsNotRefused(string $extension): void
    {
        $this->assertFalse(\refused_upload_extension($extension));
    }

    public static function numberedNames(): array
    {
        return [
            "a name with no extension keeps it that way" => ["evil", 2, "evil-2"],
            "an ordinary name"                           => ["photo.jpg", 2, "photo-2.jpg"],
            "a double extension"                         => ["archive.tar.gz", 3, "archive-3.tar.gz"],
            "the counter is part of the stem"            => ["a.b", 2, "a-2.b"],
            "two digits"                                 => ["photo.jpg", 10, "photo-10.jpg"],
        ];
    }

    #[DataProvider("numberedNames")]
    public function testACollisionIsNumberedWithoutLosingTheExtension(string $name, int $num, string $expected): void
    {
        $this->assertSame($expected, \numbered_filename($name, $num));
    }

    public static function uploadExtensions(): array
    {
        return [
            "an ordinary photo"                 => ["jpg", true],
            "an upper-case photo"               => ["JPG", true],
            "a script"                          => ["php", false],
            "a script in a case the server keeps" => ["PhP", false],
            "a script with a trailing colon"    => ["php:", false],
            "a script with an alternate stream" => ['php::$DATA', false],
            "a script with a trailing dot"      => ["php.", false],
            "a script with a trailing space"    => ["php ", false],
            "an active document"                => ["svgz", false],
            "a client-side script"              => ["js", false],
            "a path separator"                  => ["jp/g", false],
            "an empty extension"                => ["", false],
            "a compressed tarball"              => ["tar.gz", true],
            "a bzip2 tarball"                   => ["tar.bz2", true],
            "a script in the last component"    => ["tar.php.gz", false],
            "a script before a photo"           => ["php.jpg", false],
            "a script after a tarball"          => ["tar.gz.php", false],
        ];
    }

    #[DataProvider("uploadExtensions")]
    public function testTheFormUploaderRefusesAnythingItCannotVouchFor(string $extension, bool $accepted): void
    {
        $this->assertSame($accepted, \upload_extension_is_acceptable($extension));
    }

    public static function storedExtensions(): array
    {
        return [
            "an ordinary photo"       => ["photo.jpg", "jpg"],
            "a compressed tarball"    => ["archive.tar.gz", "tar.gz"],
            "a bzip2 tarball"         => ["archive.tar.bz2", "tar.bz2"],
            "a script before a photo" => ["evil.php.jpg", "jpg"],
            "no extension at all"     => ["evil", "evil"],
        ];
    }

    #[DataProvider("storedExtensions")]
    public function testTheStoredExtensionIsThePartTheGateChecks(string $name, string $extension): void
    {
        $parts = \upload_file_parts($name);

        $this->assertSame($extension, end($parts));
    }

    public function testAStoredNameKeepsTheExtensionTheGateApproved(): void
    {
        $tarball = \upload_file_parts("archive.tar.gz");
        $trap = \upload_file_parts("archive.tar.php");

        $this->assertTrue(\upload_extension_is_acceptable(end($tarball)));
        $this->assertFalse(\upload_extension_is_acceptable(end($trap)));
    }

    public function testTheXmlrpcUploadBuildsItsNameFromTheSanitiser(): void
    {
        $source = file_get_contents(realpath(self::ROOT."/includes/xmlrpc.php"));
        $start = strpos($source, "function metaWeblog_newMediaObject");
        $this->assertNotFalse($start, "metaWeblog_newMediaObject is gone");

        $body = substr($source, $start, strpos($source, "function ", $start + 10) - $start);

        $this->assertStringContainsString("safe_upload_name(\$args[3]['name'])", $body);
        $this->assertStringNotContainsString("trim(\$args[3]['name']", $body);
    }
}