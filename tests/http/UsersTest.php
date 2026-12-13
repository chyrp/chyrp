<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/** Adding users in the admin (needs admin credentials). */
final class UsersTest extends TestCase
{
    public function testNewUserGetsTheChosenGroupAndApproval(): void
    {
        $approved = "chyrptest".bin2hex(random_bytes(4));
        $pending = "chyrptest".bin2hex(random_bytes(4));
        $approvedId = $this->createUser($approved, "Friend", approved: true);
        $pendingId = $this->createUser($pending, "Friend", approved: false);

        foreach ([$approvedId => true, $pendingId => false] as $id => $isApproved) {
            $form = $this->page($this->admin(), "/admin/?action=edit_user&id=$id")->body;
            $this->assertMatchesRegularExpression('~<option value="\d+" selected="selected">Friend</option>~', $form,
                                                  "User $id isn't in the Friend group.");
            $checkbox = preg_match('~<input[^>]*name="approved"[^>]*checked="checked"~', $form);
            $this->assertSame($isApproved ? 1 : 0, $checkbox, "User $id's approved flag is wrong.");
        }

        $this->deleteUser($approvedId);
        $this->deleteUser($pendingId);
    }

    public function testOnlyAdministratorsCanImportOrExport(): void
    {
        $token = bin2hex(random_bytes(4));
        $group = $this->createGroup("Chyrp test writers $token", ["view_site", "add_post", "edit_own_post"]);
        $password = bin2hex(random_bytes(8));
        $user = $this->createUser("chyrp-test-$token", "Chyrp test writers $token", true, $password);
        $writer = $this->login("chyrp-test-$token", $password);

        $export = $writer->post("/admin/?action=export", ["users" => "on", "filter_users" => ""]);
        $import = $writer->get("/admin/?action=import");

        $this->deleteUser($user);
        $this->deleteGroup($group);
        $this->assertSame(403, $export->status, "A writer exported the users, with their emails and password hashes.");
        $this->assertSame(403, $import->status, "A writer could open Import.");
    }
}
