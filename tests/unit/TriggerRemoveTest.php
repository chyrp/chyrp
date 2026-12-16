<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** Trigger::remove() unregisters an action, and leaves the trigger's others. */
#[RunTestsInSeparateProcesses]
final class TriggerRemoveTest extends UnitTestCase {
    private \Trigger $trigger;

    protected function setUp(): void {
        eval('class Config { public $enable_emoji = false; static function current() { return new self; } }
              class Modules { static $instances = array(); }');
        self::load('class/Trigger.php');
        $this->trigger = \Trigger::current();
    }

    public function double($text) {
        return $text.$text;
    }

    private function add(string $name, $function): void {
        $this->trigger->priorities[$name][] = ['priority' => 10, 'function' => $function];
    }

    private function filtered(string $name): string {
        $text = 'a';
        return $this->trigger->filter($text, $name);
    }

    public function testARemovedActionIsNotRun(): void {
        $this->add('markup', 'strtoupper');
        $this->add('markup', [$this, 'double']);
        $this->assertSame('AA', $this->filtered('markup'));

        $this->trigger->remove('markup', 'strtoupper');
        $this->assertSame('aa', $this->filtered('markup'));
        $this->assertSame('aa', $this->trigger->call('markup', 'a'));

        $this->trigger->remove('markup', [$this, 'double']);
        $this->assertSame('a', $this->filtered('markup'));
        $this->assertFalse($this->trigger->exists('markup'));
        $this->assertFalse($this->trigger->call('markup', 'a'));
    }

    public function testAModulesOwnMethodIsNotRun(): void {
        $module = new class { public function markup($text) { return $text.'!'; } };
        $other = new class { public function markup($text) { return $text.'?'; } };
        \Modules::$instances = ['module' => $module, 'other' => $other];
        $this->add('markup', [$module, 'markup']);
        $this->assertSame('a!?', $this->filtered('markup'));

        $this->trigger->remove('markup', [$module, 'markup']);
        $this->assertSame('a?', $this->filtered('markup'));

        $this->trigger->remove('markup', [$other, 'markup']);
        $this->assertSame('a', $this->filtered('markup'));
        $this->assertFalse($this->trigger->call('markup', 'a'));
    }

    public function testRemovingWhatIsNotRegistered(): void {
        $this->add('markup', 'strtoupper');
        $this->trigger->remove('markup', 'strtolower');
        $this->trigger->remove('nothing', 'strtolower');
        $this->assertSame('A', $this->filtered('markup'));
        $this->assertFalse($this->trigger->exists('nothing'));
    }
}
