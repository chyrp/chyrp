<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/** Disabling a module or feather that asks about its data, with links and buttons, and by dragging (#694). */
final class DisableTest extends TestCase {
    private const QUESTIONS = ['module' => 'Do you want to delete "Test Data" & <all> of its data?',
                               'feather' => 'Do you want to delete the posts of this kind?'];

    /** @var array<string, string> The types of the test extensions that are enabled, with their folders. */
    private array $enabled = [];

    public static function extensions(): array {
        return ['module' => ['module', 'test_data'], 'feather' => ['feather', 'test_kind']];
    }

    protected function tearDown(): void {
        foreach ($this->enabled as $type => $name)
            $this->admin()->post('/includes/ajax.php', ['action' => "disable_$type", 'extension' => $name, 'confirm' => '1', 'hash' => $this->hash()]);
    }

    private function enable(string $type, string $name): void {
        if (!str_contains($this->page($this->admin(), "/admin/?action={$type}s")->body, "action=enable&amp;$type=$name&amp;"))
            $this->markTestSkipped("Needs the $type in tests/{$type}s/$name, which tests/site.sh copies to the test site.");

        $this->assertSame(302, $this->admin()->get("/admin/?action=enable&$type=$name&hash=".$this->hash())->status);
        $this->enabled[$type] = $name;
    }

    /** The test extension's data, or null if it isn't enabled. */
    private function data(): ?string {
        preg_match('~<meta name="test-data" content="(\w+)"~', $this->page($this->admin(), '/admin/?action=themes')->body, $data);
        return $data[1] ?? null;
    }

    /** The address of the extension's Disable link on the Extend page. */
    private function link(string $type, string $name): string {
        $page = $this->page($this->admin(), "/admin/?action={$type}s")->body;
        $this->assertSame(1, preg_match('~<a class="enable_button" href="([^"]+disable&amp;'."$type=$name".'&amp;[^"]+)">Disable</a>~', $page, $link));
        return html_entity_decode($link[1]);
    }

    /** Follows the Disable link and presses the button with this label. */
    private function answer(string $type, string $name, string $label): void {
        $question = new \DOMDocument();
        @$question->loadHTML('<?xml encoding="utf-8">'.$this->page($this->admin(), $this->link($type, $name))->body);
        $xpath = new \DOMXPath($question);
        $this->assertStringContainsString(self::QUESTIONS[$type], $xpath->evaluate('string(//form)'));
        $this->assertSame("/admin/?action={$type}s", strstr($xpath->evaluate('string(//form//a[.="Cancel"]/@href)'), '/admin/'));

        $button = $xpath->query('//form[@method="post"]//button[.="'.$label.'"]')->item(0);
        $this->assertNotNull($button, "There's no button \"$label\".");
        $response = $this->admin()->post($xpath->evaluate('string(//form/@action)'), [
            $button->getAttribute('name') => $button->getAttribute('value'),
            'hash' => $xpath->evaluate('string(//form//input[@name="hash"]/@value)'),
        ]);
        $this->assertSame(302, $response->status);
        $this->assertStringContainsString("$type disabled.", $this->page($this->admin(), (string) $response->header('location'))->body);
    }

    #[DataProvider('extensions')]
    public function testWithLinksAndButtons(string $type, string $name): void {
        $this->enable($type, $name);
        $data = $this->data();
        $this->assertNotNull($data);

        $this->answer($type, $name, 'Disable and Keep Data');
        $this->assertNull($this->data());
        $this->enable($type, $name);
        $this->assertSame($data, $this->data(), 'The data was deleted.');

        $this->answer($type, $name, 'Disable and Delete Data');
        $this->assertNull($this->data());
        $this->enable($type, $name);
        $this->assertNotSame($data, $this->data(), 'The data was kept.');
    }

    #[DataProvider('extensions')]
    public function testDeletingNeedsAPostAndTheKey(string $type, string $name): void {
        $this->enable($type, $name);
        $data = $this->data();
        $address = "/admin/?action=disable&$type=$name";
        $key = $this->hash();

        $this->assertStringContainsString('Disable and Delete Data', $this->page($this->admin(), "$address&confirm=1&hash=$key")->body);
        foreach ([[$address, []], [$address, ['hash' => strrev($key)]], ["$address&confirm&hash=$key", []]] as [$to, $fields])
            $this->assertSame(403, $this->admin()->post($to, $fields + ['confirm' => '1'])->status, $to);

        $this->assertSame(403, $this->admin()->get($address)->status);
        $this->assertSame($data, $this->data());

        $this->assertSame(302, $this->admin()->get("$address&hash=$key")->status);
        $this->enable($type, $name);
        $this->assertSame($data, $this->data(), 'An address deleted the data.');
    }

    #[DataProvider('extensions')]
    public function testItNeedsToggleExtensions(string $type, string $name): void {
        $this->enable($type, $name);
        $data = $this->data();
        $token = bin2hex(random_bytes(4));
        $password = bin2hex(random_bytes(8));
        $group = $this->createGroup("Chyrp test settings $token", ['view_site', 'change_settings']);
        $user = $this->createUser("chyrp-test-$token", "Chyrp test settings $token", true, $password);

        try {
            $client = $this->login("chyrp-test-$token", $password);
            $key = $this->hash($client, '/admin/?action=general_settings');
            $address = "/admin/?action=disable&$type=$name";
            foreach ([$client->get("$address&confirm"), $client->post($address, ['confirm' => '1', 'hash' => $key]),
                      $client->post($address, ['confirm' => '0', 'hash' => $key])] as $response) {
                $this->assertSame(403, $response->status);
                $this->assertStringContainsString('sufficient privileges', $response->body);
            }
            $this->assertSame($data, $this->data());
        } finally {
            $this->deleteUser($user);
            $this->deleteGroup($group);
        }
    }

    public static function bundled(): array {
        return ['aggregator' => ['aggregator', 'aggregation_settings', 'aggregate_every', '47'],
                'cacher' => ['cacher', 'cache_settings', 'cache_expire', '4700'],
                'recaptcha' => ['recaptcha', 'recaptcha_settings', 'recaptcha_min_score', '0.7'],
                'emailblog' => ['emailblog', 'emailblog_settings', 'minutes', '47'],
                'comments' => ['comments', 'comment_settings', 'comments_per_page', '47']];
    }

    /** Bundled modules keep or delete their settings as the owner answers (#725). */
    #[DataProvider('bundled')]
    public function testBundledModulesAskAboutTheirSettings(string $module, string $page, string $field, string $chosen): void {
        $setting = fn() => $this->page($this->admin(), "/admin/?action=$page")->inputValue($field);
        $enable = fn() => $this->assertSame(302, $this->admin()->get("/admin/?action=enable&module=$module&hash=".$this->hash())->status);
        $answer = function(string $label) use ($module) {
            $link = $this->link('module', $module);
            $this->assertStringContainsString('confirm', $link);
            $this->assertStringContainsString(">$label</button>", $this->page($this->admin(), $link)->body);
            $this->assertSame(302, $this->admin()->post("/admin/?action=disable&module=$module", ['confirm' => str_contains($label, 'Delete') ? '1' : '0', 'hash' => $this->hash()])->status);
        };

        if (str_contains($this->page($this->admin(), '/admin/?action=modules')->body, "action=disable&amp;module=$module&amp;"))
            $this->markTestSkipped("$module is in use on this site.");

        $enable();
        $answer('Disable and Delete Data');
        $enable();
        $first = $setting();
        $fields = ['hash' => $this->hash(), $field => $chosen];
        $fields += match ($module) {
            'cacher' => ['cache_exclude' => '', 'cache_memcached_hosts' => ''],
            'recaptcha' => ['recaptcha_site_key' => '', 'recaptcha_secret_key' => ''],
            'emailblog' => ['server' => 'mail.example.test', 'email' => 'example@gmail.com', 'subjpass' => 'BlogPost'],
            'comments' => ['allowed_comment_html' => 'em', 'default_comment_status' => 'denied', 'auto_reload_comments' => '30'],
            default => [],
        };
        $this->assertSame(302, $this->admin()->post("/admin/?action=$page", $fields)->status);
        $this->assertSame($chosen, $setting());

        $answer('Disable and Keep Data');
        $enable();
        $this->assertSame($chosen, $setting(), 'The settings were deleted.');

        $answer('Disable and Delete Data');
        $enable();
        $this->assertSame($first, $setting(), 'The settings were kept.');
        $answer('Disable and Delete Data');
    }

    public function testModulesWithoutAQuestionAreDisabledInOneStep(): void {
        $undo = $this->setModule('sitemap', true);
        try {
            $link = $this->link('module', 'sitemap');
            $this->assertStringEndsWith('&hash='.$this->hash(), $link);
            $this->assertSame(403, $this->admin()->get('/admin/?action=disable&module=sitemap&confirm')->status);
            $this->assertSame(302, $this->admin()->get($link)->status);
            $this->assertStringContainsString('action=enable&amp;module=sitemap&amp;', $this->page($this->admin(), '/admin/?action=modules')->body);
        } finally {
            $this->setModule('sitemap', false);
            $undo();
        }
    }

    #[DataProvider('extensions')]
    public function testDraggingAsksTheSameQuestion(string $type, string $name): void {
        $this->enable($type, $name);
        $data = $this->data();
        $ajax = fn(array $fields) => $this->admin()->post('/includes/ajax.php', $fields)->body;
        $this->assertSame(self::QUESTIONS[$type], $ajax(['action' => 'check_confirm', 'check' => $name, 'type' => $type]));

        foreach (['0' => true, '1' => false] as $answer => $kept) {
            $this->assertSame('{ "notifications": [] }', $ajax(['action' => "disable_$type", 'extension' => $name, 'confirm' => (string) $answer, 'hash' => $this->hash()]));
            $this->enable($type, $name);
            $this->assertSame($kept, $this->data() === $data);
        }
    }
}
