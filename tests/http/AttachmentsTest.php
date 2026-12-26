<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/**
 * The Attachments module: deleting needs a POST with the security key, and the
 * settings page saves only with the key. The module is enabled for each test
 * and disabled again afterwards if it wasn't enabled before; its table stays.
 */
final class AttachmentsTest extends TestCase {
    private bool $enabled_here = false;

    protected function setUp(): void {
        $modules = $this->page($this->admin(), '/admin/?action=modules')->body;
        if (str_contains($modules, 'action=disable&amp;module=attachments&amp;'))
            return;

        $response = $this->admin()->get('/admin/?action=enable&module=attachments&hash='.$this->hash());
        $this->assertSame(302, $response->status, "The Attachments module couldn't be enabled.");
        $this->enabled_here = true;
    }

    protected function tearDown(): void {
        if ($this->enabled_here)
            $this->assertSame(302, $this->admin()->get('/admin/?action=disable&module=attachments&hash='.$this->hash())->status,
                              "The Attachments module couldn't be disabled again.");
    }

    public function testDeletingNeedsPostAndTheSecurityKey(): void {
        $admin = $this->admin();

        $response = $admin->get('/?action=delete_attachment&id=1');
        $this->assertSame(302, $response->status, 'A GET to the delete action did something other than redirect.');
        $this->assertStringContainsString('/admin/?action=delete_attachment&id=1', (string) $response->header('location'),
                                          "A GET to the delete action didn't go to the confirmation page.");

        foreach (['no key' => ['id' => '1'], 'a wrong key' => ['id' => '1', 'hash' => 'wrong']] as $case => $fields) {
            $response = $admin->post('/?action=delete_attachment', $fields);
            $this->assertSame(403, $response->status, "Deleting with $case wasn't refused.");
            $this->assertStringContainsString('Invalid security key.', $response->body);
        }

        $guest = $this->guest();
        $this->assertSame(403, $guest->post('/?action=delete_attachment', ['id' => '1', 'hash' => $this->hash()])->status,
                          "Another session's security key was accepted.");

        $response = $admin->post('/?action=delete_attachment', ['id' => '999999999', 'hash' => $this->hash()]);
        $this->assertNotSame(403, $response->status, 'The right security key was refused.');
        $this->assertStringContainsString('Invalid attachment ID specified.', $response->body);
    }

    public function testConfirmationPageNeedsAnAttachment(): void {
        $response = $this->admin()->get('/admin/?action=delete_attachment&id=999999999');
        $this->assertStringContainsString('Invalid attachment ID specified.', $response->body);
        $this->assertSame([], $response->phpErrors());
    }

    public function testSettingsSaveOnlyWithTheSecurityKey(): void {
        $admin = $this->admin();
        $page = $this->page($admin, '/admin/?action=attachment_settings');
        $extensions = $page->inputValue('extensions');
        $max_size = $page->inputValue('max_size');
        $this->assertNotEmpty($extensions, 'The settings page shows no allowed file types.');
        $this->assertNotEmpty($max_size, 'The settings page shows no largest file size.');

        $fields = ['extensions' => 'exe', 'max_size' => '1'];
        $this->assertSame(403, $admin->post('/admin/?action=attachment_settings', $fields)->status, 'Settings were saved without the security key.');

        $fields = ['extensions' => $extensions, 'max_size' => $max_size, 'hash' => $this->hash()];
        $this->assertSame(302, $admin->post('/admin/?action=attachment_settings', $fields)->status, "Settings weren't saved with the security key.");

        $page = $this->page($admin, '/admin/?action=attachment_settings');
        $this->assertSame($extensions, $page->inputValue('extensions'));
        $this->assertSame($max_size, $page->inputValue('max_size'));
    }

    public function testCleanUpSettingIsSaved(): void {
        $admin = $this->admin();
        $page = $this->page($admin, '/admin/?action=attachment_settings');
        $was_on = (bool) preg_match('/id="delete_with_entity"\s+checked/', $page->body);
        $fields = ['extensions' => $page->inputValue('extensions'), 'max_size' => $page->inputValue('max_size'), 'hash' => $this->hash()];

        try {
            foreach ([true, false] as $on) {
                $this->assertSame(302, $admin->post('/admin/?action=attachment_settings', $fields + ($on ? ['delete_with_entity' => 'on'] : []))->status);
                $this->assertSame($on, (bool) preg_match('/id="delete_with_entity"\s+checked/', $this->page($admin, '/admin/?action=attachment_settings')->body),
                                  $on ? "Clean Up didn't stay on." : "Clean Up didn't turn off.");
            }
        } finally {
            $admin->post('/admin/?action=attachment_settings', $fields + ($was_on ? ['delete_with_entity' => 'on'] : []));
        }
    }

    public function testManagePageIsForGroupsThatManageAttachments(): void {
        $admin = $this->admin();
        $this->assertStringContainsString('action=manage_attachments', $this->page($admin, '/admin/?action=manage_posts')->body,
                                          'Manage has no Attachments tab for an administrator.');

        $page = $this->page($admin, '/admin/?action=manage_attachments');
        foreach (['File', 'Size', 'Attached To'] as $column)
            $this->assertMatchesRegularExpression("~<th[^>]*>(<a [^>]*>)?$column<~", $page->body, "The list has no $column column.");

        $page = $this->page($admin, '/admin/?action=manage_attachments&query=chyrp-test-no-such-file');
        $this->assertStringContainsString('No attachments match.', $page->body, 'A search with no matches listed attachments.');

        $token = bin2hex(random_bytes(4));
        $password = bin2hex(random_bytes(8));
        $id = $this->createUser("chyrptest$token", 'Member', true, $password);
        try {
            $this->assertSame(403, $this->login("chyrptest$token", $password)->get('/admin/?action=manage_attachments')->status,
                              'A member could open Manage Attachments.');
        } finally {
            $this->deleteUser($id);
        }
    }
}
