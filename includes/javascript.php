<?php
    define('JAVASCRIPT', true);
    require_once "common.php";
    error_reporting(0);
    header("Content-Type: application/x-javascript");
?>
<!-- --><script>
$(function(){
    // Scan AJAX responses for errors.
    $(document).ajaxComplete(function(event, request){
        var response = request ? request.responseText : null
        if (isError(response))
            alert(response.replace(/(HEY_JAVASCRIPT_THIS_IS_AN_ERROR_JUST_SO_YOU_KNOW|<([^>]+)>\n?)/gm, ""))
    })<?php echo "\n\n\n\n"; # Balance out the line numbers in this script and in the output to help debugging. ?>

    $(".toggle_admin").click(function(){
        if (!$("#admin_bar:visible, #controls:visible").length)
            Cookie.destroy("hide_admin")
        else
            Cookie.set("hide_admin", "true", 30)

        $("#admin_bar, #controls").slideToggle()
        return false
    })

<?php if (!isset($config->enable_ajax) or $config->enable_ajax): ?> Post.prepare_links()<?php endif; ?>
})

var Route = {
    action: <?php echo json_encode(isset($_GET['action']) ? $_GET['action'] : '', JSON_INVALID_UTF8_SUBSTITUTE); ?>
}

var site_url = "<?php echo $config->chyrp_url; ?>"

var Post = {
    delete_animations: { height: "hide", opacity: "hide" },
    delete_wrap: "<div></div>",
    id: 0,
    edit: function(id) {
        Post.id = id
        $("#post_"+id).loader()
        $.post("<?php echo $config->chyrp_url; ?>/includes/ajax.php", { action: "edit_post", id: id }, function(data) {
            $("#post_"+id).loader(true).fadeOut("fast", function(){
                $(this).replaceWith(data)
                $("#post_edit_form_"+id).css("opacity", 0).animate({ opacity: 1 }, function(){
<?php $trigger->call("ajax_post_edit_form_javascript"); ?>
                    $("#more_options_link_"+id).click(function(){
                        if ($("#more_options_"+id).css("display") == "none") {
                            $(this).empty().append("<?php echo __("&uarr; Fewer Options"); ?>")
                            $("#more_options_"+id).slideDown(matchMedia("(prefers-reduced-motion: reduce)").matches ? 0 : "fast");
                        } else {
                            $(this).empty().append("<?php echo __("More Options &darr;"); ?>")
                            $("#more_options_"+id).slideUp(matchMedia("(prefers-reduced-motion: reduce)").matches ? 0 : "fast");
                        }
                        return false;
                    })
                    $("#post_edit_form_"+id).ajaxForm({ beforeSubmit: function(){
                        $("#post_edit_form_"+id).loader()
                    }, success: Post.updated, error: function(){
                        $("#post_edit_form_"+id).loader(true)
                    } })
                    $("#post_cancel_edit_"+id).click(function(){
                        $("#post_edit_form_"+id).loader()
                        $.post("<?php echo $config->chyrp_url; ?>/includes/ajax.php", {
                            action: "view_post",
                            context: "all",
                            id: id,
                            reason: "cancelled",
                            route_action: Route.action
                        }, function(data) {
                            $("#post_edit_form_"+id).loader(true).fadeOut("fast", function(){
                                $(this).replaceWith(data)
                                $(this).hide().fadeIn("fast")
                            })
                        }, "html")
                        return false
                    })
                })
            })
        }, "html").fail(function(){
            $("#post_"+id).loader(true)
        })
    },
    updated: function(response){
        id = Post.id
        if (isError(response))
            return $("#post_edit_form_"+id).loader(true)

        if (Route.action != "drafts" && Route.action != "view" && $("#post_edit_form_"+id+" select#status").val() == "draft") {
            $("#post_edit_form_"+id).loader(true).fadeOut("fast", function(){
                alert("<?php echo __("Post has been saved as a draft."); ?>")
            })
        } else if (Route.action == "drafts" && $("#post_edit_form_"+id+" select#status").val() != "draft") {
            $("#post_edit_form_"+id).loader(true).fadeOut("fast", function(){
                alert("<?php echo __("Post has been published."); ?>")
            })
        } else {
            $.post("<?php echo $config->chyrp_url; ?>/includes/ajax.php", {
                action: "view_post",
                context: "all",
                id: id,
                reason: "edited",
                route_action: Route.action
            }, function(data) {
                $("#post_edit_form_"+id).loader(true).fadeOut("fast", function(){
                    $(this).replaceWith(data)
                    $("#post_"+id).hide().fadeIn("fast")
                })
            }, "html")
        }
    },
    destroy: function(id) {
        $("#post_"+id).loader()
        $.post("<?php echo $config->chyrp_url; ?>/includes/ajax.php", { action: "delete_post", id: id, hash: $("meta[name=chyrp-hash]").attr("content") }, function(response) {
            $("#post_"+id).loader(true)
            if (isError(response)) return

            if (Post.delete_wrap != "")
                $("#post_"+id).wrap(Post.delete_wrap).parent().animate(Post.delete_animations, function(){
                    $(this).remove()

                    if (Route.action == "view")
                        window.location = "<?php echo $config->url; ?>"
                })
            else
                $("#post_"+id).animate(Post.delete_animations, function(){
                    $(this).remove()

                    if (Route.action == "view")
                        window.location = "<?php echo $config->url; ?>"
                })
        }, "html").fail(function(){
            $("#post_"+id).loader(true)
        })
    },
    prepare_links: function(id) {
        $(document).off("click.post_links")

        $(document).on("click.post_links", ".post_edit_link:not(.no_ajax)", function(){
            var id = $(this).attr("id").replace(/post_edit_/, "")
            Post.edit(id)
            return false
        })

        $(document).on("click.post_links", ".post_delete_link", function(){
            if (!confirm("<?php echo __("Are you sure you want to delete this post?\\n\\nIt cannot be restored if you do this. If you wish to hide it, save it as a draft."); ?>")) return false
            var id = $(this).attr("id").replace(/post_delete_/, "")
            Post.destroy(id)
            return false
        })
    }
}

<?php if (in_array($config->load_more, array('click', 'scroll'), true) and
          in_array($_GET['action'] ?? '', array('index', 'archive', 'search', 'tag', 'category', 'alphabetical'), true)): ?>
var LoadMore = {
    busy: false,
    failed: false,
    on_scroll: <?php echo json_encode($config->load_more === 'scroll'); ?>,
    init: function() {
        if (LoadMore.on_scroll)
            $(window).on("scroll", LoadMore.near_bottom)
        else
            $(document).on("click", "#next_page_page", LoadMore.fetch)
    },
    near_bottom: function() {
        var bottom = $(window).scrollTop() + $(window).height()
        if (bottom >= $(document).height() * 0.8)
            LoadMore.fetch()
    },
    fetch: function(event) {
        if (event && (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || event.which > 1))
            return true

        var next = $("#next_page_page")
        var url = next.attr("href")
        if (LoadMore.failed || !url || !$(".post").length)
            return true

        if (LoadMore.busy)
            return false

        LoadMore.busy = true
        $.get(url, function(data) {
            try {
                var page = $($.parseHTML(data, document, true))
                var found = page.find(".post").add(page.filter(".post"))
                $(".post").last().after(found)
                page.filter("script").each(function() {
                    $.globalEval(this.text || this.textContent || this.innerHTML || "")
                })
                $(".pages").last().replaceWith(page.find(".pages").last())

                var link = page.find("#next_page_page")
                if (link.length)
                    next.replaceWith(link)
                else
                    next.remove()

                if (history.replaceState)
                    history.replaceState(null, "", url)
            } finally {
                LoadMore.busy = false
            }
        }).fail(function() {
            LoadMore.failed = true
            LoadMore.busy = false
        })

        return false
    }
}

$(LoadMore.init)
<?php endif; ?>

<?php echo "\n"; $trigger->call("javascript"); ?>
<!-- --></script>
