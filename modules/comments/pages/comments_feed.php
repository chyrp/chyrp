<?php
    $config = Config::current();
    $trigger = Trigger::current();

    $split_locale = explode("_", $config->locale);

    if (!isset($comments))
        $comments = Comment::find(array('limit' => 20,
                                        'order' => 'created_at DESC, id DESC',
                                        'where' => array("status != 'spam'",
                                                         "status != 'denied'",
                                                         'post_id IN (SELECT posts.id FROM __posts WHERE ('.Post::statuses().') AND '.Post::feathers().')')));

    fallback($title, _f("Comments at &#8220;%s&#8221;", array(fix($config->name)), "comments"));

    $latest_timestamp = (empty($comments)) ? (isset($post->created_at) ? strtotime($post->created_at) : time()) : 0 ;
    foreach ($comments as $comment)
        if (strtotime($comment->created_at) > $latest_timestamp)
            $latest_timestamp = strtotime($comment->created_at);

    header('Content-Type: application/atom+xml; charset=UTF-8');

    echo "<".'?xml version="1.0" encoding="utf-8"?'.">\r";
?>
<feed xmlns="http://www.w3.org/2005/Atom">
    <title><?php echo fix_xml($title); ?></title>
    <id><?php echo fix_xml(self_url()); ?></id>
    <updated><?php echo date("c", $latest_timestamp); ?></updated>
    <link href="<?php echo fix_xml(self_url()); ?>" rel="self" type="application/atom+xml" />
    <generator uri="https://chyrp.net/" version="<?php echo CHYRP_VERSION; ?>">Chyrp</generator>
<?php
    foreach ($comments as $comment) {
        $trigger->call("feed_comment", $comment);

        $updated = ($comment->updated) ? $comment->updated_at : $comment->created_at ;

        $tagged = substr(strstr(rtrim(url('id/'.$comment->post->id), '/').'#comment_'.$comment->id, '//'), 2);
        $tagged = str_replace("#", "/", $tagged);
        $tagged = preg_replace("/(".preg_quote(parse_url($comment->post->url(), PHP_URL_HOST)).")/", "\\1,".when("Y-m-d", $updated).":", $tagged, 1);
?>
    <entry xml:base="<?php echo fix_xml($comment->post->url().'#comment_'.$comment->id); ?>">
        <title type="html"><?php echo fix($comment->post->title(), false, true); ?></title>
        <id>tag:<?php echo fix_xml($tagged); ?></id>
        <updated><?php echo when("c", $updated); ?></updated>
        <published><?php echo when("c", $comment->created_at); ?></published>
        <link href="<?php echo fix_xml($comment->post->url().'#comment_'.$comment->id); ?>" />
        <author>
            <name><?php echo fix_xml($comment->author); ?></name>
<?php if (!empty($comment->author_url)): ?>
            <uri><?php echo fix_xml($comment->author_url); ?></uri>
<?php endif; ?>
        </author>
        <content type="html">
            <?php echo fix($comment->body, false, true); ?>
        </content>
<?php $trigger->call("comments_feed_item", $comment->id); ?>
    </entry>
<?php
    }
?></feed>
