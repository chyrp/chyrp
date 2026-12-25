<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;

/** Theme::script_json(): the page's data block, which no value can end or break out of. */
final class ScriptJsonTest extends UnitTestCase {
    public static function setUpBeforeClass(): void {
        parent::setUpBeforeClass();
        self::load('class/Theme.php');
    }

    public function testAValueCantEndTheScriptElement(): void {
        $json = \Theme::script_json(['action' => '"+x+"</script><script>alert(1)</script><!--']);
        $this->assertStringNotContainsString('<', $json);
        $this->assertStringNotContainsString('>', $json);
        $this->assertSame('{"action":"\u0022+x+\u0022\u003C/script\u003E\u003Cscript\u003Ealert(1)\u003C/script\u003E\u003C!--"}', $json);
        $this->assertSame(['action' => '"+x+"</script><script>alert(1)</script><!--'], json_decode($json, true));
    }

    public function testQuotesAndAmpersandsAreEncoded(): void {
        $this->assertSame('{"text":"\u0027a\u0027 \u0026amp; \u0022b\u0022"}', \Theme::script_json(['text' => "'a' &amp; \"b\""]));
    }

    public function testInvalidUtf8BecomesAReplacementCharacter(): void {
        $this->assertSame('{"action":"\ufffd"}', \Theme::script_json(['action' => "\xFF"]));
    }

    public function testAddressesKeepTheirSlashes(): void {
        $this->assertSame('{"chyrp_url":"https://blog.example.test/chyrp"}', \Theme::script_json(['chyrp_url' => 'https://blog.example.test/chyrp']));
    }

    public function testTheTopIsAlwaysAnObject(): void {
        $this->assertSame('{}', \Theme::script_json([]));
        $this->assertSame('{"0":"a","list":["b","c"],"map":{"d":1}}', \Theme::script_json(['a', 'list' => ['b', 'c'], 'map' => ['d' => 1]]));
    }

    public function testValuesThatCantBeEncodedGiveAnEmptyObject(): void {
        $this->assertSame('{}', \Theme::script_json(['n' => NAN]));
    }
}
