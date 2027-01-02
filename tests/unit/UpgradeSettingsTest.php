<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/** upgrade.php and the module upgraders add every setting a fresh install writes, with the install's default. */
final class UpgradeSettingsTest extends UnitTestCase {
    /** Settings whose default differs between new installs and upgrades. */
    private const OTHER_WHEN_UPGRADING = ['enable_xmlrpc'];

    private const SITE_SPECIFIC = ['name', 'description', 'url', 'email', 'default_group', 'guest_group'];

    public static function upgraders(): array {
        $upgraders = ['core' => ['install.php', null, 'upgrade.php']];
        $modules = array_map(fn($upgrader) => basename(dirname($upgrader)), glob(self::ROOT.'/modules/*/upgrades.php'));
        foreach (array_unique(array_merge(['comments', 'recaptcha'], $modules)) as $module)
            $upgraders[$module] = ["modules/$module/$module.php", '__install', "modules/$module/upgrades.php"];

        return $upgraders;
    }

    private static function literal(string $code): bool {
        return !str_contains($code, '$') and !str_contains(str_replace('array(', '', $code), '(');
    }

    /** The settings $call is called with in $source, as setting => default (source text), preferring a literal default. */
    private static function settings(string $source, string $call): array {
        preg_match_all('/'.preg_quote($call, '/').'\((["\'])(?<setting>\w+)\1,\s*(?<default>.+?)\);\s*$/m', $source, $matches, PREG_SET_ORDER);
        $settings = [];
        foreach ($matches as ['setting' => $setting, 'default' => $default])
            if (!isset($settings[$setting]) or (!self::literal($settings[$setting]) and self::literal($default)))
                $settings[$setting] = $default;

        return $settings;
    }

    private static function installed(string $file, ?string $method): array {
        $source = file_get_contents(self::ROOT.'/'.$file);
        if ($method !== null) {
            $start = strpos($source, "function $method(");
            $end = ($start === false) ? false : strpos($source, 'function ', $start + 1);
            $source = ($start === false) ? '' : substr($source, $start, ($end === false) ? null : $end - $start);
        }

        return array_diff_key(self::settings($source, '$config->set') + self::defaults($source), array_flip(self::SITE_SPECIFIC));
    }

    /** The settings in $source's $defaults array, as setting => default (source text). */
    private static function defaults(string $source): array {
        if (!preg_match('/\$defaults = array\((.+?)\);\n/s', $source, $array))
            return [];

        preg_match_all('/^\s*\'(\w+)\' => (.+?),?$/m', $array[1], $matches);
        return array_combine($matches[1], $matches[2]);
    }

    private static function fallbacks(string $upgrader): array {
        $path = self::ROOT.'/'.$upgrader;

        return is_file($path) ? self::settings(file_get_contents($path), 'Config::fallback') : [];
    }

    #[DataProvider('upgraders')]
    public function testUpgraderAddsEveryInstalledSetting(string $file, ?string $method, string $upgrader): void {
        $missing = array_keys(array_diff_key(self::installed($file, $method), self::fallbacks($upgrader)));

        $this->assertSame([], $missing, "$upgrader does not add these settings from $file.");
    }

    #[DataProvider('upgraders')]
    public function testUpgraderUsesTheInstallDefaults(string $file, ?string $method, string $upgrader): void {
        $fallbacks = self::fallbacks($upgrader);
        $different = [];
        foreach (self::installed($file, $method) as $setting => $default)
            if (!in_array($setting, self::OTHER_WHEN_UPGRADING) and isset($fallbacks[$setting]) and self::literal($default) and self::literal($fallbacks[$setting]) and
                eval("return $default;") !== eval("return {$fallbacks[$setting]};"))
                $different[] = $setting;

        $this->assertSame([], $different, "$upgrader adds these settings with another default than $file.");
    }

    public function testXmlRpcIsOffOnNewInstallsOnly(): void {
        $this->assertSame('false', self::installed('install.php', null)['enable_xmlrpc']);
        $this->assertSame('true', self::fallbacks('upgrade.php')['enable_xmlrpc']);
    }

    public function testInstallSettingsAreFound(): void {
        $this->assertArrayHasKey('cookies_notification', self::installed('install.php', null));
        $this->assertArrayHasKey('check_updates_last', self::installed('install.php', null));
        $this->assertArrayHasKey('allow_nested_comments', self::installed('modules/comments/comments.php', '__install'));
        $this->assertSame('null', self::installed('modules/comments/comments.php', '__install')['akismet_api_key']);
        $this->assertCount(7, self::installed('modules/emailblog/emailblog.php', '__install'));
        $this->assertArrayHasKey('recaptcha_min_score', self::installed('modules/recaptcha/recaptcha.php', '__install'));
        $this->assertArrayNotHasKey('name', self::installed('install.php', null));
    }
}
