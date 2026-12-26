<?php
/**
 * Prints a site's settings, .htaccess file and database (each table's columns, indexes and rows) as JSON,
 * so that two sites, or one site at two moments, can be compared with diff.
 *
 * Usage: php tests/site-state.php <site folder> [--exact]
 *
 * Without --exact, what differs between two installs with the same answers is left out or replaced:
 * the site's address, the database's name, port and file, the security key, password hashes and dates.
 */

if (!isset($argv[1]) or !is_file($argv[1].'/includes/config.yaml.php')) {
    fwrite(STDERR, "Usage: php tests/site-state.php <site folder> [--exact]\n");
    exit(2);
}

define('INCLUDES_DIR', realpath($argv[1].'/includes'));
require INCLUDES_DIR.'/lib/YAML.php';

$exact = in_array('--exact', $argv);
$protection = "<?php header(\"Status: 403\"); exit(\"Access denied.\"); ?>\n";
$config = YAML::loadString(str_replace($protection, '', file_get_contents(INCLUDES_DIR.'/config.yaml.php')));
$sql = $config['sql'];
$prefix = (string) ($sql['prefix'] ?? '');
$url = $config['url'];

switch ($sql['adapter']) {
    case 'mysql':
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        $mysql = new mysqli($sql['host'], $sql['username'], $sql['password'], $sql['database'], $sql['port'] ?? null);
        $query = fn(string $query) => $mysql->query($query)->fetch_all(MYSQLI_ASSOC);
        $tables = array_map('current', $query('SHOW TABLES'));
        $columns = fn(string $table) => $query("SHOW COLUMNS FROM `$table`");
        $indexes = fn(string $table) => array_map(fn($index) => array_intersect_key($index, array_flip(['Key_name', 'Seq_in_index', 'Column_name', 'Non_unique', 'Sub_part', 'Index_type'])),
                                                  $query("SHOW INDEX FROM `$table`"));
        break;
    case 'pgsql':
    case 'sqlite':
        $dsn = ($sql['adapter'] == 'sqlite') ?
            'sqlite:'.$sql['database'] :
            'pgsql:host='.$sql['host'].';'.(isset($sql['port']) ? 'port='.$sql['port'].';' : '').'dbname='.$sql['database'];
        $db = new PDO($dsn, $sql['username'] ?? null, $sql['password'] ?? null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $query = fn(string $query, array $params = []) => (($statement = $db->prepare($query)) and $statement->execute($params)) ?
            $statement->fetchAll(PDO::FETCH_ASSOC) : [];

        if ($sql['adapter'] == 'sqlite') {
            $tables = array_column($query("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'"), 'name');
            $columns = fn(string $table) => $query("PRAGMA table_info(\"$table\")");
            $indexes = fn(string $table) => $query("SELECT name, sql FROM sqlite_master WHERE type = 'index' AND tbl_name = ?", [$table]);
        } else {
            $tables = array_column($query('SELECT tablename FROM pg_tables WHERE schemaname = current_schema()'), 'tablename');
            $columns = fn(string $table) => $query('SELECT column_name, data_type, character_maximum_length, is_nullable, column_default
                                                    FROM information_schema.columns
                                                    WHERE table_schema = current_schema() AND table_name = ? ORDER BY ordinal_position', [$table]);
            $indexes = fn(string $table) => $query('SELECT indexname, indexdef FROM pg_indexes
                                                    WHERE schemaname = current_schema() AND tablename = ?', [$table]);
        }
        break;
    default:
        fwrite(STDERR, "Unknown adapter: {$sql['adapter']}\n");
        exit(2);
}

$tables = array_filter($tables, fn($table) => str_starts_with($table, $prefix));
sort($tables);

function sorted(array $list): array {
    usort($list, fn($a, $b) => json_encode($a) <=> json_encode($b));
    return $list;
}

$state = [];
foreach ($tables as $table) {
    $rows = $query("SELECT * FROM ".($sql['adapter'] == 'mysql' ? "`$table`" : "\"$table\""));
    $indexed = $indexes($table);

    if (!$exact) {
        $name = substr($table, strlen($prefix));
        foreach ($rows as &$row)
            foreach ($row as $column => &$value)
                if ($name == 'users' and in_array($column, ['password', 'joined_at']) and $value !== null)
                    $value = "({$column})";
                elseif (is_string($value))
                    $value = str_replace($url, '{site url}', $value);
        unset($row, $value);
    }

    $state['tables'][substr($table, strlen($prefix))] = ['columns' => $columns($table),
                                                         'indexes' => sorted($indexed),
                                                         'rows' => sorted($rows)];
}

if (!$exact) {
    unset($config['sql']['database'], $config['sql']['port'], $config['secure_hashkey']);
    array_walk_recursive($config, function (&$value) use ($url) {
        if (is_string($value))
            $value = str_replace($url, '{site url}', $value);
    });
}

ksort($config);
$state = ['config' => $config,
          'htaccess' => @file_get_contents($argv[1].'/.htaccess')] + $state;

echo json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), "\n";
