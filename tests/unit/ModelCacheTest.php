<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Model::grab() on an in-memory SQLite database: a model loaded once isn't
 * served from the cache to a load with other conditions, and an array ID
 * only looks a model up by its own lookup column, and an ID that isn't a
 * number finds nothing. Each test runs in its own process with the
 * Attachments stand-ins (attachment_stubs.php) and a Gadget model
 * (gadget_stub.php).
 */
#[RunTestsInSeparateProcesses]
#[RequiresPhpExtension('pdo_sqlite')]
final class ModelCacheTest extends UnitTestCase {
    protected function setUp(): void {
        $level = error_reporting(E_ALL & ~E_DEPRECATED);
        self::load('class/Model.php');
        require_once __DIR__.'/../src/attachment_stubs.php';
        self::load('class/SQL.php');
        require_once __DIR__.'/../src/gadget_stub.php';
        error_reporting($level);

        \SQL::current()->connect();
        \SQL::current()->query('CREATE TABLE gadgets (id INTEGER PRIMARY KEY, name VARCHAR(32), status VARCHAR(32))');
        \SQL::current()->insert('gadgets', ['id' => 1, 'name' => 'Sprocket', 'status' => 'draft']);
    }

    public function testTheCacheKeepsEachLoadsConditions(): void {
        $this->assertFalse((new \Gadget(1, ['where' => ['status' => 'draft']]))->no_results);
        $this->assertTrue((new \Gadget(1, ['where' => ['status' => 'public']]))->no_results,
                          'A gadget loaded as a draft was served from the cache to a load for public gadgets.');
        $this->assertFalse((new \Gadget(1, ['where' => ['status' => 'draft']]))->no_results);
    }

    public function testSearchResultsDontFillTheCacheForOtherLoads(): void {
        $this->assertFalse((new \Gadget(null, ['read_from' => ['id' => 1, 'name' => 'Sprocket', 'status' => 'draft']]))->no_results);
        $this->assertTrue((new \Gadget(1, ['where' => ['status' => 'public']]))->no_results,
                          'A gadget read from search results was served from the cache to a load for public gadgets.');
    }

    public function testClearingAModelsIdDropsEveryCachedCopy(): void {
        $this->assertSame('Sprocket', (new \Gadget(1))->name);
        $this->assertSame('Sprocket', (new \Gadget(1, ['where' => ['status' => 'draft']]))->name);
        \SQL::current()->update('gadgets', ['id' => 1], ['name' => 'Cog']);

        $this->assertSame('Sprocket', (new \Gadget(1))->name, 'The cache was bypassed.');
        unset(\Model::$caches['gadget'][1]);
        $this->assertSame('Cog', (new \Gadget(1))->name);
        $this->assertSame('Cog', (new \Gadget(1, ['where' => ['status' => 'draft']]))->name);
    }

    public function testArrayIdsOnlyUseTheLookupColumn(): void {
        $this->assertSame('Sprocket', (new \Gadget(['name' => 'Sprocket']))->name);

        foreach ([['status' => 'draft'], ['id' => 1], [0 => '1=1'], ['name' => ['Sprocket']], ['name' => ':name'],
                  ['name' => 'Sprocket', 'status' => 'draft'], ["name\n" => 'Sprocket']] as $id)
            $this->assertTrue((new \Gadget($id))->no_results, 'The array ID '.json_encode($id).' found a gadget.');
    }

    public function testIdsThatArentNumbersFindNothing(): void {
        foreach (['abc', '1abc', '', ':id', false, true, '1.0', '1e0', '0x1', 1.5] as $id)
            $this->assertTrue((new \Gadget($id))->no_results, 'The ID '.json_encode($id).' found a gadget.');

        foreach ([1, '1'] as $id)
            $this->assertSame('Sprocket', (new \Gadget($id))->name);

        $this->assertSame('Sprocket', (new \Gadget(null, ['where' => ['status' => 'draft']]))->name);
        $this->assertSame('Sprocket', (new \Gadget(null, ['where' => ['id' => 1]]))->name);
    }
}
