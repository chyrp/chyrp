<?php
/**
 * Checks (or fixes) whitespace in Chyrp's own source files.
 * Replaces the old sanitize.py.
 *
 *   php tools/whitespace.php [--fix] [path ...]      (or: composer run whitespace)
 *
 * Rules, as before:
 *   - no spaces or tabs at the end of a line;
 *   - no tab after spaces in indentation (the tab becomes four spaces).
 *
 * Without --fix it only reports, and exits with 1 if anything was found.
 * Only files tracked by git are checked; third-party and generated code is skipped.
 */

$root = dirname(__DIR__);
chdir($root);

$extensions = array("php", "js", "css", "twig");

# Third-party or generated code: not ours to reformat.
$skip = array(
    "includes/lib/jquery.js", "includes/lib/plugins.js", "includes/lib/tiptap/", "includes/lib/packages/",
    "includes/lib/gettext/", "includes/lib/ixr.php", "includes/lib/PasswordHash.php", "includes/lib/YAML",
    "includes/lib/flexnav/", "includes/lib/zip.php", "includes/class/Twig/",
    "modules/dropbox/lib/", "modules/comments/lib/", "feathers/audio/jplayer/", "feathers/video/lib/",
);

$fix = false;
$paths = array();
foreach (array_slice($argv, 1) as $arg) {
    if ($arg === "--fix")
        $fix = true;
    elseif ($arg === "-h" or $arg === "--help") {
        echo "Usage: php tools/whitespace.php [--fix] [path ...]\n";
        exit(0);
    } else
        $paths[] = $arg;
}

$command = "git ls-files -z";
foreach ($paths as $path)
    $command .= " ".escapeshellarg($path);
$files = array_filter(explode("\0", (string) shell_exec($command)));

$problems = 0;
$changed = 0;

foreach ($files as $file) {
    if (!in_array(pathinfo($file, PATHINFO_EXTENSION), $extensions))
        continue;
    foreach ($skip as $prefix)
        if (strpos($file, $prefix) === 0)
            continue 2;
    if (!is_file($file))
        continue;

    $source = file_get_contents($file);
    $lines = explode("\n", $source);
    $found = array();

    foreach ($lines as $number => $line) {
        $text = rtrim($line, "\r");
        if (preg_match("/[ \t]+$/", $text))
            $found[] = sprintf("%s:%d: whitespace at end of line", $file, $number + 1);
        if (preg_match("/^[ \t]* +\t/", $text))
            $found[] = sprintf("%s:%d: tab after spaces in indentation", $file, $number + 1);
    }

    if (!$found)
        continue;

    $problems += count($found);

    if ($fix) {
        $fixed = preg_replace("/[ \t]+(?=\r?\n|$)/", "", $source);
        do {
            $before = $fixed;
            $fixed = preg_replace("/^([ \t]* +)\t/m", "\\1    ", $fixed);
        } while ($fixed !== $before);
        file_put_contents($file, $fixed);
        $changed++;
        echo "fixed $file (".count($found)." issues)\n";
    } else {
        echo implode("\n", $found), "\n";
    }
}

if ($fix)
    printf("%d file%s fixed.\n", $changed, $changed == 1 ? "" : "s");
elseif ($problems) {
    printf("\n%d whitespace issue%s. Run `composer run whitespace -- --fix` to fix them.\n", $problems, $problems == 1 ? "" : "s");
    exit(1);
} else
    echo "No whitespace issues.\n";
