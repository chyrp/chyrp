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
 * A line whose exact text was removed elsewhere in the same diff counts as
 * moved, not added.
 * Only files tracked by git are checked; third-party and generated code is skipped.
 */

$root = dirname(__DIR__);
chdir($root);

$extensions = array('php', 'js', 'css', 'twig');

# Third-party or generated code: not ours to reformat.
$skip = array('includes/lib/jquery.js', 'includes/lib/plugins.js', 'includes/lib/tiptap/', 'includes/lib/packages/',
              'includes/lib/gettext/', 'includes/lib/ixr.php', 'includes/lib/PasswordHash.php', 'includes/lib/YAML',
              'includes/lib/flexnav/', 'includes/lib/zip.php', 'includes/lib/twig/',
              'modules/comments/lib/', 'modules/theme_editor/lib/codemirror/');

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
    $hunk = false;
    $added = array();
    $removed = array();
    foreach (explode("\n", (string) shell_exec('git -c core.quotepath=off diff -U0 --no-color --no-ext-diff --find-renames --src-prefix=a/ --dst-prefix=b/ '.escapeshellarg($diff).' --')) as $row) {
        if (strpos($row, 'diff --git ') === 0) {
            $file = null;
            $hunk = false;
        } elseif (!$hunk and preg_match('~^\+\+\+ (?:b/(.*)|/dev/null)$~', $row, $m)) {
            $file = isset($m[1]) ? $m[1] : null;
        } elseif (preg_match('/^@@ -\S+ \+(\d+)/', $row, $m)) {
            $line = (int) $m[1];
            $hunk = true;
        } elseif ($hunk and substr($row, 0, 1) === '-') {
            $removed[substr($row, 1)] = ($removed[substr($row, 1)] ?? 0) + 1;
        } elseif ($hunk and $file !== null and substr($row, 0, 1) === '+') {
            $added[] = array($file, $line, substr($row, 1));
            $line++;
        }
    }

    $problems = 0;
    foreach ($added as list($file, $line, $text)) {
        if (!empty($removed[$text])) {
            $removed[$text]--;
            continue;
        }
        if (checked_file($file))
            foreach (line_problems($text) as $problem) {
                printf("%s:%d: %s\n", $file, $line, $problem);
                $problems++;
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
