<?php

namespace Chyrp\Tests;

/** Builds zip files whose entries can break the rules, for the tests of reading them. */
final class CraftedZip {
    /**
     * @param list<array{name: string, content: string, deflate?: bool, length?: int, crc?: int, flags?: int, attributes?: int}> $entries
     *     Each entry's name, content and, to break a rule, its stated size, CRC, flags or Unix attributes.
     * @param array{total?: int} $end The number of entries the end record states.
     */
    public static function build(array $entries, array $end = []): string {
        $parts = '';
        $directory = '';
        foreach ($entries as $entry) {
            $content = $entry['content'];
            $data = empty($entry['deflate']) ? $content : gzdeflate($content);
            $fields = pack('v3V4v2', 20, $entry['flags'] ?? 0, empty($entry['deflate']) ? 0 : 8, 0x5A210000,
                           $entry['crc'] ?? crc32($content), strlen($data), $entry['length'] ?? strlen($content),
                           strlen($entry['name']), 0);
            $directory .= "PK\x01\x02".pack('v', 0x0314).$fields.
                          pack('v3V2', 0, 0, 0, $entry['attributes'] ?? (0100644 << 16), strlen($parts)).$entry['name'];
            $parts .= "PK\x03\x04".$fields.$entry['name'].$data;
        }
        $total = $end['total'] ?? count($entries);
        return $parts.$directory."PK\x05\x06".pack('v4V2v', 0, 0, $total, $total, strlen($directory), strlen($parts), 0);
    }
}
