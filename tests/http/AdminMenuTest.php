<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/**
 * Settings → General → Admin Menu groups Manage in a labelled row, or every
 * section in a side column, with Import and Export in Manage either way (#818,
 * #847, needs admin credentials). The Test Menu and Comments modules, and the
 * Text and Quote feathers, are enabled for the tests if they aren't.
 */
final class AdminMenuTest extends TestCase {
    private ?string $menu_before = null;

    /** @return array<string, string> The General Settings form's fields as they are. */
    private function generalSettings(): array {
        $form = new \DOMDocument();
        @$form->loadHTML('<?xml encoding="utf-8">'.$this->page($this->admin(), '/admin/?action=general_settings')->body);
        $xpath = new \DOMXPath($form);

        $fields = [];
        foreach ($xpath->query('//form[@id="general_settings"]//input[@type="checkbox"][@checked]') as $input)
            $fields[$input->getAttribute('name')] = 'on';
        foreach ($xpath->query('//form[@id="general_settings"]//input[not(@type="checkbox")]') as $input)
            $fields[$input->getAttribute('name')] = $input->getAttribute('value');
        foreach ($xpath->query('//form[@id="general_settings"]//textarea') as $textarea)
            $fields[$textarea->getAttribute('name')] = $textarea->textContent;
        foreach ($xpath->query('//form[@id="general_settings"]//select') as $select)
            $fields[$select->getAttribute('name')] = $xpath->evaluate('string(.//option[@selected]/@value)', $select);

        return $fields;
    }

    private function setMenu(string $menu): void {
        $fields = $this->generalSettings();
        $this->menu_before ??= $fields['admin_menu'] ?? 'row';
        $response = $this->admin()->post('/admin/?action=general_settings', ['admin_menu' => $menu] + $fields);
        $this->assertSame(302, $response->status, "The admin menu couldn't be set to $menu.");
    }

    private function setFeather(string $feather, bool $on): \Closure {
        $enabled = str_contains($this->page($this->admin(), '/admin/?action=feathers')->body, "action=disable&amp;feather=$feather&amp;");
        $set = function (bool $on) use ($feather) {
            $action = $on ? 'enable' : 'disable';
            $this->assertSame(302, $this->admin()->get("/admin/?action=$action&feather=$feather&hash=".$this->hash())->status,
                              "Couldn't $action the $feather feather.");
        };

        if ($enabled === $on)
            return function () {};

        $set($on);
        return fn() => $set($enabled);
    }

    #[\PHPUnit\Framework\Attributes\After]
    protected function restoreMenu(): void {
        if ($this->menu_before !== null)
            $this->setMenu($this->menu_before);

        $this->menu_before = null;
    }

    /** @return array<string, array<string, string>> Group title => action => the item's text, of the grouped menu. */
    private static function menu(string $body, string $class): array {
        if (!preg_match('~<nav class="[^"]*\b'.$class.'\b[^"]*"[^>]*>(.*?)</nav>~s', $body, $nav))
            return [];

        $pattern = ($class == 'menu-row') ?
            '~<span class="menu-group-label"[^>]*>([^<]+)</span>\s*<ul[^>]*>(.*?)</ul>~s' :
            '~<span class="menu-side-heading"[^>]*>([^<]+)</span>\s*<ul[^>]*>(.*?)</ul>~s' ;

        preg_match_all($pattern, $nav[1], $found, PREG_SET_ORDER);
        $groups = [];
        foreach ($found as [, $title, $list]) {
            preg_match_all('~<a href="[^"]*action=([\w&;=]+)"[^>]*>(.*?)</a>~s', $list, $items, PREG_SET_ORDER);
            foreach ($items as [, $action, $text])
                $groups[$title][html_entity_decode($action)] = trim(preg_replace('~\s+~', ' ', strip_tags(preg_replace('~<span aria-hidden="true">.*?</span>~', ' ', $text))));
        }
        return $groups;
    }

    private static function label(string $body, string $class): ?string {
        return preg_match('~<nav class="[^"]*\b'.$class.'\b[^"]*" aria-label="([^"]+)"~', $body, $m) ? $m[1] : null;
    }

    private static function current(string $body): array {
        preg_match_all('~<a href="[^"]*action=([\w&;=]+)" aria-current="page"~', $body, $m);
        return array_map('html_entity_decode', $m[1]);
    }

    /** @return array<string, bool> Action => whether it's the current tab. */
    private static function tabs(string $body): array {
        if (!preg_match('~<nav class="page-tabs"[^>]*>(.*?)</nav>~s', $body, $nav))
            return [];

        preg_match_all('~<li( class="selected")?><a href="[^"]*action=(\w+)"~', $nav[1], $items, PREG_SET_ORDER);
        $tabs = [];
        foreach ($items as $item)
            $tabs[$item[2]] = $item[1] !== '';
        return $tabs;
    }

    private static function tab(string $body, string $tab): ?bool {
        if (!preg_match('~<li class="'.$tab.'( selected)?"~', $body, $match))
            return null;
        return isset($match[1]);
    }

    public function testANewSiteHasTheTabRow(): void {
        $this->assertSame('row', $this->generalSettings()['admin_menu']);
        $this->assertStringContainsString('<body class="layout-row">', $this->page($this->admin(), '/admin/?action=import')->body);
    }

    public function testEachLayoutMarksEveryAdminPage(): void {
        foreach (['row', 'side'] as $menu) {
            $this->setMenu($menu);
            foreach (['write_post', 'manage_posts', 'general_settings', 'import', 'export', 'modules'] as $page)
                $this->assertStringContainsString("<body class=\"layout-$menu\">", $this->page($this->admin(), "/admin/?action=$page")->body, "$menu: $page");
        }
    }

    public function testTheSettingIsSavedAndOnlyKnowsTwoMenus(): void {
        $this->setMenu('side');
        $this->assertSame('side', $this->generalSettings()['admin_menu']);

        $this->setMenu('nonsense');
        $this->assertSame('row', $this->generalSettings()['admin_menu']);
    }

    public function testTheRowGroupsManageWithImportAndExportLast(): void {
        $restore = [$this->setModule('test_menu', true), $this->setModule('comments', true)];

        try {
            $this->setMenu('row');
            $body = $this->page($this->admin(), '/admin/?action=manage_posts')->body;
            $groups = self::menu($body, 'menu-row');

            $this->assertSame('Manage', self::label($body, 'menu-row'));
            $this->assertStringNotContainsString('id="sub-nav"', $body);
            $this->assertSame(['Content', 'People', 'Modules', 'Data'], array_keys($groups));
            $this->assertSame(['import', 'export'], array_keys($groups['Data']));
            $this->assertArrayHasKey('manage_posts', $groups['Content']);
            $this->assertArrayHasKey('manage_comments', $groups['Content']);
            $this->assertArrayNotHasKey('manage_spam', $groups['Content']);
            $this->assertSame(['manage_users'], array_keys($groups['People']));
            $this->assertSame(['manage_test_menu', 'manage_test_menu_self'], array_keys($groups['Modules']));
            $this->assertSame('Test Menu 4 waiting', $groups['Modules']['manage_test_menu']);
            $this->assertSame(['manage_posts'], self::current($body));

            $settings = $this->page($this->admin(), '/admin/?action=general_settings')->body;
            $this->assertStringContainsString('id="sub-nav"', $settings);
            $this->assertNull(self::label($settings, 'menu-side'));
            $this->assertStringNotContainsString('action=import"', $settings);

            foreach (['write_post', 'write_page', 'modules', 'themes'] as $page) {
                $body = $this->page($this->admin(), "/admin/?action=$page")->body;
                $this->assertStringContainsString('id="sub-nav"', $body, $page);
                $this->assertNull(self::label($body, 'menu-side'), $page);
                $this->assertNull(self::label($body, 'menu-row'), $page);
                $this->assertStringNotContainsString('with-menu-side', $body, $page);
            }

            $import = $this->page($this->admin(), '/admin/?action=import')->body;
            $this->assertTrue(self::tab($import, 'manage'), "Import: the Manage tab isn't highlighted.");
            $this->assertFalse(self::tab($import, 'settings'), 'Import: the Settings tab is highlighted.');
            $this->assertSame(['import'], self::current($import));
        } finally {
            array_map(fn($undo) => $undo(), $restore);
        }
    }

    public function testTheSideColumnGroupsManageAndSettingsWithImportAndExportInManage(): void {
        $restore = [$this->setModule('test_menu', true), $this->setModule('comments', true)];

        try {
            $this->setMenu('side');
            $body = $this->page($this->admin(), '/admin/?action=manage_posts')->body;
            $groups = self::menu($body, 'menu-side');

            $this->assertSame('Manage', self::label($body, 'menu-side'));
            $this->assertStringNotContainsString('id="sub-nav"', $body);
            $this->assertSame(['Content', 'People', 'Modules', 'Data'], array_keys($groups));
            $this->assertSame(['import', 'export'], array_keys($groups['Data']));
            $this->assertSame(['manage_comments', 'manage_spam'], array_values(array_intersect(array_keys($groups['Content']), ['manage_comments', 'manage_spam'])));
            $this->assertSame(['manage_users', 'manage_groups'], array_keys($groups['People']));
            $this->assertSame(['manage_test_menu', 'manage_test_menu_queue', 'manage_test_menu_self'], array_keys($groups['Modules']));
            $this->assertSame('Test Menu', $groups['Modules']['manage_test_menu']);
            $this->assertSame('Test Menu Queue 4 waiting', $groups['Modules']['manage_test_menu_queue']);

            foreach (['import', 'export'] as $page) {
                $body = $this->page($this->admin(), "/admin/?action=$page")->body;
                $this->assertSame('Manage', self::label($body, 'menu-side'), $page);
                $this->assertSame([$page], self::current($body), $page);
                $this->assertTrue(self::tab($body, 'manage'), "$page: the Manage tab isn't highlighted.");
                $this->assertFalse(self::tab($body, 'settings'), "$page: the Settings tab is highlighted.");
            }

            foreach (['general_settings', 'content_settings'] as $page) {
                $body = $this->page($this->admin(), "/admin/?action=$page")->body;
                $groups = self::menu($body, 'menu-side');

                $this->assertSame('Settings', self::label($body, 'menu-side'), $page);
                $this->assertSame(['Site', 'Modules'], array_keys($groups), $page);
                $this->assertSame(['general_settings', 'content_settings', 'user_settings', 'route_settings'], array_keys($groups['Site']), $page);
                $this->assertStringNotContainsString('action=import"', $body, $page);
                $this->assertArrayHasKey('test_menu_settings', $groups['Modules'], $page);
                $this->assertArrayHasKey('comment_settings', $groups['Modules'], $page);
                $this->assertSame([$page], self::current($body), $page);
                $this->assertTrue(self::tab($body, 'settings'), "$page: the Settings tab isn't highlighted.");
                $this->assertFalse(self::tab($body, 'manage'), "$page: the Manage tab is highlighted.");
            }

        } finally {
            array_map(fn($undo) => $undo(), $restore);
        }
    }

    public function testTheSideColumnStaysOnWriteAndExtend(): void {
        $restore = [$this->setFeather('text', true), $this->setFeather('quote', true)];

        try {
            $this->sideColumnOnWriteAndExtend();
        } finally {
            array_map(fn($undo) => $undo(), array_reverse($restore));
        }
    }

    private function sideColumnOnWriteAndExtend(): void {
        $this->setMenu('side');

        $write = $this->page($this->admin(), '/admin/?action=write_post')->body;
        $groups = self::menu($write, 'menu-side');
        $feathers = array_keys($groups['Posts'] ?? []);

        $this->assertSame('Write', self::label($write, 'menu-side'));
        $this->assertStringNotContainsString('id="sub-nav"', $write);
        $this->assertStringContainsString('with-menu-side', $write);
        $this->assertSame(['Posts', 'Pages'], array_keys($groups));
        $this->assertGreaterThanOrEqual(2, count($feathers));
        $this->assertSame(array_values(preg_grep('~^write_post&feather=\w+$~', $feathers)), $feathers);
        $this->assertSame(['write_page'], array_keys($groups['Pages']));
        $this->assertSame([$feathers[0]], self::current($write));
        $this->assertTrue(self::tab($write, 'write'), "Write: the Write tab isn't highlighted.");
        $this->assertFalse(self::tab($write, 'manage'), 'Write: the Manage tab is highlighted.');
        $this->assertStringContainsString('id="list_feathers['.substr($feathers[0], strlen('write_post&feather=')).']"', $write);

        $other = $this->page($this->admin(), '/admin/?action='.$feathers[1])->body;
        $this->assertSame('Write', self::label($other, 'menu-side'));
        $this->assertSame([$feathers[1]], self::current($other));

        $page = $this->page($this->admin(), '/admin/?action=write_page')->body;
        $this->assertSame('Write', self::label($page, 'menu-side'));
        $this->assertSame(['write_page'], self::current($page));
        $this->assertTrue(self::tab($page, 'write'), "Write Page: the Write tab isn't highlighted.");

        foreach (['modules', 'feathers', 'themes'] as $action) {
            $body = $this->page($this->admin(), "/admin/?action=$action")->body;
            $groups = self::menu($body, 'menu-side');

            $this->assertSame('Extend', self::label($body, 'menu-side'), $action);
            $this->assertStringNotContainsString('id="sub-nav"', $body, $action);
            $this->assertSame(['modules', 'feathers', 'themes'], array_keys($groups['Extensions'] ?? []), $action);
            $this->assertSame([$action], self::current($body), $action);
            $this->assertTrue(self::tab($body, 'extend'), "$action: the Extend tab isn't highlighted.");
        }
    }

    public function testTheRowShowsATabOnItsPageAndCountsItOnItsParent(): void {
        $restore = $this->setModule('comments', true);

        try {
            $this->setMenu('row');

            $comments = $this->page($this->admin(), '/admin/?action=manage_comments')->body;
            $this->assertSame(['manage_comments' => true, 'manage_spam' => false], self::tabs($comments));
            $this->assertContains('manage_comments', self::current($comments));

            $spam = $this->page($this->admin(), '/admin/?action=manage_spam')->body;
            $this->assertSame(['manage_comments' => false, 'manage_spam' => true], self::tabs($spam));
            $this->assertSame(['manage_comments', 'manage_spam'], self::current($spam));
            $this->assertMatchesRegularExpression('~^Spam \((\d+)\)$~', trim(strip_tags(preg_replace('~.*<nav class="page-tabs".*?action=manage_spam"[^>]*>(.*?)</a>.*~s', '$1', $spam))));

            preg_match('~Spam \((\d+)\)~', $spam, $count);
            $item = self::menu($spam, 'menu-row')['Content']['manage_comments'];
            if ((int) $count[1] > 0)
                $this->assertStringEndsWith(" {$count[1]} waiting", $item);
            else
                $this->assertStringNotContainsString('waiting', $item);

            $groups = $this->page($this->admin(), '/admin/?action=manage_groups')->body;
            $this->assertSame(['manage_users' => false, 'manage_groups' => true], self::tabs($groups));
            $this->assertArrayHasKey('manage_users', self::menu($groups, 'menu-row')['People']);

            $posts = $this->page($this->admin(), '/admin/?action=manage_posts')->body;
            $this->assertSame([], self::tabs($posts));
        } finally {
            $restore();
        }
    }

    public function testTheSideColumnListsTabsAsItemsOfTheirOwn(): void {
        $restore = $this->setModule('comments', true);

        try {
            $this->setMenu('side');

            $spam = $this->page($this->admin(), '/admin/?action=manage_spam')->body;
            $this->assertSame([], self::tabs($spam));
            $this->assertSame(['manage_spam'], self::current($spam));

            preg_match('~Spam \((\d+)\)~', $spam, $count);
            $content = self::menu($spam, 'menu-side')['Content'];
            $this->assertStringNotContainsString('waiting', $content['manage_comments']);
            if ((int) $count[1] > 0)
                $this->assertStringEndsWith(" {$count[1]} waiting", $content['manage_spam']);

            $groups = $this->page($this->admin(), '/admin/?action=manage_groups')->body;
            $this->assertSame([], self::tabs($groups));
            $this->assertSame(['manage_groups'], self::current($groups));
            $this->assertSame(['manage_users', 'manage_groups'], array_keys(self::menu($groups, 'menu-side')['People']));
        } finally {
            $restore();
        }
    }

    public function testSomeoneWhoOnlyChangesSettingsFindsImportAndExport(): void {
        $token = bin2hex(random_bytes(4));
        $password = bin2hex(random_bytes(8));
        $this->createGroup("Chyrp test settings $token", ['view_site', 'change_settings']);
        $this->createUser("chyrp-test-$token", "Chyrp test settings $token", true, $password);
        $client = $this->login("chyrp-test-$token", $password);

        $this->setMenu('row');
        $body = $this->page($client, '/admin/?action=general_settings')->body;
        $this->assertNotNull(self::tab($body, 'manage'), 'The row: there is no Manage tab.');
        $manage = $this->page($client, '/admin/?action=manage')->body;
        $this->assertSame(['import'], self::current($manage), 'The row: Manage does not open on Import.');
        $this->assertSame(['Data'], array_keys(self::menu($manage, 'menu-row')));

        $this->setMenu('side');
        $body = $this->page($client, '/admin/?action=general_settings')->body;
        $this->assertNotNull(self::tab($body, 'manage'), 'The side column: there is no Manage tab.');
        $manage = $this->page($client, '/admin/?action=manage')->body;
        $this->assertSame(['import'], self::current($manage), 'The side column: Manage does not open on Import.');
        $this->assertSame(['Data'], array_keys(self::menu($manage, 'menu-side')));
        $this->assertSame(['import', 'export'], array_keys(self::menu($manage, 'menu-side')['Data']));
    }
}
