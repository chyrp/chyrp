<?php
/**
 * Checks (or fixes) Chyrp's own PHP files against STYLE.
 *
 *   php tools/style.php [--fix] [--rules=a,b] [path ...]   (or: composer run style)
 *   php tools/style.php --diff=REF [--fix] [--rules=a,b]    only lines added since REF (for CI)
 *
 * Rules:
 *   quotes     single quotes unless a string interpolates or needs an escape (fixed by --fix)
 *   tabs       indent with spaces, not tabs (fixed by --fix)
 *   braces     opening braces on the same line as their declaration (fixed by --fix)
 *   comments   # for comments, not // (fixed by --fix)
 *   spaces     no space just inside parentheses or before a comma, one after it (fixed by --fix)
 *   arrays     a multi-line array() starts on its first line, with the other items under it (fixed by --fix)
 *   names      snake_case for functions and variables; methods may use halfCamelCase
 *   shortcuts  no braces around a single statement in if, else, for, foreach and while
 *
 * STYLE's other guidance (what comments say, globals, how many variables)
 * needs judgement and is left to review.
 *
 * Without --fix it only reports, and exits with 1 if anything was found.
 * With --fix it fixes what it can and reports the rest.
 * With --diff it checks only the lines added since REF (git diff REF), so
 * older code keeps its style until its lines change.
 * A line whose exact text was removed elsewhere in the same diff counts as
 * moved, not added.
 * Only files tracked by git are checked; third-party code is skipped.
 */

$root = dirname(__DIR__);
chdir($root);

$skip = array('includes/lib/', 'modules/comments/lib/', 'modules/theme_editor/lib/');

$messages = array('quotes' => 'use single quotes',
                  'tabs' => 'indent with spaces, not tabs',
                  'braces' => 'put the opening brace on the same line',
                  'comments' => 'use # for comments',
                  'spaces' => 'no space inside parentheses or before a comma, one after it',
                  'arrays' => 'start a multi-line array() on its first line and line the items up under it',
                  'names' => 'use snake_case',
                  'shortcuts' => 'leave out the braces around a single statement');

$fix = false;
$diff = null;
$rules = array_keys($messages);
$paths = array();
foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--fix')
        $fix = true;
    elseif (preg_match('/^--diff=(.+)$/', $arg, $m))
        $diff = $m[1];
    elseif (preg_match('/^--rules=(.+)$/', $arg, $m))
        $rules = array_values(array_intersect(array_keys($messages), explode(',', $m[1])));
    elseif ($arg === '-h' or $arg === '--help') {
        echo "Usage: php tools/style.php [--fix] [--rules=a,b] [path ...]\n       php tools/style.php --diff=REF [--fix] [--rules=a,b]\n";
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

/**
 * Function: tokens
 * Tokenizes PHP source into arrays of type, text, line and column.
 */
function tokens($source) {
    $tokens = array();
    $line = 1;
    $column = 0;
    foreach (token_get_all($source) as $token) {
        list($type, $text) = is_array($token) ? array($token[0], $token[1]) : array($token, $token);
        $tokens[] = array('type' => $type, 'text' => $text, 'line' => $line, 'column' => $column);
        $newlines = substr_count($text, "\n");
        if ($newlines) {
            $line+= $newlines;
            $column = strlen($text) - strrpos($text, "\n") - 1;
        } else
            $column+= strlen($text);
    }
    return $tokens;
}

function ignorable($token) {
    return in_array($token['type'], array(T_WHITESPACE, T_COMMENT, T_DOC_COMMENT), true);
}

function next_code($tokens, $i) {
    for ($i++; isset($tokens[$i]); $i++)
        if (!ignorable($tokens[$i]))
            return $i;
    return null;
}

function previous_code($tokens, $i) {
    for ($i--; $i >= 0; $i--)
        if (!ignorable($tokens[$i]))
            return $i;
    return null;
}

function opens($type) {
    return in_array($type, array('(', '[', '{', T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES), true);
}

function closes($type) {
    return in_array($type, array(')', ']', '}'), true);
}

function closing($tokens, $i) {
    $depth = 0;
    for (; isset($tokens[$i]); $i++) {
        if (opens($tokens[$i]['type']))
            $depth++;
        elseif (closes($tokens[$i]['type']) and --$depth === 0)
            return $i;
    }
    return null;
}

function opening($tokens, $i) {
    $depth = 0;
    for (; $i >= 0; $i--) {
        if (closes($tokens[$i]['type']))
            $depth++;
        elseif (opens($tokens[$i]['type']) and --$depth === 0)
            return $i;
    }
    return null;
}

function starts_line($tokens, $i) {
    return $i > 0 and $tokens[$i - 1]['type'] === T_WHITESPACE and strpos($tokens[$i - 1]['text'], "\n") !== false;
}

/**
 * Function: block
 * Returns the opening and closing brace of the block after the control
 * structure keyword at $i, and whether it holds a single simple statement.
 */
function block($tokens, $i) {
    $j = next_code($tokens, $i);
    if ($j !== null and $tokens[$j]['type'] === '(') {
        $j = closing($tokens, $j);
        $j = ($j === null) ? null : next_code($tokens, $j);
    }
    if ($j === null or $tokens[$j]['type'] !== '{' or ($end = closing($tokens, $j)) === null)
        return null;

    $statements = 0;
    $depth = 0;
    for ($k = $j + 1; $k < $end; $k++) {
        $type = $tokens[$k]['type'];
        if (in_array($type, array(T_INLINE_HTML, T_OPEN_TAG, T_OPEN_TAG_WITH_ECHO, T_CLOSE_TAG, T_COMMENT, T_DOC_COMMENT), true) or
            ($depth === 0 and in_array($type, array('{', T_IF, T_FOREACH, T_FOR, T_WHILE, T_DO, T_SWITCH, T_TRY), true)))
            return array($j, $end, false);
        if (opens($type))
            $depth++;
        elseif (closes($type))
            $depth--;
        elseif ($type === ';' and $depth === 0)
            $statements++;
    }
    return array($j, $end, $statements === 1);
}

/**
 * Function: problems
 * Returns the STYLE problems in PHP source as arrays of line, rule, and the
 * index and new text of the token that fixes it (if it can be fixed).
 */
function problems($source, $rules) {
    $tokens = tokens($source);
    $found = array();
    $classes = array();
    $depth = 0;
    $check = array_flip($rules);
    $supers = array('$GLOBALS', '$_GET', '$_POST', '$_SERVER', '$_SESSION', '$_COOKIE', '$_FILES', '$_REQUEST', '$_ENV');

    foreach ($tokens as $i => $token) {
        $type = $token['type'];
        $text = $token['text'];
        $next = isset($tokens[$i + 1]) ? $tokens[$i + 1] : null;

        if (opens($type) and $type !== '(' and $type !== '[')
            $depth++;
        elseif ($type === '}') {
            $depth--;
            if ($classes and end($classes) === $depth)
                array_pop($classes);
        }

        if (in_array($type, array(T_CLASS, T_INTERFACE, T_TRAIT), true) and
            ($n = next_code($tokens, $i)) !== null and $tokens[$n]['type'] === T_STRING)
            $classes[] = $depth;

        if (isset($check['quotes']) and $type === T_CONSTANT_ENCAPSED_STRING and $text[0] === '"' and
            ($single = single_quoted($text)) !== null)
            $found[] = array($token['line'], 'quotes', $i, $single);

        if (isset($check['tabs']) and in_array($type, array(T_WHITESPACE, T_COMMENT, T_DOC_COMMENT, T_OPEN_TAG), true) and
            preg_match_all('/\n[ \t]*\t/', $text, $matches, PREG_OFFSET_CAPTURE)) {
            $spaced = preg_replace_callback('/\n[ \t]+/', function ($m) {
                return str_replace("\t", '    ', $m[0]);
            }, $text);
            foreach ($matches[0] as $match)
                $found[] = array($token['line'] + substr_count(substr($text, 0, $match[1] + 1), "\n"), 'tabs', $i, $spaced);
        }

        if (isset($check['braces']) and $type === '{' and starts_line($tokens, $i)) {
            $joinable = ($i > 1 and !in_array($tokens[$i - 2]['type'], array(T_COMMENT, T_DOC_COMMENT, T_OPEN_TAG), true));
            $found[] = array($token['line'], 'braces', $joinable ? $i - 1 : null, ' ');
        }

        if (isset($check['comments']) and $type === T_COMMENT and substr($text, 0, 2) === '//')
            $found[] = array($token['line'], 'comments', $i, '#'.substr($text, 2));

        if (isset($check['spaces'])) {
            $inline = function ($t) {
                return $t and $t['type'] === T_WHITESPACE and strpos($t['text'], "\n") === false;
            };
            if ($type === '(' and $inline($next) and isset($tokens[$i + 2]) and
                !in_array($tokens[$i + 2]['type'], array(T_COMMENT, T_DOC_COMMENT), true) and
                strpos($tokens[$i + 2]['text'], "\n") !== 0)
                $found[] = array($token['line'], 'spaces', $i + 1, '');
            if ($inline($token) and $next and in_array($next['type'], array(')', ','), true) and
                !starts_line($tokens, $i + 1) and !starts_line($tokens, $i) and $tokens[$i - 1]['type'] !== '(')
                $found[] = array($token['line'], 'spaces', $i, '');
            if ($type === ',' and $next and !in_array($next['type'], array(T_WHITESPACE, ')', ']'), true))
                $found[] = array($token['line'], 'spaces', $i, ', ');
        }

        if (isset($check['arrays']) and $type === T_ARRAY and ($open = next_code($tokens, $i)) !== null and
            $tokens[$open]['type'] === '(' and ($close = closing($tokens, $open)) !== null and
            $tokens[$close]['line'] > $token['line'] and ($first = next_code($tokens, $open)) !== null and $first !== $close) {
            if ($tokens[$first]['line'] !== $tokens[$open]['line'])
                $found[] = array($tokens[$first]['line'], 'arrays', null, null, $i);
            else {
                $level = 0;
                for ($k = $open + 1; $k < $close; $k++) {
                    $t = $tokens[$k]['type'];
                    if (opens($t))
                        $level++;
                    elseif (closes($t))
                        $level--;
                    elseif ($t === ',' and $level === 0 and ($item = next_code($tokens, $k)) !== null and $item < $close and
                            starts_line($tokens, $item) and $tokens[$item]['column'] !== $tokens[$first]['column'])
                        $found[] = array($tokens[$item]['line'], 'arrays', null, null, $i);
                }
            }
        }

        if (isset($check['names'])) {
            if ($type === T_FUNCTION and ($n = next_code($tokens, $i)) !== null and $tokens[$n]['type'] === T_STRING and
                !preg_match($classes ? '/^_{0,2}[a-z][a-zA-Z0-9_]*$/' : '/^[a-z][a-z0-9_]*$/', $tokens[$n]['text']))
                $found[] = array($tokens[$n]['line'], 'names', null, null);
            if ($type === T_VARIABLE and preg_match('/[A-Z]/', $text) and !in_array($text, $supers, true) and
                !(($p = previous_code($tokens, $i)) !== null and $tokens[$p]['type'] === T_DOUBLE_COLON))
                $found[] = array($token['line'], 'names', null, null);
        }

        if (isset($check['shortcuts']) and $type === T_IF and
            !(($p = previous_code($tokens, $i)) !== null and $tokens[$p]['type'] === T_ELSE)) {
            $branches = array();
            $k = $i;
            while (($b = block($tokens, $k)) !== null) {
                $branches[] = $b;
                $after = next_code($tokens, $b[1]);
                if ($after === null or !in_array($tokens[$after]['type'], array(T_ELSEIF, T_ELSE), true))
                    break;
                $k = $after;
                if ($tokens[$k]['type'] === T_ELSE and ($n = next_code($tokens, $k)) !== null and $tokens[$n]['type'] === T_IF)
                    $k = $n;
            }
            $single = (bool) $branches;
            foreach ($branches as $b)
                $single = $single && $b[2];
            if ($single)
                foreach ($branches as $b)
                    $found[] = array($tokens[$b[0]]['line'], 'shortcuts', null, null);
        }

        if (isset($check['shortcuts']) and in_array($type, array(T_FOREACH, T_FOR, T_WHILE), true) and
            !($type === T_WHILE and ($p = previous_code($tokens, $i)) !== null and $tokens[$p]['type'] === '}' and
              ($o = opening($tokens, $p)) !== null and ($d = previous_code($tokens, $o)) !== null and $tokens[$d]['type'] === T_DO) and
            ($b = block($tokens, $i)) !== null and $b[2])
            $found[] = array($tokens[$b[0]]['line'], 'shortcuts', null, null);
    }

    return array($tokens, $found);
}

/**
 * Function: apply
 * Returns the source with the fixes of the given problems applied.
 */
function apply($tokens, $problems) {
    $texts = array();
    foreach ($problems as $problem)
        if ($problem[2] !== null)
            $texts[$problem[2]] = $problem[3];

    $source = '';
    foreach ($tokens as $i => $token)
        $source.= isset($texts[$i]) ? $texts[$i] : $token['text'];
    return $source;
}

/**
 * Function: aligned_array
 * Returns the source with the array() at token $a laid out as STYLE asks:
 * the first item on the opening line, the others lined up under it, and the
 * closing parenthesis after the last item. Returns null if it can't be done
 * safely (a comment between the parenthesis and the first item).
 */
function aligned_array($tokens, $a) {
    $open = next_code($tokens, $a);
    $close = closing($tokens, $open);
    $first = next_code($tokens, $open);
    $texts = array();

    for ($k = $open + 1; $k < $first; $k++) {
        if ($tokens[$k]['type'] !== T_WHITESPACE)
            return null;
        $texts[$k] = '';
    }

    $target = $tokens[$open]['column'] + 1;
    $starts = array($first);
    $level = 0;
    for ($k = $open + 1; $k < $close; $k++) {
        $t = $tokens[$k]['type'];
        if (opens($t))
            $level++;
        elseif (closes($t))
            $level--;
        elseif ($t === ',' and $level === 0 and ($item = next_code($tokens, $k)) !== null and $item < $close)
            $starts[] = $item;
    }

    $shifts = array($tokens[$first]['line'] => $target - $tokens[$first]['column']);
    foreach (array_slice($starts, 1) as $item)
        if (starts_line($tokens, $item))
            $shifts[$tokens[$item]['line']] = $target - $tokens[$item]['column'];

    for ($k = $first; $k < $close; $k++) {
        $token = $tokens[$k];
        if ($token['type'] !== T_WHITESPACE or ($newline = strrpos($token['text'], "\n")) === false or $k + 1 >= $close)
            continue;
        $line = $token['line'] + substr_count($token['text'], "\n");
        $shift = null;
        foreach ($shifts as $from => $by)
            if ($from <= $line)
                $shift = $by;
        if (!$shift)
            continue;
        $indent = str_replace("\t", '    ', substr($token['text'], $newline + 1));
        $texts[$k] = substr($token['text'], 0, $newline + 1).str_repeat(' ', max(0, strlen($indent) + $shift));
    }

    if (starts_line($tokens, $close) and !in_array($tokens[$close - 2]['type'], array(T_COMMENT, T_DOC_COMMENT), true) and
        ($last = previous_code($tokens, $close)) !== null) {
        $texts[$close - 1] = '';
        if ($tokens[$last]['type'] === ',')
            $texts[$last] = '';
    }

    $source = '';
    foreach ($tokens as $k => $token)
        $source.= isset($texts[$k]) ? $texts[$k] : $token['text'];
    return $source;
}

/**
 * Function: fix_file
 * Fixes the problems on the selected lines of $file (all lines if $ref is
 * null) and returns how many it fixed.
 */
function fix_file($file, $rules, $ref) {
    $source = file_get_contents($file);
    $count = 0;

    list($tokens, $found) = problems($source, $rules);
    $lines = ($ref === null) ? null : added_lines($ref, $file);
    $fixes = array();
    foreach ($found as $problem)
        if ($problem[2] !== null and ($lines === null or isset($lines[$problem[0]])))
            $fixes[] = $problem;
    if ($fixes) {
        $source = apply($tokens, $fixes);
        $count+= count($fixes);
        write($file, $source);
    }

    if (in_array('arrays', $rules)) {
        $tried = array();
        for ($round = 0; $round < 1000; $round++) {
            $lines = ($ref === null) ? null : added_lines($ref, $file);
            list($tokens, $found) = problems($source, array('arrays'));
            $pick = null;
            foreach ($found as $problem) {
                $a = $problem[4];
                $key = $tokens[$a]['line'].':'.$tokens[$a]['column'];
                if (($lines === null or isset($lines[$problem[0]])) and !isset($tried[$key]) and
                    ($pick === null or $a > $pick))
                    $pick = $a;
            }
            if ($pick === null)
                break;
            $tried[$tokens[$pick]['line'].':'.$tokens[$pick]['column']] = true;
            $aligned = aligned_array($tokens, $pick);
            if ($aligned === null or $aligned === $source)
                continue;
            $source = $aligned;
            $count++;
            write($file, $source);
            $tried = array();
        }
    }

    return $count;
}

function write($file, $source) {
    if (file_put_contents($file, $source) === false) {
        fwrite(STDERR, "Couldn't write $file.\n");
        exit(2);
    }
}

function added_lines($ref, $path = null) {
    $lines = array();
    $file = null;
    $line = 0;
    $hunk = false;
    $added = array();
    $removed = array();
    $command = 'git -c core.quotepath=off diff -U0 --no-color --no-ext-diff --find-renames --src-prefix=a/ --dst-prefix=b/ '.escapeshellarg($ref).' --';
    foreach (explode("\n", (string) shell_exec($command)) as $row) {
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

    foreach ($added as list($file, $line, $text))
        if (!empty($removed[$text]))
            $removed[$text]--;
        else
            $lines[$file][$line] = true;

    return ($path === null) ? $lines : (isset($lines[$path]) ? $lines[$path] : array());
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

$remaining = 0;
$fixed = 0;
$changed = 0;

foreach ($files as $file) {
    if (!checked_file($file) or !is_file($file))
        continue;

    if ($fix and ($count = fix_file($file, $rules, $diff))) {
        $fixed+= $count;
        $changed++;
    }

    list(, $found) = problems(file_get_contents($file), $rules);
    if ($diff !== null) {
        $lines = $fix ? added_lines($diff, $file) : $added[$file];
        $found = array_filter($found, function ($problem) use ($lines) {
            return isset($lines[$problem[0]]);
        });
    }

    usort($found, function ($a, $b) {
        return $a[0] - $b[0];
    });

    foreach ($found as $problem) {
        printf("%s:%d: %s (%s)\n", $file, $problem[0], $messages[$problem[1]], $problem[1]);
        $remaining++;
    }
}

$scope = ($diff === null) ? '' : " in lines added since $diff";
$again = ($diff === null) ? 'composer run style -- --fix' : "composer run style -- --diff=$diff --fix";

if ($fix)
    printf("%d problem%s fixed in %d file%s.\n", $fixed, $fixed == 1 ? '' : 's', $changed, $changed == 1 ? '' : 's');

if ($remaining) {
    printf("\n%d style problem%s%s%s.\n", $remaining, $remaining == 1 ? '' : 's', $scope,
           $fix ? ' left to fix by hand' : ". Run `$again` to fix all but the names and shortcuts ones");
    exit(1);
}

if (!$fix)
    echo "No style problems$scope.\n";
