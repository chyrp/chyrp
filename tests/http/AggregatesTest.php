<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/**
 * Manage Aggregates is only for users who may manage aggregates, and is laid
 * out like the other Manage pages, with a search. Add and Edit refuse missing
 * fields and taken names with a warning and keep what was typed. Its search
 * takes name:value pairs (#838). The Aggregator module is enabled for the test
 * if it isn't.
 */
final class AggregatesTest extends TestCase {
    private bool $enabled_here = false;

    protected function setUp(): void {
        if (str_contains($this->page($this->admin(), '/admin/?action=modules')->body, 'action=disable&amp;module=aggregator&amp;'))
            return;

        $response = $this->admin()->get('/admin/?action=enable&module=aggregator&hash='.$this->hash());
        $this->assertSame(302, $response->status, "The Aggregator module couldn't be enabled.");
        $this->enabled_here = true;
    }

    protected function tearDown(): void {
        if ($this->enabled_here)
            $this->assertSame(302, $this->admin()->get('/admin/?action=disable&module=aggregator&hash='.$this->hash())->status,
                              "The Aggregator module couldn't be disabled again.");
    }

    private function save(string $action, array $fields): \Chyrp\Tests\Response {
        return $this->admin()->post("/admin/?action=$action", $fields + [
            'url' => 'http://localhost/', 'feather' => 'text', 'author' => '1', 'status' => 'draft',
            'data' => 'title: title', 'hash' => $this->hash(),
        ]);
    }

    private function destroy(string $name): void {
        $this->admin()->post('/admin/?action=destroy_aggregate', ['id' => $name, 'destroy' => 'indubitably', 'hash' => $this->hash()]);
    }

    private static function document(\Chyrp\Tests\Response $response): \DOMXPath {
        $document = new \DOMDocument();
        @$document->loadHTML('<?xml encoding="utf-8">'.$response->body);
        return new \DOMXPath($document);
    }

    public function testTheListIsLaidOutLikeTheOtherManagePages(): void {
        $name = self::marker('aggregate');
        $this->assertSame(302, $this->save('new_aggregate', ['name' => $name, 'url' => 'http://localhost/'.self::token($name).'.xml'])->status);
        try {
            $xpath = self::document($this->page($this->admin(), '/admin/?action=manage_aggregates'));
            $this->assertCount(0, $xpath->query('//*[contains(@class, "table_head")]'));
            $this->assertCount(0, $xpath->query('//div[@id="content"]//h2[.="Need more detail?"]'));
            $this->assertCount(1, $xpath->query('//div[@class="list-top"]//form//input[@name="action"][@value="manage_aggregates"]'));
            $this->assertCount(1, $xpath->query('//div[@class="list-top"]//a[contains(@class, "button")][contains(@href, "new_aggregate")]'));
            $this->assertCount(1, $xpath->query('//label[@for="query"]'));
            $this->assertCount(0, $xpath->query('//table//*[@border or @cellspacing or @cellpadding]'));

            $by_address = self::document($this->page($this->admin(), '/admin/?action=manage_aggregates&query='.strtoupper(self::token($name)).'.XML'));
            $this->assertCount(1, $by_address->query('//tbody/tr[contains(@class, "aggregate")]'), "Searching by the address didn't find just the aggregate.");
            $by_name = self::document($this->page($this->admin(), '/admin/?action=manage_aggregates&query='.rawurlencode($name)));
            $this->assertCount(1, $by_name->query('//tbody/tr[contains(@class, "aggregate")]'));

            $none = self::document($this->page($this->admin(), '/admin/?action=manage_aggregates&query=no-such-aggregate-'.self::token($name)));
            $this->assertCount(0, $none->query('//tbody/tr[contains(@class, "aggregate")]'));
            $empty = $none->query('//tbody/tr[@class="last"]/td')->item(0);
            $this->assertStringStartsWith('No aggregates match.', trim($empty->textContent));
            $this->assertSame('7', $empty->getAttribute('colspan'), "The empty row doesn't span every column.");
        } finally {
            $this->destroy($name);
        }
    }

    public function testNameValuePairsFilterTheList(): void {
        $token = bin2hex(random_bytes(4));
        $draft = "Chyrp draft $token";
        $private = "Chyrp private $token";
        $this->assertSame(302, $this->save('new_aggregate', ['name' => $draft, 'url' => "http://localhost/$token-1.xml"])->status);
        $this->assertSame(302, $this->save('new_aggregate', ['name' => $private, 'url' => "http://localhost/$token-2.xml", 'status' => 'private'])->status);
        try {
            $names = function(string $query): array {
                $xpath = self::document($this->page($this->admin(), '/admin/?action=manage_aggregates&query='.rawurlencode($query)));
                return array_map(fn($cell) => trim($cell->firstChild->textContent), iterator_to_array($xpath->query('//tbody/tr[contains(@class, "aggregate")]/td[@class="main"]/div')));
            };

            $this->assertSame([$private], $names("$token status:private"));
            $this->assertSame([$draft], $names("$token status:DRAFT"));
            $this->assertEqualsCanonicalizing([$draft, $private], $names("$token feather:text"));
            $this->assertSame([], $names("$token feather:video"));
            $this->assertSame([$private], $names("name:\"$private\""));
            $this->assertSame([$draft], $names("url:http://localhost/$token-1.xml"));
            $this->assertSame([], $names("$token group:admin"));

            $xpath = self::document($this->page($this->admin(), '/admin/?action=manage_aggregates'));
            $tokens = array_map(fn($option) => $option->getAttribute('data-token'), iterator_to_array($xpath->query('//ul[@id="list-suggest"]/li')));
            foreach (['feather:text', 'status:draft', 'status:private'] as $expected)
                $this->assertContains($expected, $tokens);
            $this->assertNotEmpty(array_filter($tokens, fn($token) => str_starts_with($token, 'author:')));
            $this->assertCount(1, $xpath->query('//button[contains(@class, "list-help-button")]'));
            $this->assertCount(0, $xpath->query('//div[@id="list-help"]//code[starts-with(., "year:") or starts-with(., "day:")]'));
        } finally {
            $this->destroy($draft);
            $this->destroy($private);
        }
    }

    public function testMissingFieldsAndTakenNamesAreRefusedAndKept(): void {
        $name = self::marker('aggregate');
        $other = self::marker('aggregate');
        try {
            $added = $this->save('new_aggregate', ['name' => '', 'url' => 'http://localhost/kept.xml', 'status' => 'private', 'data' => 'title: kept']);
            $this->assertSame(200, $added->status);
            $this->assertStringContainsString('Please enter a name for the aggregate.', $added->body);
            $this->assertSame('http://localhost/kept.xml', $added->inputValue('url'));
            $this->assertStringContainsString('<option value="private" selected="selected">', $added->body);
            $this->assertStringContainsString('title: kept</textarea>', $added->body);
            $this->assertSame([], $added->phpErrors());

            $no_url = $this->save('new_aggregate', ['name' => $name, 'url' => '']);
            $this->assertSame(200, $no_url->status);
            $this->assertStringContainsString('Please enter the source URL of the aggregate.', $no_url->body);
            $this->assertSame($name, $no_url->inputValue('name'));

            $this->assertSame(302, $this->save('new_aggregate', ['name' => $name])->status);
            $this->assertSame(302, $this->save('new_aggregate', ['name' => $other])->status);

            $taken = $this->save('new_aggregate', ['name' => $name, 'url' => 'http://localhost/taken.xml']);
            $this->assertSame(200, $taken->status);
            $this->assertStringContainsString('An aggregate with that name already exists.', $taken->body);

            $edit = '/admin/?action=edit_aggregate&id='.rawurlencode($other);
            $emptied = $this->admin()->post($edit, ['name' => '', 'url' => 'http://localhost/', 'feather' => 'text', 'author' => '1', 'status' => 'draft', 'data' => 'title: title', 'hash' => $this->hash()]);
            $this->assertSame(200, $emptied->status);
            $this->assertStringContainsString('Please enter a name for the aggregate.', $emptied->body);
            $this->assertSame([], $emptied->phpErrors());

            $renamed = $this->admin()->post($edit, ['name' => $name, 'url' => 'http://localhost/', 'feather' => 'text', 'author' => '1', 'status' => 'draft', 'data' => 'title: title', 'hash' => $this->hash()]);
            $this->assertStringContainsString('An aggregate with that name already exists.', $renamed->body);
            $this->assertSame('http://localhost/', $this->page($this->admin(), '/admin/?action=edit_aggregate&id='.rawurlencode($name))->inputValue('url'),
                              'Renaming an aggregate to a taken name replaced the other one.');

            foreach (['new_aggregate' => $this->page($this->admin(), '/admin/?action=new_aggregate'),
                      'edit_aggregate' => $this->page($this->admin(), $edit)] as $id => $page) {
                $form = self::document($page);
                $this->assertCount(1, $form->query("//form[@id='$id'][not(@enctype)]"), "$id: the form isn't there or still says it uploads files.");
                foreach ($form->query("//form[@id='$id']//label[@for]") as $label)
                    $this->assertCount(1, $form->query('//*[@id="'.$label->getAttribute('for').'"]'), "$id: a label points at no field.");
                $this->assertCount(1, $form->query("//form[@id='$id']//p[@class='buttons']/button"), $id);
            }

            $kept = $this->admin()->post('/admin/?action=destroy_aggregate', ['id' => $other, 'destroy' => 'indubitably', 'hash' => $this->hash()]);
            $this->assertSame(302, $kept->status);
            $this->assertSame([], $kept->phpErrors());
        } finally {
            $this->destroy($name);
            $this->destroy($other);
        }
    }

    public function testManageAggregatesNeedsAnAggregatePermission(): void {
        $token = bin2hex(random_bytes(4));
        $group = $this->createGroup("Chyrp test writers $token", ['view_site', 'add_post']);
        $password = bin2hex(random_bytes(8));
        $user = $this->createUser("chyrp-test-$token", "Chyrp test writers $token", true, $password);
        try {
            $response = $this->login("chyrp-test-$token", $password)->get('/admin/?action=manage_aggregates');
            $this->assertSame(403, $response->status, 'Someone who may not manage aggregates opened Manage Aggregates.');
        } finally {
            $this->deleteUser($user);
            $this->deleteGroup($group);
        }
    }

    public function testAGroupThatMayOnlyAddReachesThePageAndAdds(): void {
        $token = bin2hex(random_bytes(4));
        $existing = self::marker('aggregate');
        $added = self::marker('aggregate');
        $this->assertSame(302, $this->save('new_aggregate', ['name' => $existing])->status);
        $group = $this->createGroup("Chyrp test adders $token", ['view_site', 'add_aggregate']);
        $password = bin2hex(random_bytes(8));
        $user = $this->createUser("chyrp-test-$token", "Chyrp test adders $token", true, $password);
        try {
            $client = $this->login("chyrp-test-$token", $password);
            $manage = $this->page($client, '/admin/?action=manage_aggregates');
            $xpath = self::document($manage);
            $this->assertNotCount(0, $xpath->query('//nav//a[contains(@href, "action=manage_aggregates")]'), "The menu doesn't show Aggregates.");
            $this->assertCount(1, $xpath->query('//div[@class="list-top"]//a[contains(@class, "button")][contains(@href, "new_aggregate")]'));
            $this->assertCount(0, $xpath->query('//a[contains(@href, "edit_aggregate") or contains(@href, "delete_aggregate")] | //th[.="Controls"]'));
            $none = self::document($this->page($client, "/admin/?action=manage_aggregates&query=none-$token"));
            $this->assertSame((string) $none->query('//thead//th')->length, $none->query('//td[contains(@class, "list-empty-cell")]')->item(0)->getAttribute('colspan'));

            $fields = ['name' => $added, 'url' => 'http://localhost/', 'feather' => 'text', 'author' => (string) $user, 'status' => 'draft',
                       'data' => 'title: title', 'hash' => $this->hash($client, '/admin/?action=new_aggregate')];
            $this->assertSame(302, $client->post('/admin/?action=new_aggregate', $fields)->status);
            $this->assertStringContainsString($added, $this->page($client, '/admin/?action=manage_aggregates')->body);

            $id = rawurlencode($existing);
            foreach ([$client->get("/admin/?action=edit_aggregate&id=$id"), $client->post("/admin/?action=edit_aggregate&id=$id", $fields),
                      $client->get("/admin/?action=delete_aggregate&id=$id"),
                      $client->post('/admin/?action=destroy_aggregate', ['id' => $existing, 'destroy' => 'indubitably', 'hash' => $fields['hash']]),
                      $client->get('/admin/?action=aggregation_settings')] as $response)
                $this->assertSame(403, $response->status, $response->url);

            $this->assertStringContainsString($existing, $this->page($this->admin(), '/admin/?action=manage_aggregates')->body);
        } finally {
            $this->destroy($existing);
            $this->destroy($added);
            $this->deleteUser($user);
            $this->deleteGroup($group);
        }
    }

    public function testFunctionsThatCannotBeCalledAreShown(): void {
        $add = fn(string $name, string $data) => $this->admin()->post('/admin/?action=new_aggregate', [
            'name' => $name, 'url' => 'http://localhost/', 'feather' => 'text', 'author' => '1', 'status' => 'draft',
            'data' => $data, 'hash' => $this->hash(),
        ]);
        $names = [self::marker('aggregate'), self::marker('aggregate')];
        try {
            $this->assertSame(302, $add($names[0], "title: call:strip_tags(feed[title])\nbody: description")->status);
            $this->assertStringNotContainsString("The aggregate \"$names[0]\" uses", $this->page($this->admin(), '/admin/?action=manage_aggregates')->body);

            $this->assertSame(302, $add($names[1], "title: call:strrev(feed[title])\nbody: call:strip_tags(feed[description])")->status);
            $body = $this->page($this->admin(), '/admin/?action=manage_aggregates')->body;
            $this->assertStringContainsString("The aggregate \"$names[1]\" uses functions that can't be called: strrev.", $body);
            $this->assertStringNotContainsString("The aggregate \"$names[0]\" uses", $body);
        } finally {
            foreach ($names as $name)
                $this->admin()->post('/admin/?action=destroy_aggregate', [
                    'id' => $name, 'destroy' => 'indubitably', 'delete_posts' => '', 'hash' => $this->hash(),
                ]);
        }
    }

    public function testNamesAndAddressesStayText(): void {
        $name = self::marker('aggregate').' "R&D" <b>';
        $save = ['url' => 'http://localhost/"><i>', 'feather' => 'text', 'author' => '1', 'status' => 'draft', 'data' => 'title: title', 'hash' => $this->hash()];
        $this->assertSame(302, $this->admin()->post('/admin/?action=new_aggregate', ['name' => $name] + $save)->status);
        try {
            $body = $this->page($this->admin(), '/admin/?action=manage_aggregates')->body;
            $this->assertStringContainsString('&quot;R&amp;D&quot; &lt;b&gt;', $body);
            $this->assertStringNotContainsString('"R&D" <b>', $body);
            $this->assertStringContainsString("The source URL isn't a public web address", $body);
            $this->assertStringNotContainsString('<i>', $body);

            $body = $this->page($this->admin(), '/admin/?action=delete_aggregate&id='.rawurlencode($name))->body;
            $this->assertStringContainsString('http://localhost/&quot;&gt;&lt;i&gt;', $body);
        } finally {
            $this->admin()->post('/admin/?action=destroy_aggregate', ['id' => $name, 'destroy' => 'indubitably', 'delete_posts' => '', 'hash' => $this->hash()]);
        }
    }

    public function testAFeedThatCannotBeReadIsShown(): void {
        $name = self::marker('aggregate');
        $this->assertSame(302, $this->admin()->post('/admin/?action=new_aggregate', [
            'name' => $name, 'url' => self::baseUrl().'/?action=feed', 'feather' => 'text', 'author' => '1', 'status' => 'draft',
            'data' => 'title: title', 'hash' => $this->hash(),
        ])->status);
        try {
            $this->page($this->guest(), '/');
            $this->assertStringContainsString("The feed of the aggregate \"$name\" couldn't be read.", $this->page($this->admin(), '/admin/?action=manage_aggregates')->body);
        } finally {
            $this->admin()->post('/admin/?action=destroy_aggregate', ['id' => $name, 'destroy' => 'indubitably', 'delete_posts' => '', 'hash' => $this->hash()]);
        }
    }

    public function testUnknownAggregatesShowAnError(): void {
        foreach (['edit_aggregate', 'delete_aggregate'] as $action)
            foreach (['&id='.urlencode('<b data-marker="1">'), '&id[]=1'] as $id) {
                $response = $this->admin()->get("/admin/?action=$action$id");
                $this->assertSame([], $response->phpErrors(), "$action$id");
                $this->assertStringContainsString('Aggregate not found.', $response->body);
                $this->assertStringNotContainsString('data-marker', $response->body);
            }
    }
}
