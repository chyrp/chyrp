<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/** Two exports of the same groups give the same groups.yaml, with permissions in a fixed order (#856). */
final class GroupsExportTest extends TestCase {
    private function exportGroups(): string {
        $zip = tempnam(sys_get_temp_dir(), 'chyrp');
        file_put_contents($zip, $this->admin()->post('/admin/?action=export', ['groups' => 'on', 'filter_groups' => ''])->body);
        $archive = new \ZipArchive();
        $this->assertTrue($archive->open($zip) === true, "The export isn't a zip.");
        $yaml = (string) $archive->getFromName('groups.yaml');
        $archive->close();
        unlink($zip);
        $this->assertStringContainsString('groups:', $yaml, 'The export has no groups.');
        return $yaml;
    }

    private function importGroups(string $yaml): void {
        $response = $this->admin()->post('/admin/?action=import_chyrp', [
            'hash' => $this->hash(), 'media_url' => '',
            'groups_file' => new \CURLStringFile($yaml, 'groups.yaml', 'text/yaml'),
        ]);
        $this->assertSame([], $response->phpErrors());
        $this->assertSame(302, $response->status, "The groups weren't imported.");
    }

    private function groupId(string $name): int {
        $this->assertSame(1, preg_match('~<option value="(\d+)"[^>]*>'.preg_quote($name, '~').'</option>~',
                                        $this->page($this->admin(), '/admin/?action=new_user')->body, $group),
                          "The group \"$name\" isn't there.");
        return (int) $group[1];
    }

    /** @return array{groups: array<string, string[]>, permissions: string[]} Each group's permissions, and the IDs of the list of permissions. */
    private static function lists(string $yaml): array {
        $lists = ['groups' => [], 'permissions' => []];
        $section = $group = null;
        foreach (explode("\n", $yaml) as $line)
            if (preg_match('~^(\w+):~', $line, $match))
                $section = $match[1];
            elseif ($section === 'groups' and preg_match('~^  (\S.*):(?: \[\])?$~', $line, $match))
                $lists['groups'][$group = $match[1]] = [];
            elseif ($section === 'groups' and $group !== null and preg_match('~^    - (.+)$~', $line, $match))
                $lists['groups'][$group][] = $match[1];
            elseif ($section === 'permissions' and preg_match('~^  (\w+):~', $line, $match))
                $lists['permissions'][] = $match[1];
        return $lists;
    }

    public function testTwoExportsAreTheSame(): void {
        $name = 'Chyrp test '.bin2hex(random_bytes(4));
        $permissions = ['view_site', 'edit_post', 'delete_page', 'change_settings', 'add_post'];
        $this->importGroups("---\ngroups:\n  $name:\n".implode('', array_map(fn($id) => "    - $id\n", $permissions)));
        $id = $this->groupId($name);

        try {
            $first = $this->exportGroups();
            $this->assertSame($first, $this->exportGroups(), 'Two exports of the same groups differ.');

            $lists = self::lists($first);
            $sorted = $permissions;
            sort($sorted, SORT_STRING);
            $this->assertSame($sorted, $lists['groups'][$name] ?? null, "The group's permissions aren't in order.");
            $this->assertContains('change_settings', $lists['permissions']);
            foreach (['permissions' => $lists['permissions']] + $lists['groups'] as $list => $ids) {
                $ordered = $ids;
                sort($ordered, SORT_STRING);
                $this->assertSame($ordered, $ids, "The permissions of \"$list\" aren't in order.");
            }

            $this->deleteGroup($id);
            $id = 0;
            $this->importGroups($first);
            $id = $this->groupId($name);
            $this->assertSame($first, $this->exportGroups(), "The imported groups aren't the same.");
        } finally {
            if ($id)
                $this->deleteGroup($id);
        }
    }
}
