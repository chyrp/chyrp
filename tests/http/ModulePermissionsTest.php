<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/**
 * Enabling a module gives the permissions it adds to the groups that can
 * enable extensions and edit groups. Uses the Aggregator module, and skips if it's already
 * enabled, since disabling it would remove its permissions from every group.
 */
final class ModulePermissionsTest extends TestCase {
    public function testEnablingAModuleGivesItsPermissionsToGroupsThatManageExtensionsAndGroups(): void {
        $admin = $this->admin();
        if (str_contains($this->page($admin, '/admin/?action=modules')->body, 'action=disable&amp;module=aggregator&amp;'))
            $this->markTestSkipped('The Aggregator module is already enabled.');

        $token = bin2hex(random_bytes(4));
        $managers = $this->createGroup("Chyrp test managers $token", ['view_site', 'toggle_extensions', 'edit_group']);
        $togglers = $this->createGroup("Chyrp test togglers $token", ['view_site', 'toggle_extensions']);
        $checked = '~name="permissions\[add_aggregate\]" id="permission_add_aggregate" checked~';
        try {
            $this->assertSame(302, $admin->get('/admin/?action=enable&module=aggregator&hash='.$this->hash())->status,
                              "The Aggregator module couldn't be enabled.");

            $this->assertSame(200, $admin->get('/admin/?action=new_aggregate')->status, "The admin can't add an aggregate after enabling Aggregator.");
            $this->assertMatchesRegularExpression($checked, $this->page($admin, "/admin/?action=edit_group&id=$managers")->body,
                                                  "A group that can enable extensions and edit groups didn't get the module's permissions.");
            $this->assertDoesNotMatchRegularExpression($checked, $this->page($admin, "/admin/?action=edit_group&id=$togglers")->body,
                                                       "A group that can enable extensions but not edit groups got the module's permissions.");
        } finally {
            $this->assertSame(302, $admin->get('/admin/?action=disable&module=aggregator&hash='.$this->hash())->status,
                              "The Aggregator module couldn't be disabled again.");
            $this->deleteGroup($managers);
            $this->deleteGroup($togglers);
        }
    }
}
