<?php
    define('JAVASCRIPT', true);
    require_once "../../includes/common.php";
    error_reporting(0);
    header("Content-Type: application/x-javascript");
?>
<!-- --><script>
$(function(){
    if ($(".comments:not(:header)").length) {
<?php if ($config->auto_reload_comments and $config->enable_reload_comments): ?>
        var updater = setInterval("Comment.reload()", <?php echo $config->auto_reload_comments * 1000; ?>);
<?php endif; ?>
        $("#add_comment").append($(document.createElement("input")).attr({ type: "hidden", name: "ajax", value: "true", id: "ajax" }))
        $("#add_comment").ajaxForm({ dataType: "json", resetForm: true, beforeSubmit: function() {
            $("#add_comment").loader();
        }, success: function(json){
            $.post("<?php echo $config->chyrp_url; ?>/includes/ajax.php", { action: "show_comment", comment_id: json.comment_id, reason: "added" }, function(data) {
                if ($(".comment_count").length && $(".comment_plural").length) {
                    var count = parseInt($(".comment_count:first").text())
                    count++
                    $(".comment_count").text(count)
                    var plural = (count == 1) ? "" : "s"
                    $(".comment_plural").text(plural)
                }
                $("#last_comment").val(json.comment_timestamp)
                $(data).prependTo(".comments:not(:header)").hide().fadeIn("slow")
            }, "html")
        }, complete: function(){
            $("#add_comment").loader(true)
        } })
<?php if ($config->allow_nested_comments): ?>
        $("#add_comment").append($(document.createElement("input")).attr({ type: "hidden", name: "parent_id", value: 0, id: "parent_id" }))
        $(document).on("click", ".comment_reply_link", function(e) {
            var id = $(this).attr("id").replace(/comment_reply_to_/, "");
            $("#add_comment").find("#parent_id").prop({ value: id });

            e.preventDefault();

            var target = this.hash;
            $target = $(target);

            $('html, body').stop().animate({
                'scrollTop': $target.offset().top
            }, matchMedia("(prefers-reduced-motion: reduce)").matches ? 0 : "fast", 'swing');
        })
<?php endif; ?>
    }
<?php echo "\n"; if (!isset($config->enable_ajax) or $config->enable_ajax): ?>
    $(document).on("click", ".comment_edit_link", function() {
        var id = $(this).attr("id").replace(/comment_edit_/, "")
        Comment.edit(id)
        return false
    })
    $(document).on("click", ".comment_delete_link", function() {
        var id = $(this).attr("id").replace(/comment_delete_/, "")

        notice++

        if (!confirm("<?php echo __("Are you sure you want to delete this comment?\\n\\nIt cannot be restored if you do this.", "comments"); ?>")) {
            notice--
            return false
        }

        notice--

        Comment.destroy(id)
        return false
    })
<?php endif; ?>
})

var editing = 0
var notice = 0
var Comment = {
    delete_animations: { height: "hide", margin: "hide", opacity: "hide" },
    delete_wrap: "",
    reload: function() {
        if ($(".comments:not(:header)").attr("id") == undefined) return;

        var id = $(".comments:not(:header)").attr("id").replace(/comments_/, "")
        if (editing == 0 && notice == 0 && $(".comments:not(:header)").children().length < <?php echo $config->comments_per_page; ?>) {
            $.ajax({ type: "post", dataType: "json", url: "<?php echo $config->chyrp_url; ?>/includes/ajax.php", data: "action=reload_comments&post_id="+id+"&last_comment="+$("#last_comment").val(), success: function(json) {
                $("#last_comment").val(json.last_comment)
                $.each(json.comment_ids, function(i, id) {
                    $.post("<?php echo $config->chyrp_url; ?>/includes/ajax.php", { action: "show_comment", comment_id: id }, function(data){
                        $(data).appendTo(".comments:not(:header)").hide().fadeIn("slow")
                    }, "html")
                })
            } })
        }
    },
    edit: function(id) {
        var open = true
        var close = function() {
            if (open) editing--
            open = false
        }
        var failed = function() {
            close()
            $("#comment_"+id).loader(true)
        }

        editing++
        $("#comment_"+id).loader()
        $.post("<?php echo $config->chyrp_url; ?>/includes/ajax.php", { action: "edit_comment", comment_id: id }, function(data) {
            if (data == "" || isError(data)) return failed()
            $("#comment_"+id).loader(true).fadeOut("fast", function(){ $(this).empty().append(data).fadeIn("fast", function(){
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
                $("#comment_cancel_edit_"+id).click(function(){
                    close()
                    $("#comment_"+id).loader()
                    $.post("<?php echo $config->chyrp_url; ?>/includes/ajax.php", { action: "show_comment", comment_id: id }, function(data){
                        $("#comment_"+id).loader(true).replaceWith(data)
                    })
                })
                $("#comment_edit_"+id).ajaxForm({ data: { hash: $("meta[name=chyrp-hash]").attr("content") }, beforeSubmit: function(){
                    $("#comment_"+id).loader()
                }, success: function(response){
                    if (isError(response)) return $("#comment_"+id).loader(true)
                    close()
                    $.post("<?php echo $config->chyrp_url; ?>/includes/ajax.php", { action: "show_comment", comment_id: id, reason: "edited" }, function(data) {
                        if (isError(data)) return $("#comment_"+id).loader(true)
                        $("#comment_"+id).loader(true)
                        $("#comment_"+id).fadeOut("fast", function(){
                            $(this).replaceWith(data).fadeIn("fast")
                        })
                    }, "html")
                }, error: function(){
                    $("#comment_"+id).loader(true)
                } })
            }) })
        }, "html").fail(failed)
    },
    destroy: function(id) {
        $("#comment_"+id).loader()
        $.post("<?php echo $config->chyrp_url; ?>/includes/ajax.php", { action: "delete_comment", id: id, hash: $("meta[name=chyrp-hash]").attr("content") }, function(response){
            $("#comment_"+id).loader(true)
            if (isError(response)) return

            if (Comment.delete_wrap != "")
                $("#comment_"+id).wrap(Comment.delete_wrap).parent().animate(Comment.delete_animations, function(){
                    $(this).remove()
                })
            else
                $("#comment_"+id).animate(Comment.delete_animations, function(){
                    $(this).remove()
                })

            if ($(".comment_count").length && $(".comment_plural").length) {
                var count = parseInt($(".comment_count:first").text())
                count--
                $(".comment_count").text(count)
                var plural = (count == 1) ? "" : "s"
                $(".comment_plural").text(plural)
            }
        }, "html").fail(function(){
            $("#comment_"+id).loader(true)
        })
    }
}
<?php Trigger::current()->call("comments_javascript"); ?>
<!-- --></script>
