<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Model::grab() on an in-memory SQLite database: loading a model sets its
 * columns and $queryString without "Creation of dynamic property"
 * deprecations, for any model class. Each test runs in its own process with
 * the Attachments stand-ins (attachment_stubs.php).
 */
#[RunTestsInSeparateProcesses]
#[RequiresPhpExtension('pdo_sqlite')]
final class ModelPropertiesTest extends UnitTestCase {
    protected function setUp(): void {
        $level = error_reporting(E_ALL & ~E_DEPRECATED);
        self::load('class/Model.php');
        require_once __DIR__.'/../src/attachment_stubs.php';
        self::load('class/SQL.php');
        error_reporting($level);

        if (!class_exists('Widget', false))
            eval('class Widget extends Model { public function __construct($id) { parent::grab($this, $id); } }');

        \SQL::current()->connect();
        \SQL::current()->query('CREATE TABLE widgets (id INTEGER PRIMARY KEY, name VARCHAR(32), colour VARCHAR(32))');
        \SQL::current()->insert('widgets', ['id' => 1, 'name' => 'Sprocket', 'colour' => 'blue']);
    }

    public function testLoadingAModelCreatesNoDynamicProperties(): void {
        $created = [];
        set_error_handler(function (int $errno, string $message) use (&$created): bool {
            if (strpos($message, 'Creation of dynamic property') !== false)
                $created[] = $message;
            return true;
        }, E_DEPRECATED);

        try {
            $widget = new \Widget(1);
        } finally {
            restore_error_handler();
        }

        $this->assertSame('Sprocket', $widget->name);
        $this->assertSame('blue', $widget->colour);
        $this->assertSame([], $created);
    }
}
