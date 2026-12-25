<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/**
 * Every Manage page labels its search and filter fields, so screen readers
 * name the fields. The bundled modules with Manage pages are enabled for the
 * test if they aren't, and a post makes sure Manage Posts has a month.
 */
final class ManageSearchTest extends TestCase {
    public function testEveryManagePageLabelsItsSearch(): void {
        $restore = array_map(fn($module) => $this->setModule($module, true), ['comments', 'tags', 'attachments', 'categorize', 'aggregator']);
        $post = $this->createPost('Chyrp test '.bin2hex(random_bytes(4)), 'Body.');

        try {
            foreach (['manage_posts' => ['query', 'filter_month'], 'manage_pages' => ['query'], 'manage_users' => ['query'],
                      'manage_groups' => ['search'], 'manage_comments' => ['query'], 'manage_spam' => ['query'],
                      'manage_tags' => ['query'], 'manage_attachments' => ['query'], 'manage_category' => ['query'],
                      'manage_aggregates' => ['query']] as $action => $fields) {
                $document = new \DOMDocument();
                @$document->loadHTML('<?xml encoding="utf-8">'.$this->page($this->admin(), "/admin/?action=$action")->body);
                $xpath = new \DOMXPath($document);

                foreach ($fields as $field) {
                    $this->assertCount(1, $xpath->query("//div[@class='list-top']//form//*[@id='$field'][@name]"), "$action: no $field field.");
                    $this->assertCount(1, $xpath->query("//div[@class='list-top']//form//label[@for='$field']"), "$action: the $field field has no label.");
                }
            }
        } finally {
            $this->deletePost($post);
            array_map(fn($undo) => $undo(), array_reverse($restore));
        }
    }
}
