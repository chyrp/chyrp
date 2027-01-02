<?php
/*
 * Fills a local development site with sample content from tools/seed/content.php:
 * every feather, the modules that work without outside services, pages, users,
 * categories, tags, comments, likes and attachments. For development only; never run it
 * against a live site.
 *
 *   php tools/seed.php            Refuses if the site already has posts.
 *   php tools/seed.php --fresh    Deletes all posts, pages, comments, likes,
 *                                 categories, attachments and sample users first.
 *   php tools/seed.php --date=2026-12-01
 *                                 Dates everything as if that day were today, so that every
 *                                 run with the same date writes the same dates and times.
 *                                 Scheduled posts get the day and time they would have then,
 *                                 but in the year 2999, so they're still ahead of the clock.
 *
 * With DDEV: ddev exec php tools/seed.php --fresh
 * The sample users (mara, teo, june, pieter) log in with SEED_PASSWORD.
 */

const SEED_PASSWORD = 'port-ellery';

const SEED_MODULES = array('markdown', 'smartypants', 'tags', 'categorize', 'comments', 'likes',
                           'paging', 'read_more', 'submission', 'theme_editor', 'attachments');

const SEED_CONFLICTS = array('textilize');

const SEED_AUTHOR_DENIED = array('add_group', 'edit_group', 'delete_group', 'add_user', 'edit_user', 'delete_user',
                                 'change_settings', 'toggle_extensions', 'edit_post', 'delete_post', 'edit_draft',
                                 'delete_draft', 'add_page', 'edit_page', 'delete_page', 'edit_comment',
                                 'delete_comment', 'manage_categorize', 'manage_attachments');

if (PHP_SAPI != 'cli')
    exit("Run this from the command line.\n");

$fresh = in_array('--fresh', $argv);
$content_phase = in_array('--content', $argv);
$date = date_option($argv);

$_SERVER += array('REQUEST_URI' => '/',
                  'SCRIPT_NAME' => '/tools/seed.php',
                  'REQUEST_METHOD' => 'GET',
                  'HTTP_HOST' => 'localhost',
                  'HTTP_USER_AGENT' => 'Chyrp seed',
                  'HTTP_REFERER' => '',
                  'REMOTE_ADDR' => '127.0.0.1');

chdir(dirname(__DIR__));
require dirname(__DIR__).'/includes/common.php';
Route::current(MainController::current());
register_shutdown_function('session_abort');

function say($message) {
    fwrite(STDOUT, $message."\n");
}

function fail($message) {
    fwrite(STDERR, 'seed: '.$message."\n");
    exit(1);
}

function date_option($arguments) {
    $date = null;

    foreach (array_slice($arguments, 1) as $argument)
        if (strpos($argument, '--date') === 0) {
            if (!preg_match('/^--date=(([0-9]{4})-([0-9]{2})-([0-9]{2}))$/D', $argument, $match) or
                !checkdate((int) $match[3], (int) $match[4], (int) $match[2]))
                fail('give the date as --date=YYYY-MM-DD, such as --date=2026-12-01.');

            $date = $match[1];
        }

    return $date;
}

function seed_time($when, $year = null) {
    global $date;

    if (!isset($date))
        return strtotime($when);

    return strtotime($when, strtotime((isset($year) ? $year.substr($date, 4) : $date).' 12:00'));
}

function table_exists($table) {
    $sql = SQL::current();
    $params = array(':table' => ($sql->prefix ?? '').$table);

    if ($sql->adapter == 'sqlite')
        return (bool) $sql->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name = :table", $params)->fetchColumn();

    if ($sql->adapter == 'pgsql')
        return (bool) $sql->query('SELECT tablename FROM pg_tables WHERE schemaname = current_schema() AND tablename = :table',
                                  $params)->fetchColumn();

    return (bool) $sql->query('SHOW TABLES LIKE :table', $params)->fetchColumn();
}

function enable_extension($type, $name) {
    $config = Config::current();
    $list = ($type == 'module') ? 'enabled_modules' : 'enabled_feathers';
    $dir = ($type == 'module') ? MODULES_DIR : FEATHERS_DIR;

    if (in_array($name, $config->$list))
        return false;

    require_once $dir.'/'.$name.'/'.$name.'.php';
    $class = camelize($name);

    if (method_exists($class, '__install'))
        call_user_func(array($class, '__install'));

    $config->set($list, array_merge($config->$list, array($name)));
    return true;
}

function setup($fresh) {
    $config = Config::current();
    $sql = SQL::current();

    if (!$fresh and $sql->count('posts'))
        fail('the site already has posts. Run with --fresh to delete all content first.');

    $conflicting = array_intersect($config->enabled_modules, SEED_CONFLICTS);
    if (!empty($conflicting))
        $config->set('enabled_modules', array_values(array_diff($config->enabled_modules, SEED_CONFLICTS)));

    $feathers = array();
    foreach (glob(FEATHERS_DIR.'/*/info.yaml') as $info)
        if (enable_extension('feather', basename(dirname($info))))
            $feathers[] = basename(dirname($info));

    $modules = array();
    foreach (SEED_MODULES as $module)
        if (enable_extension('module', $module))
            $modules[] = $module;

    say('Feathers enabled: '.(empty($feathers) ? '(all were already)' : implode(', ', $feathers)));
    say('Modules enabled: '.(empty($modules) ? '(all were already)' : implode(', ', $modules)));
    if (!empty($conflicting))
        say('Modules disabled (they conflict with Markdown): '.implode(', ', $conflicting));

    $config->set('allow_nested_comments', true);
    $config->set('send_pingbacks', false);

    if (!$fresh)
        return;

    foreach (array('posts', 'post_attributes', 'pages', 'comments', 'likes', 'categorize', 'attachments') as $table)
        if (table_exists($table))
            $sql->query('DELETE FROM __'.$table);

    $content = require __DIR__.'/seed/content.php';
    foreach (array_keys($content['users']) as $login)
        $sql->delete('users', array('login' => $login));

    $author = $sql->select('groups', 'id', array('name' => 'Author'))->fetchColumn();
    if ($author) {
        $sql->delete('permissions', array('group_id' => $author));
        $sql->delete('groups', array('id' => $author));
    }

    foreach (array_merge(glob(MAIN_DIR.$config->uploads_path.'seed-*'), glob(MAIN_DIR.$config->uploads_path.'attachments/seed-*')) as $file)
        unlink($file);

    say('Deleted the existing posts, pages, comments, likes, categories, attachments and sample users.');
}

function author_group() {
    $sql = SQL::current();
    $id = $sql->select('groups', 'id', array('name' => 'Author'))->fetchColumn();
    if ($id)
        return $id;

    $permissions = array_column($sql->select('permissions', 'id', array('group_id' => 0))->fetchAll(), 'id');
    return Group::add('Author', array_values(array_diff($permissions, SEED_AUTHOR_DENIED)))->id;
}

function grant($group_name, $permissions) {
    $sql = SQL::current();
    $group = $sql->select('groups', 'id', array('name' => $group_name))->fetchColumn();
    if (!$group)
        return;

    foreach ($permissions as $permission) {
        $name = $sql->select('permissions', 'name', array('id' => $permission, 'group_id' => 0))->fetchColumn();
        if ($name and !$sql->count('permissions', array('id' => $permission, 'group_id' => $group)))
            $sql->insert('permissions', array('id' => $permission, 'name' => $name, 'group_id' => $group));
    }
}

function seed_users($users) {
    $sql = SQL::current();
    $groups = array('Author' => author_group());
    foreach ($sql->select('groups', 'id, name')->fetchAll() as $group)
        $groups[$group['name']] = $group['id'];

    $visitors = array('add_comment', 'like_post', 'unlike_post');
    foreach (array('Guest', 'Member', 'Friend', 'Author') as $group)
        grant($group, $visitors);

    $admin = $sql->select('users', 'id', array('login' => 'admin'))->fetchColumn();
    if (!$admin)
        $admin = $sql->select('users', 'id', array('group_id' => $groups['Admin']), 'id')->fetchColumn();

    $result = array('admin' => new User($admin));
    $joined = datetime(seed_time('-200 days'));

    foreach ($users as $login => $user) {
        $added = User::add($login, SEED_PASSWORD, $user['email'], $user['full_name'], $user['bio'], $user['website']);
        $sql->update('users', array('id' => $added->id),
                     array('group_id' => $groups[$user['group']], 'joined_at' => $joined));
        $result[$login] = new User($added->id);
    }

    return $result;
}

function seed_categories($categories) {
    $sql = SQL::current();
    $ids = array();
    foreach ($categories as $key => $name) {
        $sql->insert('categorize', array('name' => $name, 'clean' => sanitize($name), 'show_on_home' => 1));
        $ids[$key] = $sql->latest('categorize');
    }
    return $ids;
}

function seed_pages($pages, $users) {
    $created = array();
    $when = datetime(seed_time('-195 days 10:00'));

    foreach ($pages as $page) {
        $parent = isset($page['parent']) ? $created[$page['parent']]->id : 0;
        $created[$page['key']] = Page::add($page['title'], $page['body'], $users[$page['author']], $parent,
                                           (int) ($page['public'] ?? true), (int) ($page['show_in_list'] ?? true),
                                           $page['order'], sanitize($page['title']), '', $when, $when);
    }

    return $created;
}

function seed_media() {
    $uploads = MAIN_DIR.Config::current()->uploads_path;
    foreach (glob(__DIR__.'/seed/media/*') as $file)
        copy($file, $uploads.'seed-'.basename($file));
}

function seed_attachments($attachments, $pages, $posts) {
    $dir = MAIN_DIR.Config::current()->uploads_path.'attachments';
    if (!is_dir($dir))
        mkdir($dir, 0777, true);

    foreach ($attachments as $attachment) {
        $path = 'attachments/seed-'.$attachment['file'];
        if (isset($attachment['scene']))
            generate_image($dir.'/seed-'.$attachment['file'], $attachment['scene'], crc32($attachment['file']));
        else
            file_put_contents($dir.'/seed-'.$attachment['file'], $attachment['text']);

        $entity = ($attachment['entity'] == 'page') ? $pages[$attachment['key']] : $posts[$attachment['key']];
        Attachment::add($attachment['file'], $path, $attachment['entity'], $entity->id);
    }

    return count($attachments);
}

function blend($a, $b, $t) {
    return array((int) round($a[0] + ($b[0] - $a[0]) * $t),
                 (int) round($a[1] + ($b[1] - $a[1]) * $t),
                 (int) round($a[2] + ($b[2] - $a[2]) * $t));
}

function hex($color) {
    return array(hexdec(substr($color, 1, 2)), hexdec(substr($color, 3, 2)), hexdec(substr($color, 5, 2)));
}

function gradient($image, $top, $bottom, $stops) {
    $width = imagesx($image);
    for ($y = $top; $y < $bottom; $y++) {
        $t = ($y - $top) / max(1, $bottom - $top - 1);
        $segments = count($stops) - 1;
        $index = min($segments - 1, (int) floor($t * $segments));
        $color = blend(hex($stops[$index]), hex($stops[$index + 1]), $t * $segments - $index);
        imageline($image, 0, $y, $width, $y, imagecolorallocate($image, $color[0], $color[1], $color[2]));
    }
}

function ridge($image, $base, $height, $color, $seed, $alpha = 0) {
    $width = imagesx($image);
    $points = array(0, imagesy($image));
    mt_srand($seed);
    $waves = array();
    for ($i = 0; $i < 4; $i++)
        $waves[] = array(mt_rand(1, 4) * ($i + 1), mt_rand(0, 628) / 100, 1 / ($i + 1.5));

    for ($x = 0; $x <= $width; $x += 8) {
        $y = 0;
        foreach ($waves as $wave)
            $y += sin($x / $width * M_PI * $wave[0] + $wave[1]) * $wave[2];
        $points[] = $x;
        $points[] = (int) ($base - $height * (0.5 + $y / 3));
    }

    $points[] = $width;
    $points[] = imagesy($image);
    $rgb = hex($color);
    imagefilledpolygon($image, $points, imagecolorallocatealpha($image, $rgb[0], $rgb[1], $rgb[2], $alpha));
}

function sea($image, $horizon, $stops, $glint, $seed, $glint_x = null) {
    $width = imagesx($image);
    $height = imagesy($image);
    gradient($image, $horizon, $height, $stops);

    mt_srand($seed);
    $rgb = hex($glint);
    for ($i = 0; $i < 900; $i++) {
        $y = mt_rand($horizon + 2, $height);
        $depth = ($y - $horizon) / ($height - $horizon);
        $x = isset($glint_x) ? (int) ($glint_x + (mt_rand(-100, 100) / 100) * (30 + 260 * $depth)) : mt_rand(0, $width);
        $length = (int) (6 + 40 * $depth * mt_rand(20, 100) / 100);
        $alpha = (int) (60 + 60 * (1 - $depth) * mt_rand(0, 100) / 100);
        imageline($image, $x, $y, $x + $length, $y, imagecolorallocatealpha($image, $rgb[0], $rgb[1], $rgb[2], min(127, $alpha)));
    }
}

function disc($image, $x, $y, $radius, $color, $glow = 0) {
    $rgb = hex($color);
    for ($r = $radius + $glow; $r > $radius; $r -= 4)
        imagefilledellipse($image, $x, $y, $r * 2, $r * 2, imagecolorallocatealpha($image, $rgb[0], $rgb[1], $rgb[2], 122));
    imagefilledellipse($image, $x, $y, $radius * 2, $radius * 2, imagecolorallocate($image, $rgb[0], $rgb[1], $rgb[2]));
}

function lighthouse($image, $x, $base, $beam) {
    $dark = imagecolorallocate($image, 24, 18, 30);
    $white = imagecolorallocate($image, 226, 214, 206);
    $red = imagecolorallocate($image, 150, 46, 46);
    $light = imagecolorallocate($image, 255, 226, 150);

    imagefilledpolygon($image, array($x - 26, $base, $x + 26, $base, $x + 15, $base - 190, $x - 15, $base - 190), $white);
    for ($band = 0; $band < 3; $band++) {
        $y = $base - 40 - $band * 55;
        $inset = (int) (26 - 11 * (($base - $y) / 190));
        imagefilledrectangle($image, $x - $inset, $y - 22, $x + $inset, $y, $red);
    }
    imagefilledrectangle($image, $x - 19, $base - 204, $x + 19, $base - 190, $dark);
    imagefilledrectangle($image, $x - 12, $base - 228, $x + 12, $base - 204, $light);
    imagefilledpolygon($image, array($x - 16, $base - 228, $x + 16, $base - 228, $x, $base - 246), $dark);

    if ($beam)
        imagefilledpolygon($image, array($x, $base - 216, 0, $base - 330, 0, $base - 200),
                           imagecolorallocatealpha($image, 255, 226, 150, 100));
}

function dinghy($image, $x, $y, $length) {
    $hull = imagecolorallocate($image, 232, 226, 210);
    $strake = imagecolorallocate($image, 150, 140, 120);
    $keel = imagecolorallocate($image, 70, 56, 44);
    $depth = (int) ($length * 0.24);

    $points = array();
    for ($i = 0; $i <= 40; $i++) {
        $t = $i / 40;
        $points[] = (int) ($x + $t * $length);
        $points[] = (int) ($y - $depth * sin($t * M_PI) * (0.55 + 0.45 * $t));
    }
    $points[] = $x + $length;
    $points[] = $y + 8;
    $points[] = $x;
    $points[] = $y + 8;
    imagefilledpolygon($image, $points, $hull);

    for ($s = 1; $s <= 4; $s++)
        for ($i = 0; $i < 40; $i++) {
            $t1 = $i / 40;
            $t2 = ($i + 1) / 40;
            $f = $s / 5;
            imageline($image,
                      (int) ($x + $t1 * $length), (int) ($y - $f * $depth * sin($t1 * M_PI) * (0.55 + 0.45 * $t1)),
                      (int) ($x + $t2 * $length), (int) ($y - $f * $depth * sin($t2 * M_PI) * (0.55 + 0.45 * $t2)),
                      $strake);
        }
    imagefilledrectangle($image, $x - 4, $y + 4, $x + $length + 4, $y + 12, $keel);
}

function generate_image($path, $scene, $seed) {
    $width = 1600;
    $height = 1067;
    $horizon = (int) ($height * 0.6);
    $image = imagecreatetruecolor($width, $height);
    imagealphablending($image, true);

    switch ($scene) {
        case 'fog':
            gradient($image, 0, $horizon, array('#c3ccd3', '#dde3e6', '#e9edee'));
            ridge($image, $horizon - 30, 120, '#cdd5da', $seed);
            sea($image, $horizon, array('#d4dbdf', '#b7c2c8'), '#eef2f3', $seed);
            imagefilledrectangle($image, 0, $horizon + 70, (int) ($width * 0.55), $horizon + 96,
                                 imagecolorallocatealpha($image, 70, 78, 84, 50));
            for ($i = 0; $i < 6; $i++)
                imagefilledrectangle($image, 0, (int) ($height * 0.25 + $i * 90), $width, $height,
                                     imagecolorallocatealpha($image, 236, 240, 241, 118));
            break;

        case 'midday':
            gradient($image, 0, $horizon, array('#4f86c2', '#8fb8de', '#cfe2f1'));
            disc($image, (int) ($width * 0.78), 170, 46, '#fff6d8', 60);
            ridge($image, $horizon + 10, 150, '#7c9a68', $seed);
            ridge($image, $horizon + 30, 110, '#56784a', $seed + 1);
            sea($image, $horizon + 30, array('#3d7ea3', '#2a5f80'), '#cfe6f2', $seed);
            imagefilledrectangle($image, 0, (int) ($height * 0.84), $width, $height, imagecolorallocate($image, 112, 108, 102));
            for ($x = 0; $x < $width; $x += 120)
                imageline($image, $x, (int) ($height * 0.84), $x + 30, $height, imagecolorallocate($image, 88, 84, 80));
            break;

        case 'dusk':
            gradient($image, 0, $horizon, array('#2c2452', '#7d3e6a', '#e9834c', '#f6c46e'));
            disc($image, (int) ($width * 0.35), $horizon - 20, 54, '#ffd27a', 90);
            sea($image, $horizon, array('#6f4256', '#2b2440'), '#ffc477', $seed, (int) ($width * 0.35));
            ridge($image, $horizon + 40, 60, '#241b30', $seed);
            imagefilledpolygon($image, array((int) ($width * 0.62), $height, (int) ($width * 0.7), $horizon - 10,
                                             $width, $horizon - 40, $width, $height),
                               imagecolorallocate($image, 30, 22, 38));
            lighthouse($image, (int) ($width * 0.8), $horizon - 26, true);
            break;

        case 'night':
            gradient($image, 0, $horizon, array('#070d24', '#13214a', '#22325f'));
            mt_srand($seed);
            for ($i = 0; $i < 260; $i++) {
                $shade = mt_rand(150, 255);
                imagesetpixel($image, mt_rand(0, $width), mt_rand(0, $horizon - 60),
                              imagecolorallocate($image, $shade, $shade, min(255, $shade + 20)));
            }
            disc($image, (int) ($width * 0.7), 190, 38, '#f4efd8', 70);
            sea($image, $horizon, array('#152248', '#060b1e'), '#e6e2c8', $seed, (int) ($width * 0.7));
            ridge($image, $horizon + 6, 70, '#060914', $seed);
            for ($i = 0; $i < 14; $i++)
                imagefilledrectangle($image, 90 + $i * 70 + mt_rand(0, 30), $horizon - mt_rand(8, 40), 96 + $i * 70 + mt_rand(0, 30),
                                     $horizon - mt_rand(0, 6), imagecolorallocate($image, 255, 196, 110));
            break;

        default:
            gradient($image, 0, $horizon, array('#7e878e', '#a9b0b4', '#c6cacc'));
            ridge($image, $horizon + 10, 130, '#6c7a66', $seed);
            ridge($image, $horizon + 40, 90, '#4d5b45', $seed + 1);
            sea($image, $horizon + 40, array('#71808a', '#56636b'), '#c9d0d4', $seed);
            imagefilledrectangle($image, 0, (int) ($height * 0.8), $width, $height, imagecolorallocate($image, 120, 112, 98));
            dinghy($image, (int) ($width * 0.28), (int) ($height * 0.86), 720);
    }

    imagejpeg($image, $path, 84);
}

function slug_for($post) {
    foreach (array('title', 'name') as $field)
        if (!empty($post[$field]))
            return sanitize($post[$field]);

    $words = array_slice(preg_split('/\s+/', strip_tags($post['quote'])), 0, 6);
    return sanitize(implode(' ', $words));
}

function values_for($post, $uploads_url) {
    $uploads = MAIN_DIR.Config::current()->uploads_path;

    switch ($post['feather']) {
        case 'photo':
            $filename = 'seed-'.$post['image']['file'].'.jpg';
            generate_image($uploads.$filename, $post['image']['scene'], crc32($filename));
            return array('title' => $post['title'], 'filename' => $filename, 'caption' => $post['caption']);
        case 'audio':
            return array('title' => $post['title'], 'filename' => 'seed-'.$post['audio'], 'description' => $post['description']);
        case 'file':
            $filename = 'seed-'.$post['file']['name'];
            file_put_contents($uploads.$filename, $post['file']['content']);
            return array('title' => $post['title'], 'filename' => $filename, 'caption' => $post['caption']);
        case 'video':
            return array('title' => $post['title'],
                         'embed' => Feathers::$instances['video']->embed_tag($post['video']),
                         'video' => $post['video'],
                         'caption' => $post['caption']);
        case 'quote':
            return array('quote' => $post['quote'], 'source' => $post['source']);
        case 'link':
            return array('name' => $post['name'], 'source' => $post['source'], 'description' => $post['description']);
        case 'chat':
            return array('title' => $post['title'], 'dialogue' => $post['dialogue']);
        default:
            return array('title' => $post['title'], 'body' => str_replace('{uploads}', $uploads_url, $post['body']));
    }
}

function seed_posts($posts, $users, $categories) {
    $config = Config::current();
    $uploads_url = rtrim($config->chyrp_url.$config->uploads_path, '/');
    $created = array();
    $comments = 0;

    foreach ($posts as $index => $post) {
        $when = isset($post['scheduled_for']) ?
                    seed_time($post['scheduled_for'], 2998) :
                    seed_time('-'.$post['days_ago'].' days '.(7 + $index % 12).':'.sprintf('%02d', ($index * 13) % 60));

        $options = array('category_id' => $categories[$post['category']]);
        if ($post['feather'] == 'photo')
            $options['alt_text'] = $post['title'];

        $_POST = array('tags' => implode(', ', $post['tags']));
        $values = values_for($post, $uploads_url);
        $clean = slug_for($post);
        $added = Post::add($values, $clean, Post::check_url($clean), $post['feather'], $users[$post['author']],
                           empty($post['pinned']) ? 0 : 1, isset($post['status']) ? $post['status'] : 'public',
                           datetime($when), datetime($when), '', false, $options);
        $_POST = array();

        if (isset($post['key']))
            $created[$post['key']] = $added;

        if (!empty($post['comments']))
            $comments += seed_comments($post['comments'], $added, $when, $users, 0);

        if (!empty($post['likes']))
            seed_likes($added, $post['likes'], $when, $users);
    }

    return array($created, $comments);
}

function seed_comments($comments, $post, $when, $users, $parent) {
    global $date;
    static $first = null;
    $count = 0;
    $minutes = ($parent and isset($date)) ? $parent - $first + 1 : $parent ;

    foreach ($comments as $index => $comment) {
        $at = datetime($when + $comment['days_after'] * 86400 + (3 + $index * 2) * 3600 + $minutes * 60);

        if (isset($comment['user'])) {
            $user = $users[$comment['user']];
            $author = oneof($user->full_name, $user->login);
            $email = $user->email;
            $url = $user->website;
            $user_id = $user->id;
        } else {
            $author = $comment['author'];
            $email = $comment['email'];
            $url = $comment['url'];
            $user_id = 0;
        }

        $added = Comment::add($comment['body'], $author, $url, $email, '127.0.0.1', 'Mozilla/5.0 (Chyrp seed)',
                              isset($comment['status']) ? $comment['status'] : 'approved',
                              $post->id, $user_id, $parent, 0, $at, $at);
        fallback($first, $added->id);
        $count++;

        if (!empty($comment['replies']))
            $count += seed_comments($comment['replies'], $post, $when, $users, $added->id);
    }

    return $count;
}

function seed_likes($post, $count, $when, $users) {
    $sql = SQL::current();
    $user_ids = array_values(array_map(function ($user) { return $user->id; }, $users));

    for ($i = 0; $i < $count; $i++)
        $sql->insert('likes', array('post_id' => $post->id,
                                    'user_id' => ($i < count($user_ids)) ? $user_ids[$i] : 0,
                                    'timestamp' => datetime($when + 3600 * ($i + 1)),
                                    'session_hash' => md5('seed-like-'.$post->id.'-'.$i)));
}

function resolve_links($pages, $posts) {
    $sql = SQL::current();
    $main = MainController::current();

    $resolve = function ($text) use ($pages, $posts, $main) {
        return preg_replace_callback('/\{(page|post|tag):([^}]+)\}/', function ($match) use ($pages, $posts, $main) {
            switch ($match[1]) {
                case 'page': return $pages[$match[2]]->url();
                case 'post': return $posts[$match[2]]->url();
                default: return url('tag/'.urlencode(sanitize($match[2])), $main);
            }
        }, $text);
    };

    foreach ($pages as $page) {
        $body = $resolve($page->body);
        if ($body != $page->body)
            $sql->update('pages', array('id' => $page->id), array('body' => $body));
    }

    foreach ($sql->select('post_attributes', '*', array('name' => 'body'))->fetchAll() as $row) {
        $body = $resolve($row['value']);
        if ($body != $row['value'])
            $sql->update('post_attributes', array('post_id' => $row['post_id'], 'name' => 'body'), array('value' => $body));
    }
}

if (!$content_phase) {
    setup($fresh);
    passthru(escapeshellarg(PHP_BINARY).' '.escapeshellarg(__FILE__).' --content'.(isset($date) ? ' --date='.$date : ''), $status);
    exit($status);
}

$content = require __DIR__.'/seed/content.php';

$_SESSION['user_id'] = SQL::current()->select('users', 'id', array('group_id' => 1), 'id')->fetchColumn();
$visitor = &Visitor::current();
$visitor = new Visitor();

function seed_no_mail() {
    return true;
}
Trigger::current()->priorities['send_mail'][] = array('priority' => 10, 'function' => function () { return 'seed_no_mail'; });

$users = seed_users($content['users']);
$categories = seed_categories($content['categories']);
$pages = seed_pages($content['pages'], $users);
seed_media();
list($posts, $comments) = seed_posts($content['posts'], $users, $categories);
resolve_links($pages, $posts);
$attachments = seed_attachments($content['attachments'], $pages, $posts);

$likes = SQL::current()->count('likes');
say(sprintf('Added %d users, %d categories, %d pages, %d posts, %d comments, %d likes and %d attachments.',
            count($content['users']), count($content['categories']), count($content['pages']),
            count($content['posts']), $comments, $likes, $attachments));
say('Sample users: '.implode(', ', array_keys($content['users'])).', with the password in tools/seed.php.');
