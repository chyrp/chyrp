<?php
    require_once "common.php";

    raise_memory_limit('48M');

    if (!function_exists("gd_info"))
        exit("GD not installed; image cannot be resized.");

    $gd_info = gd_info();
    $gd_version = (substr_count(strtolower($gd_info["GD Version"]), "2.")) ? 2 : 1 ;

    $quality = min(max((int) fallback($_GET['quality'], 80), 0), 100);
    $max_width = max((int) fallback($_GET['max_width'], 0), 0);
    $max_height = max((int) fallback($_GET['max_height'], 0), 0);
    $cached = (!isset($_GET['no_cache']) or $_GET['no_cache'] == 'false');
    $requested = rtrim((string) fallback($_GET['file'], ''));
    $uploads = realpath(MAIN_DIR.$config->uploads_path);
    $local = (strpos($requested, '://') === false and strpos($requested, "\0") === false and
              !preg_match('~^[/\\\\]{2}~', $requested));
    $filename = $local ? realpath($requested) : false ;

    if ($uploads === false or $filename === false or !is_file($filename) or
        strpos($filename, $uploads.DIRECTORY_SEPARATOR) !== 0)
        display_error("Image Not Found");

    $relative = str_replace(DIRECTORY_SEPARATOR, '/', substr($filename, strlen($uploads) + 1));

    function display_error($string) {
        global $max_width;
        $thumbnail = imagecreatetruecolor($max_width ? min($max_width, 1000) : 100, 18);
        imagestring($thumbnail, 1, 5, 5, $string, imagecolorallocate($thumbnail, 255, 255, 255));
        header("Content-type: image/png");
        header("Content-Disposition: inline; filename=error.png");
        imagepng($thumbnail);
        exit;
    }

    $size = @getimagesize($filename);
    if (!$size)
        display_error('Unsupported image type.');

    list($original_width, $original_height, $type, $attr) = $size;

    $extensions = array(IMAGETYPE_GIF => 'gif', IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_BMP => 'bmp',
                        IMAGETYPE_WEBP => 'webp');
    if (!isset($extensions[$type]) or $original_width < 1 or $original_height < 1)
        display_error('Unsupported image type.');

    $extension = $extensions[$type];

    if (isset($_GET['square'])) {
        $max_width = $max_width ?: $max_height;
        $max_height = $max_height ?: $max_width;
    }

    $original_url = $config->chyrp_url.$config->uploads_path.str_replace('%2F', '/', rawurlencode($relative));

    # If it's already below the maximum, just redirect to it.
    if ((!$max_width or $original_width <= $max_width) and (!$max_height or $original_height <= $max_height)) {
        header('Location: '.$original_url);
        exit;
    }

    $crop_x = 0;
    $crop_y = 0;

    # Determine the final size of the thumbnail. Only squares up to 2000 pixels can be enlarged.
    if (isset($_GET['square'])) {
        $side = min($original_width, $original_height);
        $crop_x = (int) ceil(($original_width - $side) / 2);
        $crop_y = (int) ceil(($original_height - $side) / 2);
        $largest = max($side, min(max($original_width, $original_height), 2000));
        $original_width = $original_height = $side;
        $new_width = min($max_width, $largest);
        $new_height = min($max_height, $largest);
    } elseif ($max_width and (!$max_height or $max_width / $original_width <= $max_height / $original_height)) {
        $new_width = $max_width;
        $new_height = max((int) ($max_width / $original_width * $original_height), 1);
    } else {
        $new_width = max((int) ($max_height / $original_height * $original_width), 1);
        $new_height = $max_height;
    }

    $cache_prefix = 'thumb_'.md5(strtolower($relative)).'_';
    $cache_filename = $cache_prefix.md5($relative.'x'.$new_width.'x'.$new_height.'x'.$quality.(isset($_GET['square']) ? 'square' : '')).'.'.$extension;
    $cache_file = INCLUDES_DIR.'/caches/'.$cache_filename;

    # Serve a cache if it exists and the original image has not changed.
    if ($cached and file_exists($cache_file) and filemtime($cache_file) > filemtime($filename)) {
        header("Last-Modified: ".gmdate('D, d M Y H:i:s', filemtime($cache_file)).' GMT');
        header("Content-type: image/".($extension == "jpg" ? "jpeg" : $extension));
        header("Cache-Control: public");
        header("Expires: ".date("r", strtotime("+30 days")));
        header("Content-Disposition: inline; filename=".$cache_filename);
        readfile($cache_file);
        exit;
    }

    # Verify that the image is able to be thumbnailed, and prepare variables used later in the script.
    switch ($type) {
        case IMAGETYPE_GIF:
            $image = imagecreatefromgif($filename);
            $done = (function_exists("imagegif")) ? "imagegif" : "imagejpeg" ;
            $mime = (function_exists("imagegif")) ? "image/gif" : "image/jpeg" ;
            break;

        case IMAGETYPE_JPEG:
            $image = imagecreatefromjpeg($filename);
            $done = "imagejpeg";
            $mime = "image/jpeg";
            break;

        case IMAGETYPE_PNG:
            $image = imagecreatefrompng($filename);
            $done = "imagepng";
            $mime = "image/png";
            break;

        case IMAGETYPE_BMP:
            $image = imagecreatefromwbmp($filename);
            $done = "imagewbmp";
            $mime = "image/bmp";
            break;

        case IMAGETYPE_WEBP:
            # GD can't read animated images, and can be built without WebP. Browsers show the original.
            $image = function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($filename) : false ;
            if (!$image) {
                header('Location: '.$original_url);
                exit;
            }

            $done = 'imagewebp';
            $mime = 'image/webp';
            break;

        default:
            display_error("Unsupported image type.");
            break;
    }

    if (!$image)
        display_error("Image could not be created.");

    # Decide what functions to use.
    $create = ($gd_version == 2) ? "imagecreatetruecolor" : "imagecreate" ;
    $copy = ($gd_version == 2 and $original_width < 4096) ? "imagecopyresampled" : "imagecopyresized" ;

    # Create the final resized image.
    $thumbnail = $create($new_width, $new_height);

    if ($done == 'imagepng' or $done == 'imagewebp')
        imagealphablending($thumbnail, false);

    $copy($thumbnail, $image, 0, 0, $crop_x, $crop_y, $new_width, $new_height, $original_width, $original_height);

    header("Last-Modified: ".gmdate("D, d M Y H:i:s", filemtime($filename))." GMT");
    header("Content-type: ".$mime);
    header('Content-Disposition: inline; filename='.basename($filename));

    if ($done == 'imagepng' or $done == 'imagewebp')
        imagesavealpha($thumbnail, true);

    # Generate the cache image, and keep the newest 50 of each image.
    if ($cached and is_writable(INCLUDES_DIR.'/caches')) {
        $stored = array();
        $folder = @opendir(INCLUDES_DIR.'/caches');
        while ($folder and ($file = readdir($folder)) !== false)
            if (strpos($file, $cache_prefix) === 0 and $file != $cache_filename)
                $stored[$file] = (int) @filemtime(INCLUDES_DIR.'/caches/'.$file);

        asort($stored);
        foreach (array_slice(array_keys($stored), 0, max(count($stored) - 49, 0)) as $file)
            @unlink(INCLUDES_DIR.'/caches/'.$file);

        store_file($cache_file, function($file) use ($done, $thumbnail, $quality) {
            return ($done == 'imagejpeg' or $done == 'imagewebp') ? $done($thumbnail, $file, $quality) : $done($thumbnail, $file) ;
        });
    }

    # Serve the image.
    if ($done == 'imagejpeg' or $done == 'imagewebp')
        $done($thumbnail, null, $quality);
    else
        $done($thumbnail);

    # Clear memory.
    imagedestroy($image);
    imagedestroy($thumbnail);
