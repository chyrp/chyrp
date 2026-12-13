<?php
/**
 * Checks (or fixes) the quoting rule from STYLE in Chyrp's own PHP files:
 * single quotes for every string that doesn't interpolate a variable or
 * need an escape sequence such as \n.
 *
 *   php tools/style.php [--fix] [path ...]       (or: composer run style)
 *   php tools/style.php --diff=REF [--fix]        only lines added since REF (for CI)
 *
 * Strings containing a single quote are left in double quotes, so they
 * don't need escaping.
 *
 * Without --fix it only reports, and exits with 1 if anything was found.
 * With --diff it checks only the lines added since REF (git diff REF), so
 * older code keeps its quoting until its lines change.
 * Only files tracked by git are checked; third-party code is skipped.
 */

$root = dirname(__DIR__);
chdir($root);

$skip = array(
    'includes/lib/', 'includes/class/Twig/', 'includes/class/Twig.php',
    'modules/dropbox/lib/', 'modules/comments/lib/', 'feathers/video/lib/',
);

$fix = false;
$diff = null;
$paths = array();
foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--fix')
        $fix = true;
    elseif (preg_match('/^--diff=(.+)$/', $arg, $m))
        $diff = $m[1];
    elseif ($arg === '-h' or $arg === '--help') {
        echo "Usage: php tools/style.php [--fix] [path ...]\n       php tools/style.php --diff=REF [--fix]\n";
        exit(0);
    } else
        $paths[] = $arg;
}

function checked_file($file) {
    global $skip;
    if (pathinfo($file, PATHINFO_EXTENSION) !== 'php')
        return false;
    foreach ($skip as $prefix)
        if (strpos($file, $prefix) === 0)
            return false;
    return true;
}

/**
 * Function: single_quoted
 * Returns a double-quoted string literal rewritten in single quotes, or null
 * if it needs double quotes (an escape sequence or a single quote inside).
 */
function single_quoted($literal) {
    $body = substr($literal, 1, -1);
    if (strpos($body, "'") !== false)
        return null;

    $result = '';
    $length = strlen($body);
    for ($i = 0; $i < $length; $i++) {
        if ($body[$i] !== '\\') {
            $result.= $body[$i];
            continue;
        }

        $next = ($i + 1 < $length) ? $body[$i + 1] : '';
        if ($next === '\\') {
            $result.= '\\\\';
            $i++;
        } elseif ($next === '"' or $next === '$') {
            $result.= $next;
            $i++;
        } elseif ($next !== '' and strpos('nrtvef01234567xu', $next) !== false)
            return null;
        else
            $result.= '\\';
    }

    $single = "'".$result."'";
    return (eval('return '.$literal.';') === eval('return '.$single.';')) ? $single : null;
}

function added_lines($ref) {
    $lines = array();
    $file = null;
    $line = 0;
    foreach (explode("\n", (string) shell_exec('git diff -U0 --no-color --no-ext-diff '.escapeshellarg($ref).' --')) as $row) {
        if (preg_match('~^\+\+\+ (?:b/(.*)|/dev/null)$~', $row, $m)) {
            $file = isset($m[1]) ? $m[1] : null;
        } elseif (preg_match('/^@@ -\S+ \+(\d+)/', $row, $m)) {
            $line = (int) $m[1];
        } elseif ($file !== null and substr($row, 0, 1) === '+' and substr($row, 0, 3) !== '+++') {
            $lines[$file][$line] = true;
            $line++;
        }
    }
    return $lines;
}

if ($diff !== null) {
    exec('git rev-parse --verify --quiet '.escapeshellarg($diff.'^{commit}'), $out, $status);
    if ($status !== 0) {
        fwrite(STDERR, "Unknown git revision: $diff\n");
        exit(2);
    }
    $added = added_lines($diff);
    $files = array_keys($added);
} else {
    $command = 'git ls-files -z';
    foreach ($paths as $path)
        $command.= ' '.escapeshellarg($path);
    $files = array_filter(explode("\0", (string) shell_exec($command)));
}

$problems = 0;
$changed = 0;

foreach ($files as $file) {
    if (!checked_file($file) or !is_file($file))
        continue;

    $tokens = token_get_all(file_get_contents($file));
    $output = '';
    $found = 0;

    foreach ($tokens as $token) {
        if (!is_array($token)) {
            $output.= $token;
            continue;
        }

        list($type, $text, $line) = $token;
        if ($type === T_CONSTANT_ENCAPSED_STRING and $text[0] === '"' and
            ($diff === null or isset($added[$file][$line])) and
            ($single = single_quoted($text)) !== null) {
            $found++;
            if ($fix)
                $text = $single;
            else
                printf("%s:%d: use single quotes: %s\n", $file, $line, (strlen($text) > 70 ? substr($text, 0, 67).'...' : $text));
        }

        $output.= $text;
    }

    if (!$found)
        continue;

    $problems+= $found;

    if ($fix) {
        file_put_contents($file, $output);
        $changed++;
        printf("fixed %s (%d string%s)\n", $file, $found, $found == 1 ? '' : 's');
    }
}

$scope = ($diff === null) ? '' : " in lines added since $diff";
$again = ($diff === null) ? 'composer run style -- --fix' : "composer run style -- --diff=$diff --fix";

if ($fix)
    printf("%d file%s fixed.\n", $changed, $changed == 1 ? '' : 's');
elseif ($problems) {
    printf("\n%d string%s could use single quotes%s. Run `%s` to fix them.\n", $problems, $problems == 1 ? '' : 's', $scope, $again);
    exit(1);
} else
    echo "No style issues$scope.\n";
