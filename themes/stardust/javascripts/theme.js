try {
    var theme = localStorage.getItem("stardust-theme");
    if (theme == "light" || theme == "dark")
        document.documentElement.setAttribute("data-theme", theme);
} catch (e) {}

$(function(){
    var root = document.documentElement,
        system = window.matchMedia("(prefers-color-scheme: dark)"),
        toggle = $("#theme-toggle");

    function current() {
        return root.getAttribute("data-theme") || (system.matches ? "dark" : "light");
    }

    toggle.attr("aria-pressed", current() == "dark").prop("hidden", false).click(function(){
        var theme = (current() == "dark") ? "light" : "dark";

        try {
            if (theme == (system.matches ? "dark" : "light")) {
                root.removeAttribute("data-theme");
                localStorage.removeItem("stardust-theme");
            } else {
                root.setAttribute("data-theme", theme);
                localStorage.setItem("stardust-theme", theme);
            }
        } catch (e) {
            root.setAttribute("data-theme", theme);
        }

        toggle.attr("aria-pressed", theme == "dark");
    });

    system.addEventListener("change", function(){
        toggle.attr("aria-pressed", current() == "dark");
    });

    $(".notice, .warning, .message").
        append($("<button type=\"button\" class=\"sub\"></button>").text($("body").attr("data-hide"))).
        click(function(){
            $(this).fadeOut("fast");
        })
        .css("cursor", "pointer");

    $(document).on("click", ".comment_reply_link", function(){
        var body = $("#add_comment textarea[name=body]"),
            note = $("#add_comment p.replying");

        if (!note.length)
            note = $("<p class=\"replying\"></p>").insertBefore(body.closest("p"));

        note.empty().append(
            document.createTextNode($("#add_comment").attr("data-replying") + " "),
            $("<strong></strong>").text($(this).closest("li").find("cite strong").first().text()),
            " ",
            $("<a href=\"#\" class=\"cancel\"></a>").text($("#add_comment").attr("data-cancel")).click(function(){
                $("#parent_id").val(0);
                note.remove();
                return false;
            })
        );

        body[0].focus({ preventScroll: true });
    });

    function debug_room() {
        $("body").css("padding-bottom", $("#debug").outerHeight() || "");
    }

    function collapse_debug() {
        $("#debug").addClass("collapsed");
        $("#debug ul li").each(function(){
            $("<span class=\"sub\"> | "+ $(this).html() +"</span>").appendTo("#debug h5:first");
        });
        debug_room();
    }

    $("#debug .toggle").click(function(){
        if ($("#debug").hasClass("collapsed")) {
            Cookie.destroy("hide_debug");
            $("#debug h5:first span").remove();
            $("#debug").removeClass("collapsed");
            debug_room();
        } else {
            Cookie.set("hide_debug", "true", 30);
            collapse_debug();
        }
        return false;
    })

    $(document).on("keyup", "input#slug", function(e){
        if (/^([a-zA-Z0-9\-\._:]*)$/.test($(this).val()))
            $(this).css("background", "")
        else
            $(this).css("background", "#ff2222")
    })

    if (Cookie.get("hide_debug") == "true")
        collapse_debug();
    else
        debug_room();
})
