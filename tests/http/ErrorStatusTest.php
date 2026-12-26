<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/** Error pages answer with a fitting HTTP status, on the site and in the admin (#718, #776). */
final class ErrorStatusTest extends TestCase {
    public static function guestErrors(): array {
        return [
            'missing page'      => ['/?action=page&url=chyrp-test-missing-'.bin2hex(random_bytes(4)), 404, 'Not Found'],
            'drafts'            => ['/?action=drafts', 403, 'Access Denied'],
            'reset link'        => ['/?action=reset_password&login=chyrp-test-nobody&token=0-0', 403, 'invalid or has expired'],
            'admin page'        => ['/admin/?action=write_post', 403, 'Access Denied'],
        ];
    }

    #[DataProvider('guestErrors')]
    public function testGuestErrorsSendTheirStatus(string $address, int $status, string $text): void {
        $response = $this->guest()->get($address);
        $this->assertCleanResponse($response, $status);
        $this->assertStringContainsString($text, $response->body);
    }

    public static function adminErrors(): array {
        return [
            'not an action' => ['/admin/?action=parse', 404, 'Not Found'],
            'no ID'         => ['/admin/?action=edit_post', 400, 'No ID Specified'],
        ];
    }

    #[DataProvider('adminErrors')]
    public function testAdminErrorsSendTheirStatus(string $address, int $status, string $text): void {
        $response = $this->admin()->get($address);
        $this->assertCleanResponse($response, $status);
        $this->assertStringContainsString($text, $response->body);
    }

    public function testARefusedCommentSendsBadRequest(): void {
        $restore = $this->setModule('comments', true);
        $id = $this->createPost(self::marker('refused comment'), 'A post for a refused comment.', 'public', ['option[comment_status]' => 'open']);
        try {
            $response = $this->admin()->post('/?action=add_comment', [
                'post_id' => (string) $id, 'body' => '', 'author' => 'Chyrp test', 'email' => 'chyrp-test@example.test', 'url' => '',
            ]);
            $this->assertCleanResponse($response, 400);
            $this->assertStringContainsString("Message can't be blank.", html_entity_decode($response->body, ENT_QUOTES));
        } finally {
            $this->deletePost($id);
            $restore();
        }
    }

    public function testRefusedFormsSendBadRequest(): void {
        $response = $this->admin()->post('/admin/?action=add_user', ['hash' => $this->hash(), 'login' => '', 'password1' => '', 'password2' => '',
                                                                     'email' => '', 'group' => '']);
        $this->assertCleanResponse($response, 400);
        $this->assertStringContainsString('Please enter a username for your account.', $response->body);

        $response = $this->admin()->post('/admin/?action=add_post', ['hash' => $this->hash(), 'feather' => 'text', 'title' => '', 'body' => '',
                                                                     'status' => 'public', 'slug' => '']);
        $this->assertCleanResponse($response, 400);
        $this->assertStringContainsString("Body can't be blank.", html_entity_decode($response->body, ENT_QUOTES));
    }

    public static function statusLines(): array {
        $missing = 'id=999999999';
        return [
            'missing page'               => ['/?action=page&url=chyrp-test-missing', null, 404],
            'without the theme\'s page'  => ['/admin/?action=parse', null, 404],
            'missing post, edit'         => ['/includes/ajax.php', "action=edit_post&$missing", 404],
            'missing post, view'         => ['/includes/ajax.php', "action=view_post&$missing", 404],
            'old feed address'           => ['/?action=rss', null, 301],
        ];
    }

    /** The server writes the status line, in the protocol of the request: Chyrp only gives the status. */
    #[DataProvider('statusLines')]
    public function testTheStatusLineHasTheRequestsProtocol(string $address, ?string $fields, int $status): void {
        $this->assertStatusLine($address, $fields, $status);
    }

    public function testRsdIsNotFoundWithoutXmlRpc(): void {
        $this->setXmlRpc(false);
        $this->assertStatusLine('/includes/rsd.php', null, 404);
    }

    public function testDeletingAMissingPostIsNotFound(): void {
        $response = $this->admin()->post('/includes/ajax.php', ['action' => 'delete_post', 'id' => '999999999', 'hash' => $this->hash()]);
        $this->assertCleanResponse($response, 404);
    }

    private function assertStatusLine(string $address, ?string $fields, int $status): void {
        $curl = curl_init($this->guest()->url($address));
        curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_TIMEOUT => 30,
                                  CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_0]);
        if ($fields !== null)
            curl_setopt($curl, CURLOPT_POSTFIELDS, $fields);

        $this->assertStringStartsWith("HTTP/1.0 $status ", (string) curl_exec($curl));
    }
}
