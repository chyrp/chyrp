<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\Client;
use Chyrp\Tests\Response;
use Chyrp\Tests\TestCase;

/** The Contact module: its link, form, checks, saved messages and permission. The module is enabled for each test if it isn't. */
final class ContactTest extends TestCase {
    private const MAILPIT = 'http://localhost:8025/api/v1';

    private string $token;
    /** @var string[] */
    private array $enabled_here = [];
    /** @var string[] */
    private array $settings;

    protected function setUp(): void {
        $this->token = bin2hex(random_bytes(4));
        $this->enable('contact');

        $page = $this->page($this->admin(), '/admin/?action=contact_settings');
        foreach (['contact_email', 'contact_limit', 'contact_keep_days'] as $setting)
            $this->settings[$setting] = (string) $page->inputValue($setting);
        $this->set(['contact_limit' => '0']);
    }

    protected function tearDown(): void {
        $this->set([]);
        foreach ($this->enabled_here as $module)
            $this->admin()->get("/admin/?action=disable&module=$module&hash=".$this->hash());
    }

    private function enable(string $module): void {
        if (str_contains($this->page($this->admin(), '/admin/?action=modules')->body, "action=disable&amp;module=$module&amp;"))
            return;

        $this->assertSame(302, $this->admin()->get("/admin/?action=enable&module=$module&hash=".$this->hash())->status);
        $this->enabled_here[] = $module;
    }

    /** Enables the module in tests/modules/test_contact, which adds the forms "booking" and "second" on the page "test-booking", and "files". */
    private function testModule(): void {
        if (!str_contains($this->page($this->admin(), '/admin/?action=modules')->body, 'module=test_contact&amp;'))
            $this->markTestSkipped('Needs the module in tests/modules/test_contact, which tests/site.sh copies to the test site.');

        $this->enable('test_contact');
    }

    private function set(array $settings): void {
        $response = $this->admin()->post('/admin/?action=contact_settings', ['hash' => $this->hash()] + $settings + $this->settings);
        $this->assertSame(302, $response->status);
    }

    /** The hidden fields of the form on a page. */
    private function form(Client $client, string $path = '/?action=contact'): array {
        $page = $this->page($client, $path);
        $this->assertSame(1, substr_count($page->body, '<form class="contact"'), "There isn't one contact form at $path.");
        return ['hash' => $page->inputValue('hash'), 'time' => $page->inputValue('time'), 'form' => $page->inputValue('form'),
                'page' => html_entity_decode($page->inputValue('page'), ENT_QUOTES), 'homepage' => ''];
    }

    private function entered(string $message, string $email = 'visitor@example.test', string $name = ''): array {
        return ['contact[name]' => $name, 'contact[email]' => $email, 'contact[message]' => $message];
    }

    private function send(Client $client, array $fields, ?array $form = null): Response {
        if (!isset($form)) {
            $form = $this->form($client);
            usleep(3_100_000);
        }
        return $client->post('/?action=contact', $fields + $form);
    }

    /** The IDs of the saved messages with this text. */
    private function saved(string $text): array {
        preg_match_all('~<tr id="message_(\d+)"~', $this->page($this->admin(), '/admin/?action=manage_messages&query='.urlencode($text))->body, $m);
        return $m[1];
    }

    private function remove(array $ids): void {
        $fields = ['hash' => $this->hash(), 'destroy' => 'indubitably'];
        foreach ($ids as $index => $id)
            $fields["id[$index]"] = $id;
        $this->assertSame(302, $this->admin()->post('/admin/?action=destroy_message', $fields)->status);
    }

    public function testTheLinkAndTheForm(): void {
        $guest = $this->guest();
        $this->assertSame(1, substr_count($this->page($guest, '/')->body, 'class="contact_link"'), "The home page doesn't have one link.");

        $page = $this->page($guest, '/?action=contact');
        $this->assertStringContainsString('no-store', (string) $page->header('cache-control'));
        $this->assertStringContainsString('(optional)', $page->body);
        $this->assertStringNotContainsString('contact_problems', $page->body);

        $dialog = $this->page($guest, '/?action=contact&dialog=1')->body;
        $this->assertStringContainsString('<form class="contact"', $dialog);
        $this->assertStringNotContainsString('<html', $dialog);

        $this->assertSame(404, $guest->get('/?action=contact&form=nothing')->status);
        $this->assertSame(404, $guest->get('/?action=contact&form[]=contact')->status);
        $this->assertSame(404, $guest->get('/contact/team/')->status);
    }

    public function testAMessageIsSavedExactly(): void {
        $guest = $this->guest();
        $guest->sendHeader('Referer: '.$guest->url('/?action=archive&a=1'));
        $message = "Hello $this->token <script>alert(1)</script> &amp; \\ :name\nünï 漢字 😀";
        $response = $this->send($guest, $this->entered($message, 'visitor@example.test', "Zoë 李 😀 <b>\r\nBcc: other@example.test"));
        $this->assertSame(302, $response->status);
        $this->assertStringContainsString('Your message has been sent.', $guest->follow($response)->body);

        $ids = $this->saved($this->token);
        $this->assertCount(1, $ids);
        $list = $this->page($this->admin(), '/admin/?action=manage_messages')->body;
        $this->assertStringNotContainsString('<script>alert', $list);
        $this->assertMatchesRegularExpression('~<tr id="message_'.$ids[0].'" class="message new~', $list);

        $view = $this->page($this->admin(), "/admin/?action=view_message&id=$ids[0]")->body;
        $this->assertStringContainsString("Hello $this->token &lt;script&gt;alert(1)&lt;/script&gt; &amp;amp; \\ :name<br />\nünï 漢字 😀", $view);
        $this->assertStringContainsString('Zoë 李 😀 &lt;b&gt; Bcc: other@example.test', $view);
        $this->assertStringContainsString('href="'.htmlspecialchars($guest->url('/?action=archive&a=1')).'"', $view);
        $this->assertStringContainsString('href="mailto:visitor@example.test?subject=', $view);
        $this->assertDoesNotMatchRegularExpression('~<tr id="message_'.$ids[0].'" class="message new~',
                                                   $this->page($this->admin(), '/admin/?action=manage_messages')->body);
        $this->remove($ids);
        $this->assertSame([], $this->saved($this->token));
    }

    public function testWhatIsRefused(): void {
        $guest = $this->guest();
        $form = $this->form($guest);
        $good = $this->entered("Refused $this->token");

        $response = $this->send($guest, $good, $form);
        $this->assertSame(422, $response->status);
        $this->assertStringContainsString('That was very quick.', $response->body);
        $this->assertSame($form['time'], $response->inputValue('time'), 'A form that was sent too quickly starts waiting again.');
        usleep(3_100_000);

        [$time, $signature] = explode('-', $form['time']);
        $cases = [
            'the honeypot' => [['homepage' => 'https://example.test/'], 'has to stay empty'],
            'a wrong key' => [['hash' => 'wrong'], 'open for too long'],
            'a changed time' => [['time' => ($time - 100)."-$signature"], 'open for too long'],
            'no time' => [['time' => ''], 'open for too long'],
            'no message' => [['contact[message]' => " \n "], 'Write a message.'],
            'no address' => [['contact[email]' => ''], 'Enter your e-mail address'],
            'a wrong address' => [['contact[email]' => 'visitor'], 'such as name@example.com'],
            'two addresses' => [['contact[email]' => 'a@example.test,b@example.test'], 'such as name@example.com'],
            'a header' => [['contact[email]' => "a@example.test\r\nBcc: b@example.test"], 'such as name@example.com'],
            'a long message' => [['contact[message]' => str_repeat('ü', 10001)], 'at most 10000 characters'],
        ];
        foreach ($cases as $case => [$fields, $problem]) {
            $response = $this->send($guest, $fields + $good, $form);
            $this->assertSame(422, $response->status, "A message with $case was accepted.");
            $this->assertStringContainsString($problem, $response->body, "The wrong reason was given for $case.");
            $this->assertSame([], $response->phpErrors());
        }

        unset($form['homepage']);
        $this->assertSame(422, $this->send($guest, $good, $form)->status, 'A message without the hidden field was accepted.');

        $elsewhere = $this->guest();
        $elsewhere->sendHeader('Origin: https://example.test');
        $this->assertSame(403, $this->send($elsewhere, $good, $form + ['homepage' => ''])->status, 'A message from another site was accepted.');
        $this->assertSame([], $this->saved("Refused $this->token"));

        $response = $this->send($guest, ['contact[email]' => 'visitor'] + $this->entered('1 < 2 &amp; 3'), $form + ['homepage' => '']);
        $this->assertStringContainsString('1 &lt; 2 &amp;amp; 3</textarea>', $response->body, 'What was typed changed.');
    }

    public function testTheSendingLimit(): void {
        $guest = $this->guest();
        $form = $this->form($guest);
        usleep(3_100_000);
        $before = count($this->saved('visitor@example.test'));
        $this->set(['contact_limit' => (string) ($before + 2)]);

        for ($number = 1; $number <= 2; $number++)
            $this->assertSame(302, $this->send($guest, $this->entered("Limit $this->token"), $form)->status);

        $response = $this->send($this->guest(), $this->entered("Limit $this->token"), $form);
        $this->assertSame(422, $response->status);
        $this->assertStringContainsString('several messages in the last hour', $response->body);

        $ids = $this->saved("Limit $this->token");
        $this->assertCount(2, $ids);
        $this->remove($ids);
    }

    public function testOnlyManagersSeeMessages(): void {
        $this->assertSame(302, $this->send($this->guest(), $this->entered("Private $this->token"))->status);
        $ids = $this->saved($this->token);

        $password = bin2hex(random_bytes(8));
        $clients = ['guest' => $this->guest()];
        foreach (['writer' => ['view_site', 'add_post', 'change_settings'], 'reader' => ['view_site', 'add_post', 'manage_messages']] as $who => $permissions) {
            $this->createGroup("Chyrp test $who $this->token", $permissions);
            $this->createUser("chyrp-test-$who-$this->token", "Chyrp test $who $this->token", true, $password);
            $clients[$who] = $this->login("chyrp-test-$who-$this->token", $password);
        }

        foreach (['guest', 'writer'] as $who) {
            foreach (['manage_messages', "view_message&id=$ids[0]", "delete_message&id=$ids[0]"] as $action)
                $this->assertStringNotContainsString($this->token, strstr($clients[$who]->get("/admin/?action=$action")->body, '<div id="content"') ?: '', "A $who sees $action.");
        }
        $fields = ['id[0]' => $ids[0], 'destroy' => 'indubitably'];
        $this->assertSame(403, $clients['writer']->post('/admin/?action=destroy_message', $fields + ['hash' => $this->hash($clients['writer'])])->status);

        $reader = $clients['reader'];
        $this->assertStringContainsString("Private $this->token", $this->page($reader, '/admin/?action=manage_messages')->body);
        $this->assertSame(403, $reader->get('/admin/?action=contact_settings')->status);
        $this->assertSame(403, $reader->post('/admin/?action=destroy_message', $fields)->status, 'Deleting worked without the security key.');
        $reader->get("/admin/?action=destroy_message&id=$ids[0]&destroy=indubitably");
        $this->assertSame($ids, $this->saved($this->token), 'A GET deleted the message.');

        $confirm = $this->page($reader, "/admin/?action=delete_message&id[]=$ids[0]")->body;
        $this->assertStringContainsString("Private $this->token", $confirm);
        $this->assertSame(302, $reader->post('/admin/?action=destroy_message', $fields + ['hash' => $this->hash($reader)])->status);
        $this->assertSame([], $this->saved($this->token));
    }

    public function testASitesOwnContactPage(): void {
        $guest = $this->guest();
        $title = self::marker('own contact');
        $fields = ['hash' => $this->hash(), 'title' => $title, 'body' => "Our address: $this->token.", 'parent_id' => '0',
                   'show_in_list' => 'on', 'slug' => 'contact'];
        $this->assertSame(302, $this->admin()->post('/admin/?action=add_page', $fields + ['public' => 'on'])->status);
        $page = $this->findId('page', $title);
        try {
            foreach (['/contact/', '/?action=contact', '/?action=page&url=contact'] as $path) {
                $body = $this->page($guest, $path)->body;
                $this->assertStringContainsString("Our address: $this->token.", $body, "The site's page isn't at $path.");
                $this->assertSame(1, substr_count($body, '<form class="contact"'), "The form isn't below the site's page at $path.");
                $this->assertLessThan(strpos($body, '<form class="contact"'), strpos($body, $this->token));
            }
            $response = $this->send($guest, $this->entered(''), $this->form($guest));
            $this->assertStringContainsString("Our address: $this->token.", $response->body);

            $child = self::marker('contact team');
            $this->assertSame(302, $this->admin()->post('/admin/?action=add_page', ['title' => $child, 'body' => "Team $this->token.", 'parent_id' => (string) $page,
                                                                                   'slug' => "team-$this->token", 'public' => 'on'] + $fields)->status);
            $body = $this->page($guest, "/contact/team-$this->token/")->body;
            $this->deletePage($this->findId('page', $child));
            $this->assertStringContainsString("Team $this->token.", $body, 'A page below the contact page is gone.');
            $this->assertStringNotContainsString('<form class="contact"', $body);

            $this->assertSame(302, $this->admin()->post('/admin/?action=update_page', $fields + ['id' => (string) $page])->status);
            $restore = $this->changeGuests([], ['view_page']);
            try {
                foreach (['/contact/', '/?action=contact'] as $path) {
                    $body = $this->page($guest, $path)->body;
                    $this->assertStringContainsString('<form class="contact"', $body);
                    $this->assertStringNotContainsString($this->token, $body, "A private page is shown at $path.");
                    $this->assertStringNotContainsString(self::token($title), $body, "A private page's title is shown at $path.");
                }
            } finally {
                $restore();
            }
        } finally {
            $this->deletePage($page);
        }

        $parent = $this->createPage(self::marker('contact parent'), 'Parent.');
        $this->assertSame(302, $this->admin()->post('/admin/?action=add_page', ['parent_id' => (string) $parent, 'public' => 'on'] + $fields)->status);
        $page = $this->findId('page', $title);
        foreach (['/contact/', '/?action=page&url=contact'] as $path) {
            $body = $this->page($guest, $path)->body;
            $this->assertStringContainsString("Our address: $this->token.", $body);
            $this->assertStringContainsString('<form class="contact"', $body);
        }
        $this->deletePage($page);
        $this->deletePage($parent);

        foreach (['/contact/', '/?action=contact'] as $path)
            $this->assertStringContainsString('<h1>Contact</h1>', $this->page($guest, $path)->body);

        $title = self::marker('contact us');
        $fields = ['title' => $title, 'slug' => "contact-us-$this->token", 'public' => 'on'] + $fields;
        $this->assertSame(302, $this->admin()->post('/admin/?action=add_page', $fields)->status);
        $page = $this->findId('page', $title);
        $body = $this->page($guest, "/?action=page&url=contact-us-$this->token")->body;
        $this->deletePage($page);
        $this->assertStringContainsString("Our address: $this->token.", $body);
        $this->assertStringNotContainsString('<form class="contact"', $body);
    }

    public function testAPostKeepsItsAddress(): void {
        $routes = $this->page($this->admin(), '/admin/?action=route_settings');
        $before = ['post_url' => html_entity_decode($routes->inputValue('post_url'), ENT_QUOTES)];
        if (preg_match('~id="clean_urls" checked~', $routes->body))
            $before['clean_urls'] = 'on';

        $save = fn(array $fields) => $this->assertSame(302, $this->admin()->post('/admin/?action=route_settings', $fields + ['hash' => $this->hash()])->status);
        $guest = $this->guest();
        $link = function() use ($guest): string {
            preg_match('~class="contact_link" href="([^"]*)"~', $this->page($guest, '/')->body, $m);
            return $m[1] ?? '';
        };
        $save(['clean_urls' => 'on', 'post_url' => '(url)/']);
        try {
            $this->assertSame($guest->url('/contact/'), $link());
            $this->form($guest, '/contact/');

            $post = $this->createPost(self::marker('post at contact'), "Post $this->token.", 'public', ['slug' => 'contact']);
            $this->assertSame($guest->url('/?action=contact'), $link());
            $body = $this->page($guest, '/contact/')->body;
            $this->assertStringContainsString("Post $this->token.", $body);
            $this->assertStringNotContainsString('<form class="contact"', $body, "The form took the post's address.");
            $this->form($guest, '/?action=contact');
            $this->deletePost($post);
            $this->assertSame($guest->url('/contact/'), $link());
        } finally {
            $save($before);
        }
    }

    public function testStoredPages(): void {
        $this->enable('cacher');
        $visitor = $this->guest();
        $stamps = [];
        for ($visit = 1; $visit <= 4; $visit++) {
            $home = $this->page($visitor, '/')->body;
            $stamps[] = $this->form($visitor)['time'];
            $this->form($visitor, '/?action=contact&dialog=1');
            usleep(1_050_000);
        }
        $this->assertStringContainsString('data-contact=', $home);
        $this->assertStringNotContainsString('<form class="contact"', $home);
        $this->assertCount(4, array_unique($stamps), 'The form was stored.');

        $this->assertSame(302, $this->send($visitor, $this->entered("Cached $this->token"))->status);
        $ids = $this->saved($this->token);
        $this->assertCount(1, $ids);
        $this->remove($ids);
    }

    public function testAPageStoredBeforeTheModuleWasEnabled(): void {
        $this->enable('cacher');
        $this->assertSame(302, $this->admin()->get('/admin/?action=disable&module=contact&hash='.$this->hash())->status);
        $guest = $this->guest();
        $title = self::marker('stored contact');
        $fields = ['hash' => $this->hash(), 'title' => $title, 'body' => "Stored $this->token.", 'parent_id' => '0', 'public' => 'on', 'slug' => 'contact'];
        $this->assertSame(302, $this->admin()->post('/admin/?action=add_page', $fields)->status);
        try {
            for ($visit = 1; $visit <= 3; $visit++)
                $this->assertStringNotContainsString('<form class="contact"', $this->page($guest, '/contact/')->body);

            $this->assertSame(302, $this->admin()->get('/admin/?action=enable&module=contact&hash='.$this->hash())->status);
            for ($visit = 1; $visit <= 2; $visit++)
                $this->form($guest, '/contact/');
        } finally {
            $this->deletePage($this->findId('page', $title));
        }
    }

    public function testDeletingAUser(): void {
        $password = bin2hex(random_bytes(8));
        $this->createGroup("Chyrp test group $this->token", ['view_site']);
        foreach (['keep', 'delete'] as $choice) {
            $user = $this->createUser("chyrp-test-$choice-$this->token", "Chyrp test group $this->token", true, $password);
            $client = $this->login("chyrp-test-$choice-$this->token", $password);
            $this->assertStringContainsString("value=\"chyrp-test-$choice-$this->token@example.test\"", $this->page($client, '/?action=contact')->body);
            $this->assertSame(302, $this->send($client, $this->entered("User $choice $this->token"))->status);
            $ids = $this->saved("User $choice $this->token");
            $this->assertStringContainsString("chyrp-test-$choice-$this->token</dd>", $this->page($this->admin(), "/admin/?action=view_message&id=$ids[0]")->body);

            $this->assertStringContainsString('name="contact_messages" value="delete"', $this->page($this->admin(), "/admin/?action=delete_user&id=$user")->body);
            $response = $this->admin()->post('/admin/?action=destroy_user', ['id' => (string) $user, 'hash' => $this->hash(), 'destroy' => 'indubitably',
                                                                           'contact_messages' => $choice]);
            $this->assertSame(302, $response->status);
            $this->assertSame(($choice == 'keep') ? $ids : [], $this->saved("User $choice $this->token"));
        }

        $this->assertStringNotContainsString('Logged in as', $this->page($this->admin(), '/admin/?action=view_message&id='.$this->saved("User keep $this->token")[0])->body);
        $this->remove($this->saved("User keep $this->token"));
    }

    public function testADateField(): void {
        $this->testModule();
        preg_match('~id="timezone">.*?<option value="([^"]+)" selected~s', $this->page($this->admin(), '/admin/?action=general_settings')->body, $zone);
        $this->assertNotEmpty($zone, 'General Settings shows no time zone.');
        $now = new \DateTimeImmutable('now', new \DateTimeZone(html_entity_decode($zone[1])));
        $today = $now->format('Y-m-d');

        $guest = $this->guest();
        foreach (['/?action=contact&form=booking', '/?action=contact&form=booking&dialog=1'] as $path)
            $this->assertStringContainsString('<input type="date" name="contact[day]" value="" id="contact_day" min="'.$today.'" aria-required="true" />',
                                              $this->page($guest, $path)->body, "$path has no date field.");
        $this->assertDoesNotMatchRegularExpression('~type="date"| min=~', $this->page($guest, '/?action=contact')->body);

        $form = $this->form($guest, '/?action=contact&form=booking');
        usleep(3_100_000);
        $good = $this->entered("Booked $this->token");
        $cases = ['2027-02-30' => 'Enter a date such as 2027-03-31.', '31.03.2027' => 'Enter a date such as 2027-03-31.',
                  'next Friday' => 'Enter a date such as 2027-03-31.', '' => 'Enter a date such as 2027-03-31.',
                  $now->modify('-1 day')->format('Y-m-d') => 'Choose today or a later date.'];
        foreach ($cases as $day => $problem) {
            $response = $this->send($guest, ['contact[day]' => (string) $day] + $good, $form);
            $this->assertSame(422, $response->status, "\"$day\" was accepted.");
            $this->assertStringContainsString('<p class="contact_error" id="contact_day_error">'.$problem.'</p>', $response->body);
        }

        $this->assertSame(302, $this->send($guest, ['contact[day]' => $today] + $good, $form)->status);
        $ids = $this->saved($this->token);
        $this->assertCount(1, $ids);
        $this->assertMatchesRegularExpression('~<dt>Day</dt>\s*<dd>'.$now->format('j F Y').'</dd>~', $this->page($this->admin(), "/admin/?action=view_message&id=$ids[0]")->body);
        $this->remove($ids);
    }

    /** Switches clean URLs on or off, and returns a function that switches them back. */
    private function cleanUrls(bool $on): \Closure {
        $routes = $this->page($this->admin(), '/admin/?action=route_settings');
        $before = ['post_url' => html_entity_decode($routes->inputValue('post_url'), ENT_QUOTES)];
        if (preg_match('~id="clean_urls" checked~', $routes->body))
            $before['clean_urls'] = 'on';

        $save = fn(array $fields) => $this->assertSame(302, $this->admin()->post('/admin/?action=route_settings', $fields + ['hash' => $this->hash()])->status);
        $save(($on ? ['clean_urls' => 'on'] : []) + ['post_url' => '(url)/']);
        return fn() => $save($before);
    }

    public function testAFormOnAPage(): void {
        $this->testModule();
        $guest = $this->guest();
        $links = function(): array {
            preg_match('~<p class="test_contact_links">(.*?)</p>~s', $this->page($this->guest(), '/')->body, $box);
            preg_match_all('~class="contact_link" href="([^"]*)"~', $box[1] ?? '', $hrefs);
            return array_map(fn($href) => html_entity_decode($href, ENT_QUOTES), $hrefs[1]);
        };
        $own = fn(string $form, string $title) => $this->assertStringContainsString("<h1>$title</h1>", $this->page($guest, "/?action=contact&form=$form")->body);
        $this->assertSame([$guest->url('/?action=contact&form=booking'), $guest->url('/?action=contact&form=second')], $links());
        $own('booking', 'Book a Table');

        $parent = self::marker('booking parent');
        $fields = ['hash' => $this->hash(), 'body' => "Parent $this->token.", 'parent_id' => '0', 'public' => 'on', 'show_in_list' => 'on'];
        $this->assertSame(302, $this->admin()->post('/admin/?action=add_page', ['title' => $parent, 'slug' => "test-parent-$this->token"] + $fields)->status);
        $parent = $this->findId('page', $parent);
        $title = self::marker('booking');
        $fields = ['title' => $title, 'body' => "Directions $this->token.", 'slug' => 'test-booking'] + $fields;
        $this->assertSame(302, $this->admin()->post('/admin/?action=add_page', $fields)->status);
        $page = $this->findId('page', $title);
        $restore = null;
        try {
            $paths = ['clean' => ['/test-booking/', "/test-parent-$this->token/test-booking/"],
                      'dirty' => ['/?action=page&url=test-booking', '/?action=page&url=test-booking']];
            foreach ($paths as $urls => [$top, $below]) {
                $restore = $this->cleanUrls($urls == 'clean');
                foreach (['0' => $top, (string) $parent => $below] as $above => $path) {
                    $this->assertSame(302, $this->admin()->post('/admin/?action=update_page', ['id' => (string) $page, 'parent_id' => $above] + $fields)->status);
                    $this->assertSame([$guest->url($path), $guest->url('/?action=contact&form=second')], $links(), "The links are wrong with $urls URLs.");
                    foreach ([$path, '/?action=contact&form=booking'] as $address) {
                        $body = $this->page($guest, $address)->body;
                        $this->assertStringContainsString("Directions $this->token.", $body, "The page isn't at $address with $urls URLs.");
                        $this->assertSame(1, substr_count($body, '<form class="contact"'), "The page at $address doesn't show one form with $urls URLs.");
                        $this->assertStringContainsString('<input type="hidden" name="form" value="booking" />', $body);
                        $this->assertLessThan(strpos($body, '<form class="contact"'), strpos($body, "Directions $this->token."));
                    }
                }
                $restore();
                $restore = null;
            }
            $dialog = $this->page($guest, '/?action=contact&form=booking&dialog=1')->body;
            $this->assertStringContainsString('<input type="hidden" name="form" value="booking" />', $dialog);
            $this->assertStringNotContainsString($this->token, $dialog);
            $own('second', 'Second Booking');

            $form = $this->form($guest, '/?action=page&url=test-booking');
            usleep(3_100_000);
            $good = ['contact[day]' => '2099-12-31'] + $this->entered("Page $this->token");
            $response = $this->send($guest, ['contact[day]' => ''] + $good, $form);
            $this->assertSame(422, $response->status);
            $this->assertStringContainsString("Directions $this->token.", $response->body);
            $this->assertStringContainsString('contact_day_error', $response->body);

            $thanks = 'We&#039;ll confirm your table &lt;b&gt;by e-mail&lt;/b&gt; &amp; soon.';
            $response = $this->send($guest, $good, $form);
            $this->assertSame(302, $response->status);
            $this->assertSame($links()[0], $response->header('location'));
            $body = $guest->follow($response)->body;
            $this->assertStringContainsString(str_replace('&#039;', "'", $thanks), $body);
            $this->assertStringNotContainsString('Your message has been sent.', $body);
            $this->assertStringContainsString("Directions $this->token.", $body);

            $response = $this->send($guest, $good + ['dialog' => '1'], $form);
            $this->assertSame(200, $response->status);
            $this->assertStringContainsString('<p role="status" tabindex="-1">'.$thanks.'</p>', $response->body);
            $this->assertCount(2, $this->saved("Page $this->token"));
            $this->remove($this->saved("Page $this->token"));

            $this->enable('cacher');
            $stamps = [];
            for ($visit = 1; $visit <= 3; $visit++) {
                $stamps[] = $this->form($guest, '/?action=page&url=test-booking')['time'];
                usleep(1_050_000);
            }
            $this->assertCount(3, array_unique($stamps), 'The page with the form was stored.');

            unset($fields['public']);
            $this->assertSame(302, $this->admin()->post('/admin/?action=update_page', ['id' => (string) $page, 'parent_id' => '0'] + $fields)->status);
            $restore = $this->changeGuests([], ['view_page']);
            $this->assertSame([$guest->url('/?action=contact&form=booking'), $guest->url('/?action=contact&form=second')], $links());
            $body = $this->page($guest, '/?action=contact&form=booking')->body;
            $this->assertStringContainsString('<h1>Book a Table</h1>', $body);
            $this->assertStringNotContainsString("Directions $this->token.", $body);
            $this->assertStringNotContainsString(self::token($title), $body);
            $this->assertStringNotContainsString('test-booking', $body);
            $this->assertStringContainsString("Directions $this->token.", $this->page($this->admin(), '/?action=contact&form=booking')->body);
            $restore();
            $restore = null;
        } finally {
            if (isset($restore))
                $restore();
            $this->deletePage($page);
            $this->deletePage($parent);
        }
        $own('booking', 'Book a Table');
    }

    /** What the test module recorded about the files of a message: "field name size sha1" lines. */
    private function recorded(string $id): string {
        preg_match('~<pre class="test_contact_files">(.*?)</pre>~s', $this->page($this->admin(), "/admin/?action=view_message&id=$id")->body, $record);
        return html_entity_decode($record[1] ?? '', ENT_QUOTES);
    }

    public function testFileFields(): void {
        $this->testModule();
        $guest = $this->guest();
        $file = fn(string $name, string $content = 'Some bytes.') => new \CURLStringFile($content, $name, 'application/octet-stream');

        $builtin = $this->page($guest, '/?action=contact')->body;
        $this->assertStringContainsString('<form class="contact" action="'.$guest->url('/?action=contact').'" method="post" accept-charset="utf-8"', $builtin);
        $this->assertStringNotContainsString('type="file"', $builtin);
        $body = $this->page($guest, '/?action=contact&form=files')->body;
        $action = htmlspecialchars($guest->url('/?action=contact&form=files'));
        $this->assertStringContainsString('<form class="contact" action="'.$action.'" method="post" enctype="multipart/form-data" accept-charset="utf-8"', $body);
        $this->assertStringContainsString('<input type="file" name="contact[photo]" id="contact_photo" accept=".jpg,.png" aria-describedby="contact_photo_hint" aria-required="true" />', $body);
        $this->assertStringContainsString('<p class="contact_hint" id="contact_photo_hint">Allowed types: jpg, png. At most 1 MB.</p>', $body);
        $this->assertStringContainsString('<input type="file" name="contact[notes]" id="contact_notes" accept=".txt" aria-describedby="contact_notes_hint" />', $body);
        $this->assertStringContainsString('action="'.htmlspecialchars($guest->url('/?action=contact&form=files&dialog=1')).'"', $this->page($guest, '/?action=contact&form=files&dialog=1')->body);

        $form = $this->form($guest, '/?action=contact&form=files');
        usleep(3_100_000);
        $text = $this->entered("File $this->token");
        $good = ['contact[photo]' => $file('photo.jpg')] + $text;
        $upload = ini_parse_quantity((string) ini_get('upload_max_filesize'));
        $post = ini_parse_quantity((string) ini_get('post_max_size'));
        $cases = ['no file' => [['contact[photo]' => ''], 'photo', 'Choose a file.'],
                  'a type that is not allowed' => [['contact[photo]' => $file('photo.gif')], 'photo', 'Choose a file of one of these types: jpg, png.'],
                  'x.php.jpg' => [['contact[photo]' => $file('x.php.jpg')], 'photo', 'Files with &quot;.php&quot; in their name aren&#039;t accepted. Rename the file and choose it again.'],
                  'a file larger than the field accepts' => [['contact[photo]' => $file('photo.jpg', str_repeat('a', 1048577))], 'photo', 'This file is too large. Choose one of at most 1 MB.'],
                  'two files for one field' => [['contact[photo][0]' => $file('a.jpg'), 'contact[photo][1]' => $file('b.jpg')], 'photo', 'The file couldn&#039;t be uploaded. Please choose it again.'],
                  'a text for a file field' => [['contact[photo]' => 'photo.jpg'], 'photo', 'Choose a file.']];
        if ($upload > 0 and ($post <= 0 or $upload + 65536 < $post))
            $cases['a file larger than PHP accepts'] = [['contact[photo]' => $file('photo.jpg'), 'contact[notes]' => $file('notes.txt', str_repeat('a', $upload + 1))], 'notes',
                                                         'This file is too large. Choose one of at most '.rtrim(rtrim(number_format($upload / 1048576, 2, '.', ''), '0'), '.').' MB.'];
        foreach ($cases as $case => [$fields, $field, $problem]) {
            $response = $this->send($guest, $fields + $text, $form);
            $this->assertSame(422, $response->status, "A message with $case was accepted.");
            $this->assertStringContainsString('<p class="contact_error" id="contact_'.$field.'_error">'.$problem.'</p>', $response->body, "The wrong reason was given for $case.");
            $this->assertSame([], $response->phpErrors());
        }

        $response = $this->send($guest, ['contact[email]' => 'visitor', 'contact[photo]' => $file('Zoë <b>.jpg')] + $good, $form);
        $this->assertSame(422, $response->status);
        $this->assertStringContainsString('<p class="contact_again" id="contact_photo_again">Please choose Zoë &lt;b&gt;.jpg again. Browsers can&#039;t keep a file when the form comes back.</p>', $response->body);
        $this->assertStringContainsString('aria-describedby="contact_photo_hint contact_photo_again"', $response->body);

        [$time, $signature] = explode('-', $form['time']);
        foreach (['a wrong key' => ['hash' => 'wrong'], 'the honeypot' => ['homepage' => 'x'], 'a changed time' => ['time' => ($time - 100)."-$signature"]] as $case => $fields)
            $this->assertSame(422, $this->send($guest, $fields + $good, $form)->status, "A message with a file and $case was accepted.");
        $this->assertSame([], $this->saved("File $this->token"));

        $content = random_bytes(2000);
        $response = $this->send($guest, ['contact[photo]' => $file("../Zoë 李\t\u{202E}x <b>.php.JPG.png", $content)] + $good, $form);
        $this->assertSame(422, $response->status, 'A name with .php was accepted.');
        $response = $this->send($guest, ['contact[photo]' => $file("../Zoë 李\t\u{202E}x <b>.JPG", $content), 'contact[notes]' => $file('notes.txt', 'Notes.')] + $good, $form);
        $this->assertSame(302, $response->status);
        $ids = $this->saved("File $this->token");
        $this->assertCount(1, $ids);
        $this->assertSame('photo Zoë 李 x <b>.JPG 2000 '.sha1($content)."\nnotes notes.txt 6 ".sha1('Notes.'), $this->recorded($ids[0]));
        $this->assertMatchesRegularExpression('~<dt>Photo</dt>\s*<dd>Zoë 李 x &lt;b&gt;.JPG</dd>~', $this->page($this->admin(), "/admin/?action=view_message&id=$ids[0]")->body);

        $response = $guest->post('/?action=contact&form=files&dialog=1', ['dialog' => '1'] + $good + $form);
        $this->assertSame(200, $response->status);
        $this->assertStringContainsString('<p role="status" tabindex="-1">Thank you. Your message has been sent.</p>', $response->body);
        $ids = $this->saved("File $this->token");
        $this->assertCount(2, $ids);
        $this->assertSame('photo photo.jpg 11 '.sha1('Some bytes.'), $this->recorded($ids[0]));

        $this->set(['contact_limit' => (string) count($this->saved(''))]);
        $response = $this->send($guest, $good, $form);
        $this->assertSame(422, $response->status);
        $this->assertStringContainsString('several messages in the last hour', $response->body);
        $this->set(['contact_limit' => '0']);
        $this->assertCount(2, $this->saved("File $this->token"));

        # PHP's own server answers such a request with 413 itself, before Chyrp sees it; other servers hand it over without its fields.
        if ($post > 0 and $post < 64 * 1048576) {
            $too = 'The file is too large: the form and its files can be at most '.rtrim(rtrim(number_format($post / 1048576, 2, '.', ''), '0'), '.').' MB together.';
            foreach (['/?action=contact&form=files', '/?action=contact&form=files&dialog=1'] as $path) {
                $response = $guest->post($path, ['contact[photo]' => $file('photo.jpg', str_repeat('a', $post + 1024))] + $good + $form);
                if ($response->status == 413)
                    continue;

                $this->assertStringContainsString($too, $response->body, "A request larger than PHP accepts wasn't recognised at $path.");
                $this->assertStringNotContainsString('open for too long', $response->body);
                $this->assertSame(str_contains($path, 'dialog'), !str_contains($response->body, '<html'));
            }
        }
        $this->assertCount(2, $this->saved("File $this->token"));

        $response = $this->send($guest, ['contact[photo]' => $file('photo.jpg')] + $this->entered("Builtin $this->token"));
        $this->assertSame(302, $response->status, 'A file sent to a form without file fields was refused.');
        $builtin = $this->saved("Builtin $this->token");
        $this->assertSame('', $this->recorded($builtin[0]));

        $this->remove(array_merge($this->saved("File $this->token"), $builtin));
    }

    public function testOtherModulesAddToTheMessages(): void {
        $this->assertSame(302, $this->send($this->guest(), $this->entered("Hooks $this->token"))->status);
        $id = $this->saved($this->token)[0];
        $list = fn(string $query) => $this->page($this->admin(), '/admin/?action=manage_messages&query='.urlencode($query))->body;
        $view = fn() => $this->page($this->admin(), "/admin/?action=view_message&id=$id")->body;
        $none = "No message $this->token";

        $this->assertMatchesRegularExpression('~<th>Sent</th>\s*<th>Controls</th>~', $list($this->token));
        $this->assertMatchesRegularExpression('~</time></td>\s*<td class="controls">~', $list($this->token));
        $this->assertStringContainsString('<td colspan="5" class="center">', $list($none));
        $this->assertMatchesRegularExpression('~<p class="message_text">.*?</p>\s*<p class="buttons">~s', $view());

        $this->testModule();
        $this->assertMatchesRegularExpression('~<th>Sent</th>\s*<th>Form</th><th colspan="2">Test</th>\s*<th>Controls</th>~', $list($this->token));
        $this->assertMatchesRegularExpression('~<tr id="message_'.$id.'".*?</time></td>\s*<td class="test_contact_form">contact</td><td colspan="2">'.$id.'</td>\s*<td class="controls">~s',
                                              $list($this->token));
        $this->assertSame(substr_count($list(''), '<tr id="message_'), substr_count($list(''), '<td class="test_contact_form">'), 'A row has no added column.');
        $this->assertStringContainsString('<td colspan="8" class="center">', $list($none));
        $this->assertMatchesRegularExpression('~<p class="message_text">Hooks '.$this->token.'</p>\s*<p class="test_contact_end">contact '.$id.'</p>\s*<p class="buttons">~',
                                              $view());
        $this->remove([$id]);
    }

    public function testSwitchingOffKeepsWhatIsKept(): void {
        $groups = ['settings' => $this->createGroup("Chyrp test settings $this->token", ['view_site', 'change_settings']),
                   'reader' => $this->createGroup("Chyrp test reader $this->token", ['view_site', 'manage_messages'])];
        $can = function() use ($groups): array {
            $can = [];
            foreach ($groups as $who => $id)
                $can[$who] = (bool) preg_match('~name="permissions\[manage_messages\]"[^>]* checked="checked"~', $this->page($this->admin(), "/admin/?action=edit_group&id=$id")->body);
            return $can;
        };
        $settings = function(): array {
            $page = $this->page($this->admin(), '/admin/?action=contact_settings');
            return array_map(fn($setting) => (string) $page->inputValue($setting), ['contact_email', 'contact_limit', 'contact_keep_days']);
        };
        $ajax = fn(string $action, array $fields = []) => $this->assertSame(200, $this->admin()->post('/includes/ajax.php', ['action' => $action, 'extension' => 'contact',
                                                                                                                              'hash' => $this->hash()] + $fields)->status);

        $this->assertSame(302, $this->send($this->guest(), $this->entered("Kept $this->token"))->status);
        $ids = $this->saved($this->token);
        $this->set(['contact_email' => "owner-$this->token@example.test", 'contact_limit' => '1', 'contact_keep_days' => '0']);
        $this->assertSame(['settings' => false, 'reader' => true], $can());

        $toggles = ['without JavaScript' => function() {
                        $this->assertSame(302, $this->admin()->get('/admin/?action=disable&module=contact&hash='.$this->hash())->status);
                        $this->assertSame(302, $this->admin()->get('/admin/?action=enable&module=contact&hash='.$this->hash())->status);
                    },
                    'with JavaScript' => function() use ($ajax) {
                        $ajax('disable_module', ['confirm' => '0']);
                        $ajax('enable_module');
                    }];
        foreach ($toggles as $how => $toggle) {
            $toggle();
            $this->assertSame(["owner-$this->token@example.test", '1', '0'], $settings(), "Switching off $how changed the settings.");
            $this->assertSame(['settings' => false, 'reader' => true], $can(), "Switching off $how changed who manages messages.");
            $this->assertSame($ids, $this->saved($this->token));
        }

        $ajax('disable_module', ['confirm' => '1']);
        $ajax('enable_module');
        $this->assertSame(['', '5', '180'], $settings());
        $this->assertSame(['settings' => true, 'reader' => false], $can());
        $this->assertSame([], $this->saved($this->token));
    }

    public function testTheEmail(): void {
        $mail = fn(string $path) => json_decode((string) @file_get_contents(self::MAILPIT.$path, false, stream_context_create(['http' => ['timeout' => 3]])), true);
        if (!$mail('/info'))
            $this->markTestSkipped('Needs Mailpit at '.self::MAILPIT.'.');

        $this->set(['contact_limit' => '0', 'contact_email' => "owner-$this->token@example.test"]);
        $this->assertSame(302, $this->send($this->guest(), $this->entered("Mailed $this->token\r\nBcc: no@example.test", "visitor-$this->token@example.test", "Zoë\r\nCc: no@example.test"))->status);
        $this->remove($this->saved($this->token));

        $found = $mail('/search?query='.urlencode('"Mailed '.$this->token.'"'))['messages'] ?? [];
        $this->assertCount(1, $found);
        $this->assertSame(["owner-$this->token@example.test"], array_column($found[0]['To'], 'Address'));
        $this->assertSame(["visitor-$this->token@example.test"], array_column($found[0]['ReplyTo'], 'Address'));
        $this->assertNotSame("visitor-$this->token@example.test", $found[0]['From']['Address']);
        $this->assertSame([], array_merge($found[0]['Cc'] ?? [], $found[0]['Bcc'] ?? []));
        $this->assertStringContainsString('Zoë Cc: no@example.test', $mail('/message/'.$found[0]['ID'])['Text']);
    }
}
