<?php
    /**
     * Class: Zip
     * Builds a zip file in memory and reads files from one. It doesn't need PHP's zip extension.
     *
     * See Also:
     *     <https://pkware.cachefly.net/webdocs/casestudies/APPNOTE.TXT>
     */
    class Zip {
        # Constant: MADE_BY
        # "Version made by": Unix, version 2.0 of the format.
        const MADE_BY = 0x0314;

        # Constant: ATTRIBUTES
        # External attributes on Unix: an ordinary file with the permissions 0644.
        const ATTRIBUTES = 0100644 << 16;

        # Constant: MAX_ENTRIES
        # The most files a zip file may hold to be read.
        const MAX_ENTRIES = 1000;

        # Array: $parts
        # The headers and contents of the files, in order.
        private $parts = array();

        # Array: $directory
        # The central directory's entries, by lowercase file name.
        private $directory = array();

        # Integer: $offset
        # Length of all the parts.
        private $offset = 0;

        # Integer: $size
        # Length of the finished zip file.
        private $size = 22;

        /**
         * Function: add
         * Adds a file. A name that's already taken gets a number: "posts.atom", "posts-2.atom".
         *
         * Parameters:
         *     $name - The file's name, with forward slashes between folders. Unsafe parts are removed or replaced.
         *     $content - The file's content. Anything that can't be read as text gives an empty file.
         *     $time - The file's timestamp. Defaults to now.
         *
         * Throws:
         *     A LengthException if the file would go over the format's limits (65,535 files, 4 GB).
         */
        public function add($name, $content, $time = null) {
            $name = $this->unique($this->clean((string) $name));
            $content = (is_scalar($content) or $content instanceof Stringable) ? (string) $content : '' ;
            $length = strlen($content);

            $data = $this->deflate($content);
            $deflated = (strlen($data) < $length);

            if (!$deflated)
                $data = $content;

            $packed = strlen($data);
            $size = $this->size + 76 + 2 * strlen($name) + $packed;

            if (count($this->directory) >= 0xFFFF or strlen($name) > 0xFFFF or max($length, $size) >= 0xFFFFFFFF)
                throw new LengthException('Too many or too large files for a zip file.');

            $fields = pack('v3V4v2',
                           $deflated ? 20 : 10,
                           preg_match('/[\x80-\xFF]/', $name) ? 0x0800 : 0,
                           $deflated ? 8 : 0,
                           $this->dos_time(isset($time) ? $time : time()),
                           crc32($content),
                           $packed,
                           $length,
                           strlen($name),
                           0);

            $this->directory[strtolower($name)] = "PK\x01\x02".pack('v', self::MADE_BY).$fields.pack('v3V2', 0, 0, 0, self::ATTRIBUTES, $this->offset).$name;
            array_push($this->parts, "PK\x03\x04".$fields.$name, $data);

            $this->offset+= 30 + strlen($name) + $packed;
            $this->size = $size;
        }

        /**
         * Function: contents
         * Returns the finished zip file.
         */
        public function contents() {
            $count = count($this->directory);
            $end = "PK\x05\x06".pack('v4V2v', 0, 0, $count, $count, $this->size - $this->offset - 22, $this->offset, 0);

            return implode('', array_merge($this->parts, $this->directory, array($end)));
        }

        /**
         * Function: read
         * Returns files from the top folder of a zip file by name, in memory, without unpacking the zip file.
         *
         * Parameters:
         *     $zip - The zip file's content.
         *     $names - The names of the files to read. Other files, and symbolic links, are skipped.
         *     $limit - The largest size in bytes that a file may have uncompressed.
         *
         * Returns:
         *     The contents by name. A name that the zip file doesn't hold is left out.
         *
         * Throws:
         *     A RuntimeException, with a message for the visitor, if the zip file can't be read.
         */
        public static function read($zip, $names, $limit) {
            $zip = (string) $zip;
            $length = strlen($zip);
            $damaged = __('The .zip file is damaged, or it isn\'t a zip file.');

            $tail = max(0, $length - 65557);
            $end = strrpos(substr($zip, $tail), "PK\x05\x06");

            if ($end === false)
                throw new RuntimeException($damaged);

            $end+= $tail;

            if ($end + 22 > $length)
                throw new RuntimeException($damaged);

            $directory = unpack('vdisk/vstart/vhere/vtotal/Vsize/Voffset/vcomment', substr($zip, $end + 4, 18));

            if ($directory['total'] == 0xFFFF or $directory['size'] == 0xFFFFFFFF or $directory['offset'] == 0xFFFFFFFF)
                throw new RuntimeException(__('The .zip file is in the Zip64 format, which can\'t be imported.'));

            if ($directory['disk'] != 0 or $directory['start'] != 0 or $directory['here'] != $directory['total'] or
                $end + 22 + $directory['comment'] != $length or $directory['offset'] + $directory['size'] > $end)
                throw new RuntimeException($damaged);

            if ($directory['total'] > self::MAX_ENTRIES)
                throw new RuntimeException(_f('The .zip file holds more than %d files.', array(self::MAX_ENTRIES)));

            $stop = $directory['offset'] + $directory['size'];
            $at = $directory['offset'];
            $found = array();

            for ($i = 0; $i < $directory['total']; $i++) {
                if ($at + 46 > $stop or substr($zip, $at, 4) !== "PK\x01\x02")
                    throw new RuntimeException($damaged);

                $entry = unpack('vmade/vneeds/vflags/vmethod/Vtime/Vcrc/Vpacked/Vlength/vname/vextra/vcomment/vdisk/vinternal/Vattributes/Vlocal',
                                substr($zip, $at + 4, 42));
                $name = substr($zip, $at + 46, $entry['name']);
                $at+= 46 + $entry['name'] + $entry['extra'] + $entry['comment'];

                if ($at > $stop)
                    throw new RuntimeException($damaged);

                if ($entry['flags'] & 0x41)
                    throw new RuntimeException(__('The .zip file is encrypted. Export the site again and import that file.'));

                if (!in_array($name, $names, true) or ($entry['made'] >> 8 == 3 and ($entry['attributes'] >> 16 & 0170000) == 0120000))
                    continue;

                if (isset($found[$name]))
                    throw new RuntimeException($damaged);

                if ($entry['packed'] == 0xFFFFFFFF or $entry['length'] == 0xFFFFFFFF or $entry['local'] == 0xFFFFFFFF)
                    throw new RuntimeException(__('The .zip file is in the Zip64 format, which can\'t be imported.'));

                if ($entry['method'] != 0 and $entry['method'] != 8)
                    throw new RuntimeException(_f('%s in the .zip file is compressed in a way that can\'t be read.', array($name)));

                if ($entry['length'] > $limit)
                    throw new RuntimeException(_f('%s in the .zip file is too large to import.', array($name)));

                if ($entry['method'] == 0 and $entry['packed'] != $entry['length'])
                    throw new RuntimeException($damaged);

                $found[$name] = $entry;
            }

            $files = array();

            foreach ($found as $name => $entry) {
                $local = $entry['local'];

                if ($local + 30 > $directory['offset'] or substr($zip, $local, 4) !== "PK\x03\x04")
                    throw new RuntimeException($damaged);

                $header = unpack('vname/vextra', substr($zip, $local + 26, 4));
                $start = $local + 30 + $header['name'] + $header['extra'];

                if (substr($zip, $local + 30, $header['name']) !== $name or $start + $entry['packed'] > $directory['offset'])
                    throw new RuntimeException($damaged);

                $content = substr($zip, $start, $entry['packed']);

                if ($entry['method'] == 8)
                    $content = self::inflate($content, $entry['length']);

                if ($content === false or strlen($content) != $entry['length'] or crc32($content) != $entry['crc'])
                    throw new RuntimeException($damaged);

                $files[$name] = $content;
            }

            return $files;
        }

        /**
         * Function: clean
         * Makes a file name safe to unpack on any system.
         *
         * Parameters:
         *     $name - The name to clean.
         */
        private function clean($name) {
            if (!preg_match('//u', $name))
                $name = preg_replace('/[\x80-\xFF]/', '_', $name);

            $name = preg_replace('/[\p{Cc}<>:"|?*]/u', '_', str_replace('\\', '/', $name));
            $name = implode('/', preg_grep('/[^. ]/', explode('/', $name)));

            return ($name === '') ? 'file' : $name ;
        }

        /**
         * Function: unique
         * Numbers a file name that's already in the zip file, in any letter case.
         *
         * Parameters:
         *     $name - The name to check.
         */
        private function unique($name) {
            $unique = $name;

            for ($i = 2; isset($this->directory[strtolower($unique)]); $i++)
                $unique = preg_replace('~(\.[^./]*)?$~', '-'.$i.'\\1', $name, 1);

            return $unique;
        }

        /**
         * Function: deflate
         * Compresses a file's content, in small steps to save memory.
         *
         * Parameters:
         *     $content - The content to compress.
         *
         * Returns:
         *     The compressed content, or the content itself without zlib.
         */
        private function deflate($content) {
            if (!function_exists('deflate_init'))
                return $content;

            $deflate = deflate_init(ZLIB_ENCODING_RAW);
            $data = '';

            for ($i = 0; $i < strlen($content); $i+= 65536)
                $data.= deflate_add($deflate, substr($content, $i, 65536), ZLIB_NO_FLUSH);

            $data.= deflate_add($deflate, '', ZLIB_FINISH);
            return $data;
        }

        /**
         * Function: inflate
         * Uncompresses a file's content in small steps, and stops once it grows beyond the size it should have.
         *
         * Parameters:
         *     $data - The compressed content.
         *     $length - The size the content should have.
         *
         * Returns:
         *     The content, or false if it isn't valid or grows beyond $length.
         *
         * Throws:
         *     A RuntimeException if PHP has no zlib.
         */
        private static function inflate($data, $length) {
            if (!function_exists('inflate_init'))
                throw new RuntimeException(__('This server can\'t read compressed .zip files. Unzip it and choose the files instead.'));

            $inflate = inflate_init(ZLIB_ENCODING_RAW);
            $content = '';
            $i = 0;

            do {
                $chunk = substr($data, $i, 4096);
                $i+= 4096;
                $added = @inflate_add($inflate, $chunk, ($i >= strlen($data)) ? ZLIB_FINISH : ZLIB_SYNC_FLUSH);

                if ($added === false)
                    return false;

                $content.= $added;

                if (strlen($content) > $length)
                    return false;
            } while ($i < strlen($data));

            return $content;
        }

        /**
         * Function: dos_time
         * Returns a timestamp as an MS-DOS date and time, from 1980 to 2107 and in steps of two seconds.
         *
         * Parameters:
         *     $time - The timestamp to convert.
         */
        private function dos_time($time) {
            $date = min(max(date('YmdHis', $time), '19800101000000'), '21071231235959');
            list($year, $month, $day, $hour, $minute, $second) = sscanf($date, '%4d%2d%2d%2d%2d%2d');

            return ($year - 1980) << 25 | $month << 21 | $day << 16 | $hour << 11 | $minute << 5 | $second >> 1;
        }
    }
