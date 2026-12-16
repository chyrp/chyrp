<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/** Setting a post's categories over XML-RPC needs the permission to edit that post (needs admin credentials). */
final class PostCategoriesTest extends TestCase {
    protected function setUp(): void {
        $this->setXmlRpc(true);
    }

    private function setCategories(int $post, string $login, string $password): string {
        $xml = '<?xml version="1.0"?><methodCall><methodName>mt.setPostCategories</methodName><params>';
        foreach ([$post, $login, $password] as $value)
            $xml .= "<param><value><string>$value</string></value></param>";
        $xml .= '<param><value><array><data></data></array></value></param></params></methodCall>';

        return $this->guest()->postRaw('/includes/xmlrpc.php', $xml, 'text/xml')->body;
    }

    public function testEditingIsWhatCounts(): void {
        $token = bin2hex(random_bytes(4));
        $post = $this->createPost(self::marker('categories'), 'Category test.');

        foreach (['delete_post' => false, 'edit_post' => true] as $permission => $allowed) {
            $login = "chyrptest$permission$token";
            $password = bin2hex(random_bytes(8));
            $group = $this->createGroup("Chyrp test $permission $token", ['view_site', 'edit_own_draft', $permission]);
            $user = $this->createUser($login, "Chyrp test $permission $token", true, $password);

            try {
                $this->assertStringContainsString($allowed ? '<boolean>1</boolean>' : 'permission to edit this post',
                                                  $this->setCategories($post, $login, $password), $permission);
            } finally {
                $this->deleteUser($user);
                $this->deleteGroup($group);
            }
        }
    }
}
