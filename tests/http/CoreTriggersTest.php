<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/** Addresses lead to the pages of modules, and not to the triggers that core calls itself. */
final class CoreTriggersTest extends TestCase {
    public function testCoresTriggersAreNotPages(): void {
        $undo = [];
        try {
            foreach (['tags', 'cacher', 'theme_editor'] as $module)
                $undo[] = $this->setModule($module, true);

            foreach (['context', 'Context', 'init', 'done'] as $action)
                $this->assertStringContainsString('404', $this->page($this->guest(), "/?action=$action", 404)->body);

            foreach (['context', 'context_theme_editor', 'head', 'HEAD', 'javascript', 'notices', 'subnav', 'write_nav', 'determine_action', 'init'] as $action)
                $this->assertStringContainsString('404 Not Found', $this->page($this->admin(), "/admin/?action=$action", 404)->body);

            $this->page($this->guest(), '/?action=tags');
            foreach (['manage_tags', 'cache_settings', 'theme_editor'] as $action)
                $this->page($this->admin(), "/admin/?action=$action");
        } finally {
            foreach (array_reverse($undo) as $restore)
                $restore();
        }
    }
}
