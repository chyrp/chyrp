            $(function(){
                function scanTags(){
                    var tags = $("#tags").val()
                    $(".tags_select a").each(function(){
                        if (tags && tag_pattern($(this).text()).test(tags))
                            $(this).addClass("tag_added")
                        else
                            $(this).removeClass("tag_added")
                    })
                }

                scanTags()

                $(document).on("click", ".tags_select a[data-tag]", function(){
                    add_tag($(this).attr("data-tag"))
                    return false
                })

                $("#tags").on("keyup", scanTags)

                $(".tag-cloud-name").draggable({
                    zIndex: 100,
                    revert: true
                });

                $(".post_tags tbody tr[id^=post_]").droppable({
                    accept: ".tag-cloud-name",
                    tolerance: "pointer",
                    activeClass: "active",
                    hoverClass: "hover",
                    drop: function(ev, ui) {
                        var post_id = $(this).attr("id").replace(/post_/, "");
                        var self = this;

                        $.ajax({
                            type: "post",
                            dataType: "json",
                            url: Chyrp.data.chyrp_url + "/includes/ajax.php",
                            data: {
                                action: "tag_post",
                                hash: $("meta[name=chyrp-hash]").attr("content"),
                                post: post_id,
                                name: $(ui.draggable).attr("data-name")
                            },
                            beforeSend: function(){
                                $(self).loader()
                            },
                            success: function(json){
                                $(self).loader(true)
                                $(self).find("td.tags").append($(document.createElement("a")).attr("href", json.url).addClass("tag dropped").text(json.tag), " ")
                            }
                        });
                    }
                });
            })

            function tag_pattern(name) {
                return new RegExp("(, ?|^)"+ name.replace(/[.*+?^${}()|[\]\\\/-]/g, "\\$&") +"(, ?|$)")
            }

            function add_tag(name) {
                if (tag_pattern(name).test($("#tags").val())) {
                    $("#tags").val($("#tags").val().replace(tag_pattern(name), function(match, before, after){
                        if (before && after)
                            return ", "
                        else
                            return ""
                    }))

                    $(".tags_select a").each(function(){
                        if ($(this).text() == name)
                            $(this).removeClass("tag_added")
                    })
                } else {
                    if ($("#tags").val() == "")
                        $("#tags").val(name)
                    else
                        $("#tags").val($("#tags").val().replace(/(, ?)?$/, "") +", "+ name)

                    $(".tags_select a").each(function(){
                        if ($(this).text() == name)
                            $(this).addClass("tag_added")
                    })
                }
            }
