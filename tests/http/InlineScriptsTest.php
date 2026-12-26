<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/**
 * Core's and the bundled modules' pages run no inline scripts, so that script-src 'self' works on them
 * (#865; needs admin credentials). The modules a test needs are enabled for it if they aren't.
 */
final class InlineScriptsTest extends TestCase {
    private const ADMIN_PAGES = ['/', '/admin/?action=write_post', '/admin/?action=manage_posts', '/admin/?action=manage_pages',
                                 '/admin/?action=modules', '/admin/?action=feathers', '/admin/?action=general_settings',
                                 '/admin/?action=bookmarklet', '/admin/?action=bookmarklet&done'];

    private function assertNoInlineScripts(string $path, string $body): void {
        $page = \Dom\HTMLDocument::createFromString($body, LIBXML_NOERROR);

        foreach ($page->querySelectorAll('script:not([src])') as $script)
            $this->assertSame('application/json', $script->getAttribute('type'), "$path has an inline script: ".substr($script->textContent, 0, 80));

        foreach ($page->querySelectorAll('*') as $element)
            foreach ($element->attributes as $attribute)
                $this->assertStringStartsNotWith('on', strtolower($attribute->name), "$path has an event handler attribute on <{$element->localName}>.");

        foreach ($page->querySelectorAll('[href], [action], [src]') as $element)
            foreach (['href', 'action', 'src'] as $name)
                $this->assertStringStartsNotWith('javascript:', strtolower(trim((string) $element->getAttribute($name))),
                                                 "$path has a javascript: address on <{$element->localName}>.");
    }

    /** @var \Closure[] Functions that change back what the test changed. */
    private array $restore = [];

    protected function tearDown(): void {
        foreach (array_reverse($this->restore) as $restore)
            $restore();
        $this->restore = [];
    }

    private function modules(string ...$modules): void {
        foreach ($modules as $module)
            $this->restore[] = $this->setModule($module, true);
    }

    public function testGuestPagesRunNoInlineScripts(): void {
        foreach (['/', '/?action=search&query=a', '/?action=login', '/?action=archive'] as $path)
            $this->assertNoInlineScripts($path, $this->page($this->guest(), $path)->body);
    }

    public function testAdminPagesRunNoInlineScripts(): void {
        foreach (self::ADMIN_PAGES as $path)
            $this->assertNoInlineScripts($path, $this->page($this->admin(), $path)->body);
    }

    public function testTheModulesPagesRunNoInlineScripts(): void {
        $this->modules('tags', 'likes', 'comments', 'submission');
        $this->restore[] = $this->changeGuests(['like_post']);
        $tag = 'Chyrp "test" & tag '.bin2hex(random_bytes(3));
        $title = self::marker('inline scripts');
        $id = $this->createPost($title, 'A post with a tag, likes and a comment.', 'public', ['tags' => $tag]);
        $response = $this->admin()->post('/?action=add_comment', [
            'post_id' => (string) $id, 'body' => 'A comment.', 'author' => 'Admin', 'email' => 'admin@example.test', 'url' => '', 'ajax' => 'true',
        ]);
        $this->assertSame(1, preg_match('~"comment_id": "(\d+)"~', $response->body, $m), "The comment wasn't added.");
        $post = $this->page($this->admin(), '/admin/?action=manage_posts')->body;
        $this->assertSame(1, preg_match('~href="([^"]+)"[^>]*>'.preg_quote(htmlspecialchars($title), '~').'<~', $post, $link), "The post's address wasn't found.");
        $address = substr(html_entity_decode($link[1]), strlen(self::baseUrl()));

        foreach (['/', $address] as $path)
            foreach (['guest' => $this->guest(), 'admin' => $this->admin()] as $who => $client) {
                $body = $this->page($client, $path)->body;
                $this->assertNoInlineScripts("$path ($who)", $body);
                $likes = \Dom\HTMLDocument::createFromString($body, LIBXML_NOERROR)->querySelector("#likes_post-$id a");
                $this->assertNotNull($likes, "$path ($who) has no like link.");
                $this->assertSame('#', $likes->getAttribute('href'));
                $this->assertSame((string) $id, $likes->getAttribute('data-post'));
            }

        foreach (['/admin/?action=write_post', "/admin/?action=edit_post&id=$id", '/admin/?action=manage_comments',
                  "/admin/?action=edit_comment&id=$m[1]", '/admin/?action=manage_tags', '/admin/?action=like_settings',
                  '/?action=submit'] as $path)
            $this->assertNoInlineScripts($path, $this->page($this->admin(), $path)->body);

        $write = \Dom\HTMLDocument::createFromString($this->page($this->admin(), '/admin/?action=write_post')->body, LIBXML_NOERROR);
        $tags = array_filter(iterator_to_array($write->querySelectorAll('.tags_select a')), fn($link) => $link->textContent === $tag);
        $this->assertCount(1, $tags, 'The tag has no link in the write form.');
        $this->assertSame('#', current($tags)->getAttribute('href'));
        $this->assertSame($tag, current($tags)->getAttribute('data-tag'));

        $form = $this->admin()->post('/includes/ajax.php', ['action' => 'edit_comment', 'comment_id' => $m[1]])->body;
        $this->assertNoInlineScripts('the inline comment form', $form);
        $this->assertSame(2, substr_count($form, 'href="#"'));

        $submit = \Dom\HTMLDocument::createFromString($this->page($this->admin(), '/?action=submit')->body, LIBXML_NOERROR);
        $this->assertTrue($submit->getElementById('confirm_submit_tos')->hasAttribute('required'));
    }

    public function testTheRecaptchaScriptIsAFile(): void {
        $this->modules('recaptcha');
        $settings = $this->page($this->admin(), '/admin/?action=user_settings')->body;
        $users = ['hash' => $this->hash()];
        foreach (['can_register', 'email_activation', 'enable_recaptcha', 'enable_gravatar'] as $box)
            if (preg_match('~name="'.$box.'"[^>]*checked~', $settings))
                $users[$box] = 'on';
        foreach (['default_group', 'guest_group', 'gravatar_default'] as $name)
            if (preg_match('~<select name="'.$name.'"[^>]*>(.*?)</select>~s', $settings, $select) and
                preg_match('~<option value="(\w*)" selected="selected">~', $select[1], $option))
                $users[$name] = $option[1];

        $key = 'chyrp-test-"key"';
        $this->restore[] = fn() => $this->admin()->post('/admin/?action=user_settings', $users);
        $this->restore[] = fn() => $this->admin()->post('/admin/?action=recaptcha_settings', [
            'hash' => $this->hash(), 'recaptcha_site_key' => '', 'recaptcha_secret_key' => '', 'recaptcha_clear_secret' => 'on', 'recaptcha_min_score' => '0.5',
        ]);
        $this->admin()->post('/admin/?action=recaptcha_settings', [
            'hash' => $this->hash(), 'recaptcha_site_key' => $key, 'recaptcha_secret_key' => 'chyrp-test-secret', 'recaptcha_min_score' => '0.5',
        ]);
        $this->admin()->post('/admin/?action=user_settings', ['can_register' => 'on', 'enable_recaptcha' => 'on'] +
                                                             array_diff_key($users, ['email_activation' => true]));

        $body = $this->page($this->guest(), '/?action=register')->body;
        $this->assertNoInlineScripts('/?action=register', $body);
        $field = \Dom\HTMLDocument::createFromString($body, LIBXML_NOERROR)->querySelector('input.chyrp-recaptcha');
        $this->assertNotNull($field, 'The registration form has no reCAPTCHA field.');
        $this->assertSame($key, $field->getAttribute('data-sitekey'));
        $this->assertMatchesRegularExpression('~<script src="[^"]*/modules/recaptcha/recaptcha\.js\?v=\d+" defer></script>~', $body);
        $this->assertStringContainsString('field.getAttribute("data-sitekey")', $this->page($this->guest(), '/modules/recaptcha/recaptcha.js')->body);
    }

    public function testTheBookmarkletPagesUseTheirScript(): void {
        foreach (['/admin/?action=bookmarklet', '/admin/?action=bookmarklet&done'] as $path)
            $this->assertMatchesRegularExpression('~<script src="[^"]*/admin/themes/default/bookmarklet\.js\?v=\d+"~', $this->page($this->admin(), $path)->body, $path);

        $done = \Dom\HTMLDocument::createFromString($this->page($this->admin(), '/admin/?action=bookmarklet&done')->body, LIBXML_NOERROR);
        $countdown = $done->getElementById('countdown');
        $this->assertSame('or wait 1 seconds.', $countdown->getAttribute('data-one'));
        $this->assertSame('or wait 2 seconds.', $countdown->getAttribute('data-two'));
        $this->assertNotNull($done->getElementById('close_window'));
    }

    public function testTheSavedColorSchemeComesFromStaticFiles(): void {
        $this->assertMatchesRegularExpression('~<script src="[^"]*/admin/themes/default/color_scheme\.js\?v=\d+"~', $this->page($this->admin(), '/admin/?action=write_post')->body);
        $this->assertStringContainsString('localStorage.getItem("chyrp-admin-theme")', $this->page($this->admin(), '/admin/themes/default/color_scheme.js')->body);
        $this->assertStringContainsString('localStorage.getItem("stardust-theme")', $this->page($this->guest(), '/themes/stardust/javascripts/theme.js')->body);
    }
}
