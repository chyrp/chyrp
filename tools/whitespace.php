<?php
/**
 * Checks (or fixes) whitespace in Chyrp's own source files.
 * Replaces the old sanitize.py.
 *
 *   php tools/whitespace.php [--fix] [path ...]      (or: composer run whitespace)
 *   php tools/whitespace.php --diff=REF               only lines added since REF (for CI)
 *
 * Rules, as before:
 *   - no spaces or tabs at the end of a line;
 *   - no tab after spaces in indentation (the tab becomes four spaces).
 *
 * Without --fix it only reports, and exits with 1 if anything was found.
 * With --diff it checks only the lines added since REF (git diff REF), so
 * existing problems in old code don't block a change that touches the file.
 * Only files tracked by git are checked; third-party and generated code is skipped.
 */

$root = dirname(__DIR__);
chdir($root);

$extensions = array('php', 'js', 'css', 'twig');

# Third-party or generated code: not ours to reformat.
$skip = array('includes/lib/jquery.js', 'includes/lib/plugins.js', 'includes/lib/tiptap/', 'includes/lib/packages/',
              'includes/lib/gettext/', 'includes/lib/ixr.php', 'includes/lib/PasswordHash.php', 'includes/lib/YAML',
              'includes/lib/flexnav/', 'includes/lib/zip.php', 'includes/class/Twig/',
              'modules/dropbox/lib/', 'modules/comments/lib/', 'feathers/video/lib/');

$fix = false;
$diff = null;
$paths = array();
foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--fix')
        $fix = true;
    elseif (preg_match('/^--diff=(.+)$/', $arg, $m))
        $diff = $m[1];
    elseif ($arg === '-h' or $arg === '--help') {
        echo "Usage: php tools/whitespace.php [--fix] [path ...]\n       php tools/whitespace.php --diff=REF\n";
        exit(0);
    } else
        $paths[] = $arg;
}

function checked_file($file) {
    global $extensions, $skip;
    if (!in_array(pathinfo($file, PATHINFO_EXTENSION), $extensions))
        return false;
    foreach ($skip as $prefix)
        if (strpos($file, $prefix) === 0)
            return false;
    return true;
}

function line_problems($text) {
    $text = rtrim($text, "\r");
    $found = array();
    if (preg_match("/[ \t]+$/", $text))
        $found[] = 'whitespace at end of line';
    if (preg_match("/^[ \t]* +\t/", $text))
        $found[] = 'tab after spaces in indentation';
    return $found;
}

if ($diff !== null) {
    if ($fix) {
        fwrite(STDERR, "--fix can't be combined with --diff.\n");
        exit(2);
    }
    exec('git rev-parse --verify --quiet '.escapeshellarg($diff.'^{commit}'), $out, $status);
    if ($status !== 0) {
        fwrite(STDERR, "Unknown git revision: $diff\n");
        exit(2);
    }

    $file = null;
    $line = 0;
    $problems = 0;
    foreach (explode("\n", (string) shell_exec('git -c core.quotepath=off diff -U0 --no-color --no-ext-diff --no-renames --src-prefix=a/ --dst-prefix=b/ '.escapeshellarg($diff).' --')) as $row) {
        if (strpos($row, 'diff --git ') === 0) {
            $file = null;
        } elseif (preg_match('~^\+\+\+ (?:b/(.*)|/dev/null)$~', $row, $m)) {
            $file = isset($m[1]) ? $m[1] : null;
        } elseif (preg_match('/^@@ -\S+ \+(\d+)/', $row, $m)) {
            $line = (int) $m[1];
        } elseif ($file !== null and substr($row, 0, 1) === '+' and substr($row, 0, 3) !== '+++') {
            if (checked_file($file))
                foreach (line_problems(substr($row, 1)) as $problem) {
                    printf("%s:%d: %s\n", $file, $line, $problem);
                    $problems++;
                }
            $line++;
        }
    }

    if ($problems) {
        printf("\n%d whitespace issue%s in lines added since %s.\n", $problems, $problems == 1 ? '' : 's', $diff);
        exit(1);
    }
    echo "No whitespace issues in lines added since $diff.\n";
    exit(0);
}

$command = 'git ls-files -z';
foreach ($paths as $path)
    $command .= ' '.escapeshellarg($path);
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
            $found[] = sprintf('%s:%d: whitespace at end of line', $file, $number + 1);
        if (preg_match("/^[ \t]* +\t/", $text))
            $found[] = sprintf('%s:%d: tab after spaces in indentation', $file, $number + 1);
    }

    if (!$found)
        continue;

    $problems += count($found);

    if ($fix) {
        $fixed = preg_replace("/[ \t]+(?=\r?\n|$)/", '', $source);
        do {
            $before = $fixed;
            $fixed = preg_replace("/^([ \t]* +)\t/m", '\\1    ', $fixed);
        } while ($fixed !== $before);
        file_put_contents($file, $fixed);
        $changed++;
        echo "fixed $file (".count($found)." issues)\n";
    } else {
        echo implode("\n", $found), "\n";
    }
}

if ($fix)
    printf("%d file%s fixed.\n", $changed, $changed == 1 ? '' : 's');
elseif ($problems) {
    printf("\n%d whitespace issue%s. Run `composer run whitespace -- --fix` to fix them.\n", $problems, $problems == 1 ? '' : 's');
    exit(1);
} else
    echo "No whitespace issues.\n";
