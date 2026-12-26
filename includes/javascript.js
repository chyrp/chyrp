$(function(){
    // Scan AJAX responses for errors.
    $(document).ajaxComplete(function(event, request){
        var response = request ? request.responseText : null
        if (isError(response))
            alert(response.replace(/(HEY_JAVASCRIPT_THIS_IS_AN_ERROR_JUST_SO_YOU_KNOW|<([^>]+)>\n?)/gm, ""))
    })

    $(".toggle_admin").click(function(){
        if (!$("#admin_bar:visible, #controls:visible").length)
            Cookie.destroy("hide_admin")
        else
            Cookie.set("hide_admin", "true", 30)

        $("#admin_bar, #controls").slideToggle()
        return false
    })

    if (Chyrp.data.ajax) Post.prepare_links()
})

var Route = {
    action: Chyrp.data.action
}

var site_url = Chyrp.data.chyrp_url

var Post = {
    delete_animations: { height: "hide", opacity: "hide" },
    delete_wrap: "<div></div>",
    id: 0,
    edit: function(id) {
        Post.id = id
        $("#post_"+id).loader()
        $.post(Chyrp.data.chyrp_url + "/includes/ajax.php", { action: "edit_post", id: id }, function(data) {
            $("#post_"+id).loader(true).fadeOut("fast", function(){
                $(this).replaceWith(data)
                $("#post_edit_form_"+id).css("opacity", 0).animate({ opacity: 1 }, function(){
                    $(document).trigger("chyrp:post_edit_form", [id])
                    $("#more_options_link_"+id).click(function(){
                        if ($("#more_options_"+id).css("display") == "none") {
                            $(this).empty().append(Chyrp.data.strings.fewer_options)
                            $("#more_options_"+id).slideDown(matchMedia("(prefers-reduced-motion: reduce)").matches ? 0 : "fast");
                        } else {
                            $(this).empty().append(Chyrp.data.strings.more_options)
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
                        $.post(Chyrp.data.chyrp_url + "/includes/ajax.php", {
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
                alert(Chyrp.data.strings.saved_as_draft)
            })
        } else if (Route.action == "drafts" && $("#post_edit_form_"+id+" select#status").val() != "draft") {
            $("#post_edit_form_"+id).loader(true).fadeOut("fast", function(){
                alert(Chyrp.data.strings.published)
            })
        } else {
            $.post(Chyrp.data.chyrp_url + "/includes/ajax.php", {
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
        $.post(Chyrp.data.chyrp_url + "/includes/ajax.php", { action: "delete_post", id: id, hash: $("meta[name=chyrp-hash]").attr("content") }, function(response) {
            $("#post_"+id).loader(true)
            if (isError(response)) return

            if (Post.delete_wrap != "")
                $("#post_"+id).wrap(Post.delete_wrap).parent().animate(Post.delete_animations, function(){
                    $(this).remove()

                    if (Route.action == "view")
                        window.location = Chyrp.data.url
                })
            else
                $("#post_"+id).animate(Post.delete_animations, function(){
                    $(this).remove()

                    if (Route.action == "view")
                        window.location = Chyrp.data.url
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
            if (!confirm(Chyrp.data.strings.confirm_delete_post)) return false
            var id = $(this).attr("id").replace(/post_delete_/, "")
            Post.destroy(id)
            return false
        })
    }
}

var LoadMore = {
    busy: false,
    failed: false,
    on_scroll: Chyrp.data.load_more === "scroll",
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
                page.filter("script").not("[type='application/json']").each(function() {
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

if (Chyrp.data.load_more === "click" || Chyrp.data.load_more === "scroll")
    $(LoadMore.init)
