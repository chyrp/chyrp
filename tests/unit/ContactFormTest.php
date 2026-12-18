<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** The Contact module's forms, mails and stored messages. Each test runs in its own process with its own stand-ins (contact_stubs.php). */
#[RunTestsInSeparateProcesses]
#[RequiresPhpExtension('pdo_sqlite')]
final class ContactFormTest extends UnitTestCase {
    protected function setUp(): void {
        $level = error_reporting(E_ALL & ~E_DEPRECATED);
        self::load('class/Model.php');
        require_once __DIR__.'/../src/contact_stubs.php';
        self::load('class/SQL.php');
        require_once self::ROOT.'/modules/contact/contact.php';
        error_reporting($level);

        \SQL::current()->connect();
        \SQL::current()->query('CREATE TABLE permissions (id VARCHAR(100), name VARCHAR(100), group_id INTEGER)');
        foreach ([[1, 'change_settings'], [2, 'view_site']] as [$group, $permission])
            \SQL::current()->insert('permissions', ['id' => $permission, 'name' => $permission, 'group_id' => $group]);
        \Contact::__install();
        (new \Contact)->__init();

        \Config::current()->name = 'Küste &amp; Meer';
        \Config::current()->email = 'site@example.test';
        \Config::current()->enable_recaptcha = false;
        $this->filter('send_mail', fn() => 'contact_test_mail');
        $_SERVER['REMOTE_ADDR'] = '192.0.2.7';
    }

    private function filter(string $name, \Closure $filter): void {
        \Trigger::current()->filters[$name] = $filter;
    }

    /** @return array{0: bool, 1: \ContactForm} */
    private function read(array $entered, string $name = 'contact', array $post = []): array {
        $form = \ContactForm::get($name);
        $entered += ['name' => 'Ada', 'email' => 'ada@example.test', 'message' => 'Hello'];
        return [$form->read($post + ['contact' => $entered, 'time' => $form->stamp(time() - 10), 'homepage' => '', 'hash' => 'key']), $form];
    }

    private static function rows(): array {
        return \SQL::current()->select('contact_messages', '*', null, 'id ASC')->fetchAll(\PDO::FETCH_ASSOC);
    }

    public static function addresses(): array {
        return [['ada@example.test', true], ['ada+tag@example.test', true], ['', false], ['ada', false], ["ada@example.test\n", false],
                ["ada@example.test\r\nBcc: x@example.test", false], ['"a b"@example.test', false], ['"a,x@example.test,"@example.test', false],
                ['Ada <ada@example.test>', false], ['a@example.test, b@example.test', false], [['ada@example.test'], false]];
    }

    #[DataProvider('addresses')]
    public function testAddress(mixed $address, bool $valid): void {
        $this->assertSame($valid, \ContactForm::address($address));
    }

    public function testText(): void {
        $this->assertSame('a b c', \ContactForm::text(" a\r\nb\t\0c "));
        $this->assertSame("a\nb\n\tc", \ContactForm::text("a\r\nb\r\tc\x08", true));
        $this->assertTrue(mb_check_encoding(\ContactForm::text("a\xFFb"), 'UTF-8'));
        $this->assertSame('', \ContactForm::text(['a']));
        $this->assertSame('gpj.exe', \ContactForm::text("\u{202E}gpj.exe"));
    }

    public function testOnlyThisSitesPagesAreNoted(): void {
        $this->assertSame('https://example.test/blog/?a=1', \ContactForm::local('https://example.test/blog/?a=1#top'));
        $this->assertSame('https://example.test/chyrp/x', \ContactForm::local('https://example.test/chyrp/x'));
        $this->assertSame('https://example.test/blog/?action=x&b=2', \ContactForm::local('https://example.test/blog/?action=x&token=abc&b=2&hash=def'));
        $this->assertSame('https://example.test/blog/', \ContactForm::local('https://example.test/blog/?token=abc'));
        foreach (['https://example.test/blogger', 'https://example.org/blog/', 'javascript:alert(1)', '/blog/', '', ['x'],
                  'https://example.test/blog/'.str_repeat('a', 2000)] as $address)
            $this->assertSame('', \ContactForm::local($address));
    }

    public function testTheSignedTime(): void {
        $form = \ContactForm::get('contact');
        $this->assertSame(60, $form->age($form->stamp(time() - 60)));
        foreach ([$form->stamp(time() + 60), $form->stamp(time() - 86500), time().'-', time().'-0', '', null, ['x']] as $stamp)
            $this->assertNull($form->age($stamp));

        $this->filter('contact_forms', fn($forms) => $forms + ['quote' => ['title' => 'Quote']]);
        $this->assertNull(\ContactForm::get('quote')->age($form->stamp(time() - 60)), "One form's time was accepted for another form.");
        $this->assertStringNotContainsString('key', \ContactForm::$key);
    }

    public function testAMessageIsSavedAndMailed(): void {
        [$good, $form] = $this->read(['name' => "Zoë\r\nBcc: x@example.test", 'message' => ":name\r\n<b>&amp;</b>"], 'contact', ['page' => 'https://example.test/blog/a']);
        $this->assertTrue($good);
        $form->send();

        $row = self::rows()[0];
        $this->assertSame(['contact', 'Zoë Bcc: x@example.test', 'ada@example.test', ":name\n<b>&amp;</b>", '[]', 'https://example.test/blog/a', 1, 0],
                          [$row['form'], $row['name'], $row['email'], $row['message'], $row['fields'], $row['page'], (int) $row['emailed'], (int) $row['seen']]);
        $this->assertStringNotContainsString('192.0.2.7', implode(' ', $row));

        $mail = \ContactMails::$mails[0];
        $this->assertSame('site@example.test', $mail['to']);
        $this->assertSame('New message on Küste & Meer', mb_decode_mimeheader($mail['subject']));
        $this->assertSame(['From: site@example.test', 'MIME-Version: 1.0', 'Content-Type: text/plain; charset=UTF-8',
                           'Content-Transfer-Encoding: quoted-printable', 'Reply-To: ada@example.test'], explode("\r\n", $mail['headers']));
        $this->assertStringContainsString("\r\n\r\n:name\r\n<b>&amp;</b>\r\n", $mail['body']);
        $this->assertSame(['add_contact_message', 'contact_sent'], array_column(\Trigger::current()->calls, 0));
    }

    public function testAFailedMailIsNoted(): void {
        foreach ([false, new \RuntimeException('No mail server')] as $answer) {
            \ContactMails::$answer = $answer;
            $log = ini_set('error_log', '/dev/null');
            $this->read([])[1]->send();
            ini_set('error_log', (string) $log);
        }
        $this->assertSame([0, 0], array_map('intval', array_column(self::rows(), 'emailed')));
        $this->assertCount(2, array_keys(array_column(\Trigger::current()->calls, 0), 'contact_sent'));
    }

    public function testOtherModulesAddFormsFieldsAndRecipients(): void {
        $this->filter('contact_forms', fn($forms) => $forms + ['quote' => ['title' => 'Ask for a quote'], 'Not valid' => ['title' => 'x']]);
        $this->filter('contact_fields', fn($fields, $form) => $form == 'quote' ? $fields + [
            'topic' => ['label' => 'Topic', 'type' => 'select', 'options' => ['sales' => 'Sales', 'help' => 'Help'], 'required' => true],
            'company' => ['label' => 'Company', 'max' => 5],
            'terms' => ['label' => 'Call me', 'type' => 'checkbox'],
            'Bad name' => ['label' => 'x'],
        ] : $fields);
        $choices = null;
        $this->filter('contact_recipients', function($addresses, $form, $given) use (&$choices) {
            $choices = $given;
            return ($given['topic'] ?? '') == 'sales' ? ['sales@example.test', "x@example.test\nBcc: y@example.test", 'sales@example.test', 7] : $addresses;
        });
        $this->filter('contact_mail', fn($mail, $message) => ['subject' => "Quote\r\nBcc: z@example.test", 'headers' => 'X: y', 'to' => 'x@example.test'] + $mail);

        $this->assertNull(\ContactForm::get('Not valid'));
        $this->assertSame(['name', 'email', 'message'], array_keys(\ContactForm::get('contact')->fields));
        $this->assertSame(['name', 'email', 'message', 'topic', 'company', 'terms'], array_keys(\ContactForm::get('quote')->fields));

        foreach ([[], ['topic' => 'other'], ['topic' => ['sales']], ['topic' => 'sales', 'company' => 'abcdef']] as $entered)
            $this->assertFalse($this->read($entered, 'quote')[0]);

        [$good, $form] = $this->read(['topic' => 'sales', 'company' => 'Ünï', 'terms' => 'anything'], 'quote');
        $this->assertTrue($good);
        $message = $form->send();
        $this->assertSame(['topic' => 'sales', 'terms' => '1'], $choices, 'Typed values were passed on for choosing recipients.');
        $this->assertSame([['label' => 'Topic', 'value' => 'sales', 'text' => 'Sales'], ['label' => 'Company', 'value' => 'Ünï', 'text' => 'Ünï'],
                           ['label' => 'Call me', 'value' => '1', 'text' => 'Yes']], $message->answers());

        $this->assertSame(['sales@example.test'], array_column(\ContactMails::$mails, 'to'));
        $this->assertSame('Quote Bcc: z@example.test', \ContactMails::$mails[0]['subject']);
        $this->assertStringNotContainsString('X: y', \ContactMails::$mails[0]['headers']);
        $this->assertStringContainsString("Topic: Sales\r\n", \ContactMails::$mails[0]['body']);
    }

    private function pages(): void {
        \Page::$pages = ['booking' => true, 'members' => false];
        $this->filter('contact_forms', fn($forms) => $forms + [
            'booking' => ['title' => 'Book a Table', 'page' => 'booking', 'thanks' => "We'll confirm <b>your</b> table."],
            'again' => ['title' => 'Book again', 'page' => 'booking', 'thanks' => ' '],
            'members' => ['title' => 'Members', 'page' => 'members'],
            'missing' => ['title' => 'Missing', 'page' => 'nothing', 'thanks' => ['x']],
            'odd' => ['title' => 'Odd', 'page' => ['booking']],
        ]);
    }

    public function testAFormOnAPage(): void {
        $this->pages();
        foreach (['booking' => 'booking', 'members' => 'members', 'contact' => 'contact', 'nothing' => 'missing', 'about' => null, '' => null] as $page => $form)
            $this->assertSame($form, \ContactForm::shown_on($page), "The page \"$page\" shows the wrong form.");
        $this->assertNull(\ContactForm::shown_on(['booking']));

        $this->assertSame('https://example.test/blog/?action=page&url=booking', \ContactForm::get('booking')->url());
        foreach (['again', 'members', 'missing', 'odd'] as $name)
            $this->assertSame("https://example.test/blog/?action=contact&form=$name", \ContactForm::get($name)->url(), "The form \"$name\" has the wrong address.");
        $this->assertSame(['booking', '', 'members', 'nothing', ''], array_map(fn($name) => \ContactForm::get($name)->place, ['booking', 'again', 'members', 'missing', 'odd']));
        $this->assertSame('contact', \ContactForm::get('contact')->place);
    }

    public function testTheBuiltInFormKeepsItsPage(): void {
        $this->filter('contact_forms', fn($forms) => ['contact' => ['title' => 'Write to us'], 'other' => ['title' => 'Other', 'page' => 'contact']]);
        $this->assertSame(['contact', ''], [\ContactForm::get('contact')->place, \ContactForm::get('other')->place]);
        $this->assertSame('contact', \ContactForm::shown_on('contact'));

        $this->filter('contact_forms', fn($forms) => ['contact' => ['title' => 'Write to us', 'page' => ''], 'other' => ['title' => 'Other', 'page' => 'contact']]);
        $this->assertSame('other', \ContactForm::shown_on('contact'));
    }

    public function testAPageThatOnlySomeMayView(): void {
        $this->pages();
        \Group::$permissions = ['view_page'];
        $this->assertSame('https://example.test/blog/?action=page&url=members', \ContactForm::get('members')->url());
        $this->assertSame('members', \ContactForm::get('members')->own_page()->url);
    }

    public function testTheThanks(): void {
        $this->pages();
        $this->assertSame("We'll confirm <b>your</b> table.", \ContactForm::get('booking')->thanks);
        foreach (['contact', 'again', 'missing'] as $name)
            $this->assertSame('Thank you. Your message has been sent.', \ContactForm::get($name)->thanks);
    }

    private function booking(): void {
        $this->filter('contact_forms', fn($forms) => $forms + ['booking' => ['title' => 'Book a Table']]);
        $this->filter('contact_fields', fn($fields, $form) => $form == 'booking' ? $fields + [
            'day' => ['label' => 'Day', 'type' => 'date', 'required' => true],
            'arrival' => ['label' => 'Arrival', 'type' => 'date', 'future' => true],
            'note' => ['label' => 'Note', 'future' => true],
        ] : $fields);
    }

    public function testDateFields(): void {
        $this->booking();
        $fields = \ContactForm::get('booking')->fields;
        $this->assertSame(['date', true, false], [$fields['day']['type'], $fields['day']['required'], $fields['day']['future']]);
        $this->assertSame(['date', true], [$fields['arrival']['type'], $fields['arrival']['future']]);
        $this->assertSame(['text', false], [$fields['note']['type'], $fields['note']['future']]);

        foreach (['2027-02-30', '2027-13-01', '2027-00-10', '0000-01-01', '31.03.2027', '03/31/2027', 'next Friday', '27-03-31', '+2027-03-31',
                  '2027-3-31', '2027-03-31T10:00', '12027-03-31', ''] as $day) {
            [$good, $form] = $this->read(['day' => $day], 'booking');
            $this->assertFalse($good, "$day was accepted.");
            $this->assertSame(['day' => 'Enter a date such as 2027-03-31.'], $form->errors, "$day got the wrong reason.");
        }
        foreach (['2028-02-29', '1999-12-31', ' 2027-03-31 '] as $day)
            $this->assertTrue($this->read(['day' => $day], 'booking')[0], "$day was refused.");

        $this->assertTrue($this->read(['day' => '2027-03-31', 'arrival' => ''], 'booking')[0], 'An empty field that is not required was refused.');
        $this->assertTrue($this->read(['day' => '2027-03-31', 'note' => 'yesterday'], 'booking')[0], 'A text field checked dates.');
    }

    public function testFutureDatesFollowTheSitesTimeZone(): void {
        $this->booking();
        foreach (['Pacific/Kiritimati', 'Pacific/Pago_Pago', 'UTC'] as $zone) {
            date_default_timezone_set($zone);
            $today = date('Y-m-d');
            $yesterday = date('Y-m-d', strtotime('yesterday noon'));

            [$good, $form] = $this->read(['day' => $yesterday, 'arrival' => $yesterday], 'booking');
            $this->assertFalse($good, "Yesterday was accepted in $zone.");
            $this->assertSame(['arrival' => 'Choose today or a later date.'], $form->errors);
            $this->assertTrue($this->read(['day' => $today, 'arrival' => $today], 'booking')[0], "Today was refused in $zone.");
        }
    }

    public function testADateIsSavedWithTheMonthsName(): void {
        $this->booking();
        $choices = null;
        $this->filter('contact_recipients', function($addresses, $form, $given) use (&$choices) {
            $choices = $given;
            return $addresses;
        });
        date_default_timezone_set('Pacific/Kiritimati');
        [$good, $form] = $this->read(['day' => '2028-02-29', 'arrival' => ''], 'booking');
        $this->assertTrue($good);
        $message = $form->send();

        $this->assertSame([['label' => 'Day', 'value' => '2028-02-29', 'text' => '29 February 2028'], ['label' => 'Arrival', 'value' => '', 'text' => ''],
                           ['label' => 'Note', 'value' => '', 'text' => '']], $message->answers());
        $this->assertStringContainsString("Day: 29 February 2028\r\n", \ContactMails::$mails[0]['body']);
        $this->assertSame([], $choices, 'A typed date was passed on for choosing recipients.');
    }

    public function testADateInAnotherLanguage(): void {
        if (!extension_loaded('intl') or setlocale(LC_ALL, 'ru_RU.UTF-8', 'ru_RU.utf8') === false)
            $this->markTestSkipped('Needs the intl extension and the ru_RU.UTF-8 locale.');

        $this->booking();
        [, $form] = $this->read(['day' => '2027-03-04'], 'booking');
        $this->assertSame('4 марта 2027', $form->send()->answers()[0]['text']);
    }

    public function testOtherModulesAddErrors(): void {
        $this->filter('contact_errors', fn($errors, $values, $form) => $values['message'] == 'spam' ? ['message' => 'No.'] + $errors : $errors);
        $this->assertTrue($this->read([])[0]);
        [$good, $form] = $this->read(['message' => 'spam']);
        $this->assertFalse($good);
        $this->assertSame(['message' => 'No.'], $form->errors);
    }

    public function testTheLimitCountsOneVisitor(): void {
        for ($number = 1; $number <= 5; $number++)
            $this->read([])[1]->send();
        $this->assertTrue(\ContactForm::limited());
        $_SERVER['REMOTE_ADDR'] = '::ffff:192.0.2.7';
        $this->assertTrue(\ContactForm::limited(), 'The same IPv4 address, written as IPv6, has its own limit.');

        $_SERVER['REMOTE_ADDR'] = '::ffff:192.0.2.8';
        $this->assertFalse(\ContactForm::limited(), 'Another visitor was stopped.');

        $_SERVER['REMOTE_ADDR'] = '2001:db8:1:2::1';
        $sender = \ContactForm::senders();
        $_SERVER['REMOTE_ADDR'] = '2001:db8:1:2:ffff::9';
        $this->assertSame($sender, \ContactForm::senders(), 'Addresses of the same network count separately.');

        $_SERVER['REMOTE_ADDR'] = '192.0.2.7';
        \SQL::current()->update('contact_messages', ['id' => 1], ['created_at' => date('Y-m-d H:i:s', time() - 3700)]);
        $this->assertFalse(\ContactForm::limited(), 'Messages from more than an hour ago count.');
    }

    public function testOldMessagesAreDeleted(): void {
        $add = fn(int $days) => \ContactMessage::add(['message' => "$days days", 'sender' => 'x', 'created_at' => date('Y-m-d H:i:s', time() - $days * 86400 - 60)]);
        foreach ([0, 1, 179, 180, 400] as $days)
            $add($days);

        \Config::current()->contact_keep_days = 0;
        \ContactMessage::expire();
        $this->assertSame(['0 days', '1 days', '179 days', '180 days', '400 days'], array_column(self::rows(), 'message'));
        $this->assertSame(['x', '', '', '', ''], array_column(self::rows(), 'sender'));

        \Config::current()->contact_keep_days = 180;
        \ContactMessage::expire();
        $this->assertSame(['0 days', '1 days', '179 days'], array_column(self::rows(), 'message'));
        $this->assertCount(2, array_keys(array_column(\Trigger::current()->calls, 0), 'delete_contact_message'));
    }

    public function testTheExcerpt(): void {
        $message = new \ContactMessage(0);
        foreach (["a\n b" => 'a b', str_repeat('漢', 80) => str_repeat('漢', 80), str_repeat('漢', 81) => str_repeat('漢', 77).'...'] as $text => $excerpt) {
            $message->message = $text;
            $this->assertSame($excerpt, $message->excerpt());
        }
    }

    public function testSwitchingOffKeepsTheSettingsWithTheMessages(): void {
        $sql = \SQL::current();
        $config = \Config::current();
        $permissions = fn() => array_map('intval', $sql->select('permissions', 'group_id', ['id' => 'manage_messages'], 'group_id ASC')->fetchAll(\PDO::FETCH_COLUMN));
        $settings = fn() => [$config->contact_email ?? null, $config->contact_limit ?? null, $config->contact_keep_days ?? null];
        $stamp = INCLUDES_DIR.'/caches/contact_expired';
        $this->assertSame([0, 1], $permissions(), "The permission isn't given to the groups that can change settings.");

        $sql->delete('permissions', ['id' => 'manage_messages', 'group_id' => 1]);
        $sql->insert('permissions', ['id' => 'manage_messages', 'name' => 'Manage Messages', 'group_id' => 2]);
        foreach (['contact_email' => 'owner@example.test', 'contact_limit' => 1, 'contact_keep_days' => 0] as $setting => $value)
            $config->set($setting, $value);
        \ContactMessage::add(['message' => 'Old', 'created_at' => date('Y-m-d H:i:s', time() - 400 * 86400)]);
        touch($stamp, time() - 2 * 86400);

        try {
            \Contact::__uninstall(false);
            $this->assertFileExists($stamp);
            \Contact::__install();
            \Contact::runtime();
            $this->assertSame(['Old'], array_column(self::rows(), 'message'));
            $this->assertSame(['owner@example.test', 1, 0], $settings());
            $this->assertSame([0, 2], $permissions());

            \Contact::__uninstall(true);
            $this->assertSame(0, (int) $sql->query("SELECT COUNT(*) FROM sqlite_master WHERE name LIKE 'contact%'")->fetchColumn());
            $this->assertSame([null, null, null], $settings());
            $this->assertSame([], $permissions());
            $this->assertFileDoesNotExist($stamp);

            \Contact::__install();
            $this->assertSame([], self::rows());
            $this->assertSame(['', 5, 180], $settings());
            $this->assertSame([0, 1], $permissions());
        } finally {
            @unlink($stamp);
        }
    }
}
