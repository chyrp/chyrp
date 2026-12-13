<?php
/**
 * Lists every trigger call and filter in Chyrp's code, and where it is used.
 * A PHP port of the old triggers.rb.
 *
 *   php tools/triggers.php [directory] [--exclude=a,b]     prints the list
 *   php tools/triggers.php --write                         regenerates triggers_list
 *   (or: composer run triggers)
 *
 * It finds $trigger->call("name", ...), Trigger::current()->filter($target, "name", ...)
 * and ${ trigger.call("name", ...) } in PHP and Twig files.
 */

error_reporting(E_ALL & ~E_DEPRECATED);
ini_set('display_errors', 'stderr');

$root = dirname(__DIR__);
$exclude = array('.git', 'modules', 'lib', 'feathers', 'themes', 'config.yaml.php',
                 'node_modules', 'vendor', '.ddev', 'tools', 'dist');
$start = null;
$write = false;

$args = array_slice($argv, 1);
while ($args) {
    $arg = array_shift($args);
    if ($arg === '-h' or $arg === '--help') {
        echo "Usage: php tools/triggers.php [directory] [--exclude=a,b] [--write]\n";
        exit(0);
    } elseif ($arg === '--write') {
        $write = true;
    } elseif (preg_match('/^--exclude(?:=(.*))?$/', $arg, $m)) {
        $exclude = explode(',', isset($m[1]) ? $m[1] : array_shift($args));
    } elseif (substr($arg, 0, 2) === '--') {
        fwrite(STDERR, "Unknown option: $arg\n");
        exit(1);
    } else {
        $start = $arg;
    }
}

class Triggers {
    private $start;
    private $exclude;
    private $files = array();
    private $calls = array();
    private $filters = array();

    public function __construct($start, $exclude) {
        $this->start = $start;
        $this->exclude = $exclude;
    }

    public function run() {
        $this->find($this->start);
        $this->scan();
        return $this->output();
    }

    # Depth-first walk with sorted entries, like Ruby's Find.find.
    private function find($path) {
        $cleaned = preg_replace('/\.\//', '', $path, 1);

        if (is_dir($path)) {
            if (in_array($cleaned, $this->exclude))
                return;
            if (is_link($path) and $path !== $this->start)
                return;
            $entries = array_diff(scandir($path), array('.', '..'));
            sort($entries, SORT_STRING);
            foreach ($entries as $entry)
                $this->find(rtrim($path, '/').'/'.$entry);
            return;
        }

        if (!preg_match('/\.(php|twig)/', $path))
            return;

        $content = file_get_contents($path);
        if (preg_match('/(\$trigger|Trigger::current\(\))->call\(["\']([^"\']+)["\'](.*?)\)/', $content) or
            preg_match('/(\$trigger|Trigger::current\(\))->filter\(([^,]+), ?["\']([^"\']+)["\'](.*?)\)/', $content) or
            preg_match('/\$\{ ?trigger\.call\("[^"]+"(, ?(.+))?\) ?\}/', $content))
            $this->files[] = array($cleaned, $path);
    }

    private function scan() {
        $flags = PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL;

        foreach ($this->files as $file) {
            list($cleaned, $path) = $file;
            $lines = preg_split("/(?<=\n)/", file_get_contents($path), -1, PREG_SPLIT_NO_EMPTY);

            foreach ($lines as $index => $line) {
                $place = $cleaned.':'.($index + 1);
                # So that [^"]+ doesn't stop at escaped quotes.
                $line = str_replace('\\"', '{QUOTE}', $line);

                if (preg_match_all('/(\$trigger|Trigger::current\(\))->call\(["\']([^"\']+)["\'](, ?(.+))?\)/', $line, $matches, $flags))
                    foreach ($matches as $m)
                        $this->add($this->calls, $m[2], $place, array('arguments' => $m[4]));

                if (preg_match_all('/(\$trigger|Trigger::current\(\))->filter\(([^,]+), ?["\']([^"\']+)["\'](, ?(.+))?\)/', $line, $matches, $flags))
                    foreach ($matches as $m)
                        $this->add($this->filters, $m[3], $place, array('target' => $m[2], 'arguments' => $m[5]));

                if (preg_match_all('/\$\{ ?trigger\.call\("([^"]+)"(, ?(.+))?\) ?\}/', $line, $matches, $flags))
                    foreach ($matches as $m)
                        $this->add($this->calls, $m[1], $place, array('arguments' => $m[3]));
            }
        }
    }

    private function add(&$list, $name, $place, $details) {
        if (!isset($list[$name]))
            $list[$name] = array_merge(array('places' => array($place)), $details);
        elseif (!in_array($place, $list[$name]['places'], true))
            $list[$name]['places'][] = $place;
    }

    private function section($title, $list, $with_target) {
        $out = "==============================================\n $title\n==============================================";
        foreach ($list as $name => $trigger) {
            $out .= "\n\n".$name."\n".str_repeat('-', strlen($name))."\n";
            if ($with_target)
                $out .= "Target:\n\t".$trigger['target']."\n";
            $out .= "Called from:\n";
            foreach ($trigger['places'] as $place)
                $out .= "\t".implode(' on line ', explode(':', $place))."\n";
            if ($trigger['arguments'] !== null)
                $out .= "Arguments:\n\t".$trigger['arguments']."\n";
        }
        return $out;
    }

    private function output() {
        $calls = $this->section('Trigger Calls', $this->calls, false);
        $filters = $this->section('Trigger Filters', $this->filters, true);
        # Matches the Ruby script's puts/print sequence exactly.
        return $calls."\n\n\n".$filters;
    }
}

if ($write) {
    chdir($root);
    $triggers = new Triggers('.', $exclude);
    file_put_contents('triggers_list', $triggers->run());
    echo "Wrote triggers_list\n";
} else {
    $triggers = new Triggers($start === null ? '.' : $start, $exclude);
    echo $triggers->run();
}
