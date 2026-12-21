<?php
/**
 * Extracts translatable strings into gettext .pot templates.
 * A PHP port of the old gettext.rb; `--all` replaces update_gettext.
 *
 *   php tools/gettext.php [directory] [--domain=NAME] [options]   writes one .pot to stdout
 *   php tools/gettext.php --all                                   regenerates every locale/en_US.pot
 *   (or: composer run gettext)
 *
 * Options (same as gettext.rb):
 *   --domain=NAME        Domain to scan for (a feather or module name, or "theme").
 *   --project=NAME       Project name for the header. Default: "Chyrp vX.Y" from CHYRP_VERSION.
 *   --maintainer=TEXT    "Name <email>" for the header. Default: "Chyrp <email@chyrp.net>".
 *   --copyright=TEXT     Copyright holder for the header. Default: "Arian Xhezairi and individual contributors".
 *   --exclude=a,b        Top-level paths to skip (relative to the directory).
 *   --keys=a,b           YAML keys whose values are translatable.
 *   --msgstr=TEXT        Fill every msgstr with TEXT (for testing translations).
 *
 * It finds __("..."), _f("...", ...), _p("...", "...", ...), Group::add_permission(id, "...")
 * in PHP, the translate / translate_plural filters in Twig, and the keys above in info.yaml files.
 */

# Same reporting level as Chyrp; warnings go to stderr so they can't end up in a .pot file.
error_reporting(E_ALL & ~E_DEPRECATED);
ini_set('display_errors', 'stderr');

define('STRING_RE', '(?s:"([^"\\\\]*(?:\\\\.[^"\\\\]*)*)"|\'([^\'\\\\]*(?:\\\\.[^\'\\\\]*)*)\')');

$root = dirname(__DIR__);

function chyrp_version($root) {
    if (!preg_match('/define\(\'CHYRP_VERSION\', *["\']([^"\']+)["\']\)/', file_get_contents($root.'/includes/common.php'), $m)) {
        fwrite(STDERR, "Couldn't read CHYRP_VERSION from includes/common.php.\n");
        exit(1);
    }
    return $m[1];
}

$options = array('project'    => 'Chyrp v'.implode('.', array_slice(explode('.', chyrp_version($root)), 0, 2)),
                 'maintainer' => 'Chyrp <email@chyrp.net>',
                 'copyright'  => 'Arian Xhezairi and individual contributors',
                 'domain'     => null,
                 'msgstr'     => '',
                 'exclude'    => array('.git', 'modules', 'lib', 'feathers', 'themes', 'config.yaml.php',
                                       'node_modules', 'vendor', '.ddev', 'tools', 'tests', 'dist'),
                 'keys'       => array('name', 'description', 'plural', 'notifications', 'confirm'));

$start = null;
$all = false;
$args = array_slice($argv, 1);
while ($args) {
    $arg = array_shift($args);
    if ($arg === '-h' or $arg === '--help') {
        echo preg_replace('/^ ?\* ?/m', '', substr(file_get_contents(__FILE__), 8, strpos(file_get_contents(__FILE__), '*/') - 8)), "\n";
        exit(0);
    } elseif ($arg === '--all') {
        $all = true;
    } elseif (preg_match('/^--(project|maintainer|copyright|domain|msgstr|exclude|keys)(?:=(.*))?$/s', $arg, $m)) {
        $value = isset($m[2]) ? $m[2] : array_shift($args);
        $options[$m[1]] = in_array($m[1], array('exclude', 'keys')) ? explode(',', $value) : $value;
    } elseif (substr($arg, 0, 2) === '--') {
        fwrite(STDERR, "Unknown option: $arg\n");
        exit(1);
    } else {
        $start = $arg;
    }
}

class Gettext {
    private $options;
    private $start;
    private $files = array();
    private $translations = array();
    private $domain;
    private $twig_domain;
    private $twig_arg_domain;

    public function __construct($start, $options) {
        $this->start = $start;
        $this->options = $options;
        $domain = $options['domain'];
        $quoted = ($domain === null) ? '' : '["\']'.preg_quote($domain, '/').'["\']';
        $this->domain = ($domain === null) ? '' : ', '.$quoted;
        $this->twig_domain = ($domain === null or $domain === 'theme') ? '' : '\('.$quoted.'\)';
        $this->twig_arg_domain = ($domain === null or $domain === 'theme') ? '' : ', '.$quoted;
    }

    public function run() {
        $this->find($this->start);
        $this->scan();
        return $this->pofile();
    }

    # Depth-first walk with sorted entries, like Ruby's Find.find.
    private function find($path) {
        $cleaned = preg_replace('/\.\//', '', $path, 1);

        if (is_dir($path)) {
            if (in_array($cleaned, $this->options['exclude']))
                return;
            if (is_link($path) and $path !== $this->start)
                return;
            $entries = array_diff(scandir($path), array('.', '..'));
            sort($entries, SORT_STRING);
            foreach ($entries as $entry)
                $this->find(rtrim($path, '/').'/'.$entry);
            return;
        }

        if (!preg_match('/\.(php|twig|yaml)/', $path))
            return;

        $s = STRING_RE;
        $content = file_get_contents($path);
        if (preg_match("/(__|_f|_p)\(($s){$this->domain}\)/", $content) or
            preg_match("/Group::add_permission\(([^,]+), ($s)\)/", $content) or
            preg_match("/($s)\s*\|\s*translate{$this->twig_domain}/", $content) or
            preg_match("/($s)\s*\|\s*translate_plural\(($s),\s*.*?{$this->domain}\)\s*\|\s*format\(.*?\)/", $content) or
            preg_match('/\.yaml/', $path))
            $this->files[] = array($cleaned, $path);
    }

    private function scan() {
        $s = STRING_RE;
        # pattern, group of msgid, group of plural (or 0), php-format?
        $patterns = array(array("/__\(($s){$this->domain}\)/", 1, 0, false),
                          array("/Group::add_permission\(([^,]+), ($s)\)/", 2, 0, false),
                          array("/_f\(($s), .*?{$this->domain}\)/", 1, 0, true),
                          array("/_p\(($s), ($s), .*?{$this->domain}\)/", 1, 4, true),
                          array("/[\s\{\(]($s)\s*\|\s*translate(?!_plural){$this->twig_domain}(?!\s*\|\s*format)/", 1, 0, false),
                          array("/[\s\{\(]($s)\s*\|\s*translate(?!_plural){$this->twig_domain}\s*\|\s*format\(.*?\).*?/", 1, 0, true),
                          array("/[\s\{\(]($s)\s*\|\s*translate_plural\(($s),.*?{$this->twig_arg_domain}\)\s*\|\s*format\(.*?\)/", 1, 4, true));

        foreach ($this->files as $file) {
            list($cleaned, $path) = $file;

            if (preg_match('/\.yaml$/', basename($path))) {
                $this->scan_yaml($path, $cleaned);
                continue;
            }

            # Lines keep their trailing newline, as with Ruby's IO#gets.
            $lines = preg_split("/(?<=\n)/", file_get_contents($path), -1, PREG_SPLIT_NO_EMPTY);
            foreach ($lines as $index => $line)
                foreach ($patterns as $pattern) {
                    list($regex, $id_group, $plural_group, $filter) = $pattern;
                    if (!preg_match_all($regex, $line, $matches, PREG_SET_ORDER))
                        continue;
                    foreach ($matches as $match)
                        $this->add($match[$id_group], $cleaned.':'.($index + 1), $filter,
                                   $plural_group ? $match[$plural_group] : false);
                }
        }
    }

    private function scan_yaml($path, $cleaned) {
        $info = YAML::load(file_get_contents($path));
        if (!is_array($info))
            return;

        $counter = 0;
        foreach ($info as $key => $value) {
            $counter++;
            if (!in_array($key, $this->options['keys'], true))
                continue;

            if (is_string($value))
                $this->add('"'.str_replace('"', '\"', $value).'"', $cleaned.':'.$counter, false, false);

            if (is_array($value))
                foreach ($value as $item) {
                    if (is_string($item))
                        $this->add('"'.str_replace('"', '\"', $item).'"', $cleaned.':'.$counter, false, false);
                    $counter++;
                }
        }
    }

    private function add($msgid, $place, $filter, $plural) {
        $msgid = $this->po_string($msgid);
        if ($plural !== false)
            $plural = $this->po_string($plural);

        if (!isset($this->translations[$msgid]))
            $this->translations[$msgid] = array('places' => array($place), 'filter' => $filter, 'plural' => $plural);
        elseif (!in_array($place, $this->translations[$msgid]['places'], true))
            $this->translations[$msgid]['places'][] = $place;
    }

    private function po_string($literal) {
        if ($literal === '' or $literal[0] !== "'")
            return $literal;

        $value = strtr(substr($literal, 1, -1), array('\\\\' => '\\', "\\'" => "'"));
        return '"'.addcslashes($value, '"\\').'"';
    }

    private function pofile() {
        $project = $this->options['project'];
        $maintainer = $this->options['maintainer'];
        $msgstr = $this->options['msgstr'];
        $now = new DateTime('now', new DateTimeZone('UTC'));

        $out  = "# $project Translation File.\n";
        $out .= '# Copyright (C) '.$now->format('Y').' '.$this->options['copyright']."\n";
        $out .= "# This file is distributed under the same license as the $project package.\n";
        $out .= "# FIRST AUTHOR <EMAIL@ADDRESS>, YEAR.\n";
        $out .= "#\n";
        $out .= "#, fuzzy\n";
        $out .= "msgid \"\"\n";
        $out .= "msgstr \"\"\n";
        $out .= "\"Project-Id-Version: $project\\n\"\n";
        $out .= '"Report-Msgid-Bugs-To: '.preg_replace('/[^<]+ <([^>]+)>/', '\\1', $maintainer)."\\n\"\n";
        $out .= '"POT-Creation-Date: '.$now->format('Y-m-d H:i')."+0000\\n\"\n";
        $out .= "\"PO-Revision-Date: YEAR-MO-DA HO:MI+ZONE\\n\"\n";
        $out .= "\"Last-Translator: FIRST LAST <EMAIL@EXAMPLE.COM>\\n\"\n";
        $out .= "\"Language-Team: LANGUAGE <EMAIL@EXAMPLE.COM>\\n\"\n";
        $out .= "\"MIME-Version: 1.0\\n\"\n";
        $out .= "\"Content-Type: text/plain; charset=CHARSET\\n\"\n";
        $out .= "\"Content-Transfer-Encoding: 8bit\\n\"\n";
        $out .= "\"Plural-Forms: nplurals=INTEGER; plural=EXPRESSION;\\n\"\n";
        $out .= "\n";

        $body = '';
        foreach ($this->translations as $text => $attr) {
            foreach ($attr['places'] as $place)
                $body .= "#: $place\n";
            if ($attr['filter'])
                $body .= "#, php-format\n";
            $body .= "msgid $text\n";
            if ($attr['plural'] !== false) {
                $body .= "msgid_plural {$attr['plural']}\n";
                $body .= "msgstr[0] \"$msgstr\"\n";
                $body .= "msgstr[1] \"$msgstr\"\n";
            } else {
                $body .= "msgstr \"$msgstr\"\n";
            }
            $body .= "\n";
        }

        # Ruby's puts adds a final newline unless there is one.
        return $out.(substr($body, -1) === "\n" ? $body : $body."\n");
    }
}

define('INCLUDES_DIR', $root.'/includes');
require_once INCLUDES_DIR.'/lib/YAML.php';

if (!$all) {
    $gettext = new Gettext($start === null ? '.' : $start, $options);
    echo $gettext->run();
    exit(0);
}

# --all: core plus every feather, module and theme that has a locale/ folder.
chdir($root);
$targets = array(array('.', null, 'includes/locale/en_US.pot'));
foreach (array('feathers', 'modules', 'themes') as $type)
    foreach (glob("$type/*/locale", GLOB_ONLYDIR) as $locale) {
        $dir = dirname($locale);
        $targets[] = array("./$dir/", $type === 'themes' ? 'theme' : basename($dir), "$locale/en_US.pot");
    }

foreach ($targets as $target) {
    list($dir, $domain, $file) = $target;
    $gettext = new Gettext($dir, array_merge($options, array('domain' => $domain)));
    file_put_contents($file, $gettext->run());
    printf("%-46s %4d strings\n", $file, substr_count(file_get_contents($file), "\nmsgid ") - 1);
}
