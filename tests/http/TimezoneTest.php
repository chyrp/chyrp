<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/** General Settings shows and keeps the time zone that is set, whatever its name (needs admin credentials). */
final class TimezoneTest extends TestCase {
    /** @return array<string, string> The form's fields with their values, as a browser sends them. */
    private function settings(): array {
        $form = new \DOMDocument();
        @$form->loadHTML('<?xml encoding="utf-8">'.$this->page($this->admin(), '/admin/?action=general_settings')->body);
        $xpath = new \DOMXPath($form);

        $fields = [];
        foreach ($xpath->query('//form[@id="general_settings"]//input[@name][not(@type="checkbox") or @checked]') as $input)
            $fields[$input->getAttribute('name')] = $input->getAttribute('value') ?: ($input->getAttribute('type') == 'checkbox' ? 'on' : '');
        $fields['description'] = ltrim($xpath->evaluate('string(//textarea[@name="description"])'), "\n");
        foreach (['timezone', 'locale'] as $name) {
            $selected = $xpath->query("//select[@name=\"$name\"]//option[@selected]");
            $option = $selected->item(0) ?? $xpath->query("//select[@name=\"$name\"]//option")->item(0);
            $fields[$name] = $option->getAttribute('value');
        }
        return $fields;
    }

    private function save(array $fields): void {
        $this->assertCleanResponse($this->admin()->post('/admin/?action=general_settings', $fields), 302);
    }

    public static function timezones(): array {
        return [['UTC'], ['US/Eastern'], ['Etc/GMT+5'], ['Europe/Berlin']];
    }

    #[DataProvider('timezones')]
    public function testSavingKeepsTheTimezone(string $timezone): void {
        $before = $this->settings();
        try {
            $this->save(['timezone' => $timezone] + $before);
            $fields = $this->settings();
            $this->assertSame($timezone, $fields['timezone'], 'The page shows another time zone.');
            $this->save($fields);
            $this->assertSame($timezone, $this->settings()['timezone'], 'Saving the page changed the time zone.');
        } finally {
            $this->save($before);
        }
    }

    public function testUtcCanBeChosen(): void {
        $this->assertStringContainsString('<option value="UTC"', $this->page($this->admin(), '/admin/?action=general_settings')->body);
    }
}
