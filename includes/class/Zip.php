<?php
    /**
     * Class: Zip
     * Builds a zip file in memory. It doesn't need PHP's zip extension.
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
