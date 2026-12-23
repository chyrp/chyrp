<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/** The TextPattern and Movable Type importers say they can't connect instead of stopping (#751; needs admin credentials). */
final class ImporterConnectTest extends TestCase {
    public static function importers(): array {
        return ['TextPattern'  => ['import_textpattern', 'Could not connect to the specified TextPattern database.'],
                'Movable Type' => ['import_movabletype', 'Could not connect to the specified MovableType database.']];
    }

    #[DataProvider('importers')]
    public function testAnUnreachableHost(string $action, string $message): void {
        $client = $this->admin();
        foreach ([['host' => 'chyrp-test-unreachable.invalid', 'username' => 'nobody', 'password' => 'none', 'database' => 'none'],
                  ['host' => ['a'], 'database' => 'none']] as $fields) {
            $response = $client->post("/admin/?action=$action", ['hash' => $this->hash()] + $fields + ['prefix' => '']);
            $this->assertSame(302, $response->status, "$action didn't redirect.");
            $this->assertStringContainsString($message, $client->follow($response)->body);
        }
    }
}
