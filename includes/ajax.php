<?php
    define('AJAX', true);

    require_once "common.php";

    # Prepare the controller.
    $main = MainController::current();

    # Parse the route.
    $route = Route::current($main);

    if ($_SERVER['REQUEST_METHOD'] === 'POST' and !same_origin())
        show_403(__('Access Denied'), __('This request came from another site.'));

    if (!$visitor->group->can("view_site"))
        if ($trigger->exists("can_not_view_site"))
            $trigger->call("can_not_view_site");
        else
            show_403(__("Access Denied"), __("You are not allowed to view this site."));

    switch($_POST['action'] ?? '') {
        case "edit_post":
            if (!isset($_POST['id']))
                error(__('No ID Specified'), __('Please specify an ID of the post you would like to edit.'), array(), 400);

            $post = new Post($_POST['id'], array("filter" => false, "drafts" => true));

            if ($post->no_results) {
                http_response_code(404);
                $trigger->call("not_found");
                exit;
            }

            if (!$post->editable())
                show_403(__("Access Denied"), __("You do not have sufficient privileges to edit posts."));

            $title = $post->title();
            $theme_file = THEME_DIR."/forms/feathers/".$post->feather.".php";
            $default_file = FEATHERS_DIR."/".$post->feather."/fields.php";

            $options = array();
            Trigger::current()->filter($options, array("edit_post_options", "post_options"), $post);

            $main->display("forms/post/edit", array("post" => $post,
                                                    "feather" => Feathers::$instances[$post->feather],
                                                    "options" => $options,
                                                    "groups" => Group::find(array("order" => "id ASC"))));
            break;

        case "delete_post":
            if (!valid_key($_POST))
                show_403(__('Access Denied'), __('Invalid security key.'));

            $post = new Post($_POST['id'], array("drafts" => true));

            if ($post->no_results) {
                http_response_code(404);
                $trigger->call("not_found");
                exit;
            }

            if (!$post->deletable())
                show_403(__("Access Denied"), __("You do not have sufficient privileges to delete this post."));

            Post::delete($post->id);
            break;

        case "view_post":
            fallback($_POST['offset'], 0);
            fallback($_POST['context']);

            $reason = (isset($_POST['reason'])) ? $_POST['reason'] : "" ;

            if (isset($_POST['id']))
                $post = new Post($_POST['id'], array("drafts" => true));

            if ($post->no_results) {
                http_response_code(404);
                $trigger->call("not_found");
                exit;
            }

            if (isset($_POST['route_action']) and is_string($_POST['route_action']) and preg_match('/^\w+$/', $_POST['route_action']))
                $route->action = $_POST['route_action'];

            $main->display("feathers/".$post->feather, array("post" => $post, "ajax_reason" => $reason));
            break;

        case "preview":
            if (!$visitor->group->can('add_post', 'add_draft', 'edit_post', 'edit_draft', 'edit_own_post',
                                      'edit_own_draft', 'add_page', 'edit_page', 'edit_comment', 'edit_own_comment'))
                show_403(__('Access Denied'), __('You do not have sufficient privileges to preview.'));

            if (empty($_POST['content']) or !is_string($_POST['content']))
                break;

            if (($_POST['type'] ?? '') === 'comment' or
                !$visitor->group->can('add_post', 'add_draft', 'edit_post', 'edit_draft', 'edit_own_post',
                                      'edit_own_draft', 'add_page', 'edit_page')) {
                $trigger->filter($_POST['content'], 'preview_comment');
                $_POST['content'] = safe_html($_POST['content']);
            } else
                $trigger->filter($_POST['content'],
                                 array('preview_'.$_POST['feather'], 'preview'),
                                 $_POST['field'],
                                 $_POST['feather']);

            echo "<h2 class=\"preview-header\">".__("Preview")."</h2>\n".
                 '<div class="preview-content">'.$_POST['content'].'</div>';
            break;

        case "check_confirm":
            if (!$visitor->group->can("toggle_extensions"))
                show_403(__("Access Denied"), __("You do not have sufficient privileges to enable/disable extensions."));

            $dir = ($_POST['type'] == "module") ? MODULES_DIR : FEATHERS_DIR ;
            if (!isset($_POST['check']) or !is_string($_POST['check']) or !preg_match('/^[a-z0-9_-]+$/i', $_POST['check']) or
                !is_file($dir.'/'.$_POST['check'].'/info.yaml'))
                break;

            $info = YAML::load($dir."/".$_POST['check']."/info.yaml");
            fallback($info["confirm"], "");

            if (!empty($info["confirm"]))
                echo __($info["confirm"], $_POST['check']);

            break;

        case "organize_pages":
            if (!$visitor->group->can('edit_page'))
                show_403(__('Access Denied'), __('You do not have sufficient privileges to edit pages.'));

            if (!valid_key($_POST))
                show_403(__('Access Denied'), __('Invalid security key.'));

            foreach ((array) @$_POST['parent'] as $id => $parent)
                $sql->update('pages', array('id' => (int) $id), array('parent_id' => (int) $parent));

            foreach ((array) @$_POST['page_list'] as $index => $page)
                $sql->update('pages', array('id' => (int) $page), array('list_order' => (int) $index));

            break;

        case "enable_module": case "enable_feather":
            $type = ($_POST['action'] == "enable_module") ? "module" : "feather" ;

            if (!$visitor->group->can('toggle_extensions'))
                if ($type == "module")
                    exit("{ \"notifications\": [\"".__("You do not have sufficient privileges to enable/disable modules.")."\"] }");
                else
                    exit("{ \"notifications\": [\"".__("You do not have sufficient privileges to enable/disable feathers.")."\"] }");

            if (!valid_key($_POST))
                exit('{ "notifications": ["'.__('Invalid security key.').'"] }');

            if (!isset($_POST['extension']) or !is_string($_POST['extension']) or !preg_match('/^[a-z0-9_-]+$/i', $_POST['extension']) or
                !is_dir((($type == 'module') ? MODULES_DIR : FEATHERS_DIR).'/'.$_POST['extension']))
                exit('{ "notifications": ["'.__('No such extension.').'"] }');

            if (($type == "module" and module_enabled($_POST['extension'])) or
                ($type == "feather" and feather_enabled($_POST['extension'])))
                exit("{ \"notifications\": [] }");

            $enabled_array = ($type == "module") ? "enabled_modules" : "enabled_feathers" ;
            $folder        = ($type == "module") ? MODULES_DIR : FEATHERS_DIR ;

            if (file_exists($folder."/".$_POST["extension"]."/locale/".$config->locale.".mo"))
                load_translator($_POST["extension"], $folder."/".$_POST["extension"]."/locale/".$config->locale.".mo");

            if ($type == 'module' and $conflicts = module_conflicts($_POST['extension'])) {
                $info = extension_info($folder.'/'.$_POST['extension']);
                $message = _f('%s wasn\'t enabled, because it conflicts with %s.', array(__($info['name'], $_POST['extension']), implode(', ', $conflicts)));
                http_response_code(409);
                exit(json_encode(array('notifications' => array($message))));
            }

            $info = YAML::load($folder."/".$_POST["extension"]."/info.yaml");
            fallback($info["uploader"], false);
            fallback($info["notifications"], array());

            foreach ($info["notifications"] as &$notification)
                $notification = addslashes(__($notification, $_POST["extension"]));

            require $folder."/".$_POST["extension"]."/".$_POST["extension"].".php";

            if ($info["uploader"])
                if (!file_exists(MAIN_DIR.$config->uploads_path))
                    $info["notifications"][] = _f("Please create the <code>%s</code> directory at your Chyrp install's root and CHMOD it to 777.", array($config->uploads_path));
                elseif (!is_writable(MAIN_DIR.$config->uploads_path))
                    $info["notifications"][] = _f("Please CHMOD <code>%s</code> to 777.", array($config->uploads_path));

            $class_name = camelize($_POST["extension"]);

            if ($type == "module" and !is_subclass_of($class_name, "Modules"))
                error('', __('Item is not a module.'), array(), 400);

            if ($type == "feather" and !is_subclass_of($class_name, "Feathers"))
                error('', __('Item is not a feather.'), array(), 400);

            if (method_exists($class_name, "__install"))
                call_user_func(array($class_name, "__install"));

            $new = $config->$enabled_array;
            array_push($new, $_POST["extension"]);
            $config->set($enabled_array, $new);

            exit('{ "notifications": ['.
                 (!empty($info["notifications"]) ? '"'.implode('", "', $info["notifications"]).'"' : "").
                 '] }');

            break;

        case "disable_module": case "disable_feather":
            $type = ($_POST['action'] == "disable_module") ? "module" : "feather" ;

            if (!$visitor->group->can('toggle_extensions'))
                if ($type == "module")
                    exit("{ \"notifications\": [\"".__("You do not have sufficient privileges to enable/disable modules.")."\"] }");
                else
                    exit("{ \"notifications\": [\"".__("You do not have sufficient privileges to enable/disable feathers.")."\"] }");

            if (!valid_key($_POST))
                exit('{ "notifications": ["'.__('Invalid security key.').'"] }');

            if (($type == "module" and !module_enabled($_POST['extension'])) or
                ($type == "feather" and !feather_enabled($_POST['extension'])))
                exit("{ \"notifications\": [] }");

            $class_name = camelize($_POST["extension"]);
            if (method_exists($class_name, "__uninstall"))
                call_user_func(array($class_name, "__uninstall"), ($_POST['confirm'] == "1"));

            $enabled_array = ($type == "module") ? "enabled_modules" : "enabled_feathers" ;
            $config->set($enabled_array,
                         array_values(array_diff($config->$enabled_array, array($_POST['extension']))));

            exit('{ "notifications": [] }');

            break;

        case "reorder_feathers":
            if (!$visitor->group->can('add_post', 'add_draft'))
                show_403(__('Access Denied'), __('You do not have sufficient privileges to reorder feathers.'));

            $reorder = array();
            foreach ((array) @$_POST['list'] as $value)
                $reorder[] = is_string($value) ? preg_replace('/feathers\[([^\]]+)\]/', '\\1', $value) : '';

            $proposed = $reorder;
            $enabled = $config->enabled_feathers;
            sort($proposed);
            sort($enabled);

            if ($proposed === $enabled)
                $config->set('enabled_feathers', $reorder);

            break;
    }

    $trigger->call("ajax");

    if (!empty($_POST['action']) and is_string($_POST['action']))
        $trigger->call("ajax_".$_POST['action']);
