<?php
    /**
     * File: Helpers: Uploads
     * Uploaded files.
     */

    /**
     * Function: unique_filename
     * Makes a given filename unique for the uploads directory.
     *
     * Parameters:
     *     $name - The name to check.
     *     $path - Path to check in.
     *     $num - Number suffix from which to start increasing if the filename exists.
     *
     * Returns:
     *     A unique version of the given $name.
     */
    function unique_filename($name, $path = "", $num = 2) {
        $path = rtrim($path, "/");
        if (!file_exists(MAIN_DIR.Config::current()->uploads_path.$path."/".$name))
            return $name;

        $name = explode(".", $name);

        # Handle common double extensions
        if (count($name) > 2)
            foreach (array('tar.gz', 'tar.bz', 'tar.bz2') as $extension) {
                list($first, $second) = explode('.', $extension);
                $file_first =& $name[count($name) - 2];
                if ($file_first == $first and end($name) == $second) {
                    $file_first = $first.'.'.$second;
                    array_pop($name);
                }
            }

        $ext = (count($name) > 1) ? '.'.array_pop($name) : '' ;

        $try = implode(".", $name)."-".$num.$ext;
        if (!file_exists(MAIN_DIR.Config::current()->uploads_path.$path."/".$try))
            return $try;

        return unique_filename(implode(".", $name).$ext, $path, $num + 1);
    }

    /**
     * Function: upload
     * Moves an uploaded file to the uploads directory.
     *
     * Parameters:
     *     $file - The $_FILES value.
     *     $extension - An array of valid extensions (case-insensitive).
     *     $path - A sub-folder in the uploads directory (optional).
     *     $put - Use copy() instead of move_uploaded_file()?
     *
     * Returns:
     *     The resulting filename from the upload.
     */
    function upload($file, $extension = null, $path = "", $put = false) {
        $file_split = explode(".", $file['name']);
        $path = rtrim($path, "/");
        $dir = MAIN_DIR.Config::current()->uploads_path.$path;

        if (!file_exists($dir))
            mkdir($dir, 0777, true);

        $has_ext = (count($file_split) > 1);
        $original_ext = $has_ext ? end($file_split) : '' ;

        # Handle common double extensions
        if (count($file_split) > 2)
            foreach (array('tar.gz', 'tar.bz', 'tar.bz2') as $ext) {
                list($first, $second) = explode('.', $ext);
                $file_first =& $file_split[count($file_split) - 2];
                if ($file_first == $first and end($file_split) == $second) {
                    $file_first = $first.'.'.$second;
                    array_pop($file_split);
                }
            }

        $file_ext = $has_ext ? end($file_split) : '' ;

        if (is_executable_extension($file_ext) or is_executable_extension($original_ext))
            error(__('Invalid Extension'), __("Files of this type can't be uploaded."), array(), 400);

        if (is_array($extension)) {
            if (!in_array(strtolower($file_ext), $extension) and !in_array(strtolower($original_ext), $extension)) {
                $list = "";
                for ($i = 0; $i < count($extension); $i++) {
                    $comma = "";
                    if (($i + 1) != count($extension)) $comma = ", ";
                    if (($i + 2) == count($extension)) $comma = ", and ";
                    $list.= "<code>*.".$extension[$i]."</code>".$comma;
                }
                error(__('Invalid Extension'), _f('Only %s files are accepted.', array($list)), array(), 400);
            }
        } elseif (isset($extension) and
                  strtolower($file_ext) != strtolower($extension) and
                  strtolower($original_ext) != strtolower($extension))
            error(__('Invalid Extension'), _f('Only %s files are supported.', array('*.'.$extension)), array(), 400);

        if ($has_ext)
            array_pop($file_split);

        $file_clean = sanitize(implode('.', $file_split), false);
        $file_clean = oneof($file_clean, 'file').($file_ext === '' ? '' : '.'.$file_ext);
        $filename = unique_filename($file_clean, $path);

        $message = __("Couldn't upload file. CHMOD <code>".str_replace(MAIN_DIR.'/', '', $dir)."</code> to 777 and try again. If this problem persists, it's probably timing out; in which case, you must contact your system administrator to increase the maximum POST and upload sizes.");

        if ($put) {
            if (!@copy($file['tmp_name'], $dir."/".$filename))
                error(__("Error"), $message);
        } elseif (!@move_uploaded_file($file['tmp_name'], $dir."/".$filename))
            error(__("Error"), $message);

        return ($path ? $path."/".$filename : $filename);
    }

    /**
     * Function: upload_from_url
     * Copy a file from a specified URL to their upload directory.
     *
     * Parameters:
     *     $url - The URL to copy.
     *     $extension - An array of valid extensions (case-insensitive). Defaults to images, audio, video and PDF.
     *     $path - A sub-folder in the uploads directory (optional).
     *
     * Returns:
     *     The file's name in the uploads directory, or false if it couldn't be copied from a public web address.
     *
     * See Also:
     *     <upload>
     */
    function upload_from_url($url, $extension = null, $path = "") {
        if (!isset($extension)) {
            $extension = array('jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp',
                               'mp3', 'm4a', 'ogg', 'oga', 'mp4', 'm4v', 'webm', 'mov', 'pdf');
            if (!in_array(strtolower(pathinfo((string) parse_url($url, PHP_URL_PATH), PATHINFO_EXTENSION)), $extension))
                return false;
        }

        $content = get_public_remote($url);
        if ($content === false)
            return false;

        $file = tempnam(getcwd()."/tmp", "chyrp");
        file_put_contents($file, $content);

        $fake_file = array("name" => basename(parse_url($url, PHP_URL_PATH)),
                           "tmp_name" => $file);

        return upload($fake_file, $extension, $path, true);
    }

    /**
     * Function: is_executable_extension
     * Checks whether a file extension is one web servers run as code or read as configuration.
     *
     * Parameters:
     *     $extension - The extension, without the dot.
     */
    function is_executable_extension($extension) {
        return is_string($extension) and
               (bool) preg_match('/^(php\d*|pht|phtm|phtml|phar|phps|pgif|shtml|shtm|stm|cgi|fcgi|pl|py|rb|sh|asp|aspx|asa|cer|ashx|asmx|jsp|config|htaccess|htpasswd|ini)$/i', trim($extension));
    }

    /**
     * Function: is_upload_name
     * Checks that a file name names a file directly inside the uploads directory.
     *
     * Parameters:
     *     $name - The file name.
     *
     * Returns:
     *     @true@ for a plain file name, @false@ for anything with a directory part,
     *     an empty name, a name starting with a dot, or a value that isn't a string.
     */
    function is_upload_name($name) {
        return is_string($name) and $name !== '' and $name[0] !== '.' and
               strpbrk($name, "/\\\0") === false;
    }

    /**
     * Function: uploaded
     * Returns a URL to an uploaded file.
     *
     * Parameters:
     *     $file - Filename relative to the uploads directory.
     *     $url - Return the URL? If @false@, the file's path on the server is returned.
     */
    function uploaded($file, $url = true) {
        if (empty($file))
            return "";

        $config = Config::current();
        return ($url ? $config->chyrp_url.$config->uploads_path.$file : MAIN_DIR.$config->uploads_path.$file);
    }

    /**
     * Function: delete_dir
     * Deletes a folder and everything in it. Links are removed, not followed.
     *
     * Parameters:
     *     $dir - The folder to delete.
     *
     * Returns:
     *     Whether the folder was deleted.
     */
    function delete_dir($dir): bool {
        if (is_link($dir) or !is_dir($dir))
            return false;

        $names = scandir($dir);

        if ($names === false)
            return false;

        foreach (array_diff($names, array('.', '..')) as $name) {
            $path = rtrim($dir, '/\\').DIRECTORY_SEPARATOR.$name;

            if (is_dir($path) and !is_link($path))
                $deleted = delete_dir($path);
            else
                $deleted = unlink($path);

            if (!$deleted)
                return false;
        }

        return rmdir($dir);
    }

    /**
     * Function: store_file
     * Writes a file in one step, so that other requests find the whole file or none.
     *
     * Parameters:
     *     $path - The file to write.
     *     $write - A function that writes to the path it's given, and returns whether it could.
     *
     * Returns:
     *     Whether the file was stored.
     */
    function store_file($path, $write) {
        $temporary = dirname($path).'/new_'.bin2hex(random_bytes(16)).'.cache';

        if (@$write($temporary) and @rename($temporary, $path))
            return true;

        @unlink($temporary);
        return false;
    }

    /**
     * Function: raise_memory_limit
     * Raises PHP's memory limit if it's lower than the given one.
     *
     * Parameters:
     *     $limit - The limit to have at least, such as "20M".
     */
    function raise_memory_limit($limit) {
        $current = ini_parse_quantity((string) ini_get('memory_limit'));

        if ($current >= 0 and $current < ini_parse_quantity($limit))
            ini_set('memory_limit', $limit);
    }
