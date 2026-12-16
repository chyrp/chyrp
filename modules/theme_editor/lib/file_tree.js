$(function() {
    var tree = $(".theme-file-tree")
    var current = $("#theme_files").attr("data-file")

    tree.find("ul").hide()
    tree.find(".pft-dir > a").attr({ "role": "button", "aria-expanded": "false" })

    // Mark the file being edited and open its folders.
    tree.find(".pft-file a").filter(function() {
        var file = new URL(this.href).searchParams.get("file") || ""
        return current && file.replace(/^\/+/, "") == current
    }).addClass("active").attr("aria-current", "page").parents(".pft-dir").addClass("open")
      .children("ul").show().end()
      .children("a").attr("aria-expanded", "true")

    // Open and close folders.
    tree.on("click", ".pft-dir > a", function(event) {
        event.preventDefault()
        var open = $(this).parent().toggleClass("open").hasClass("open")
        $(this).attr("aria-expanded", String(open)).siblings("ul").slideToggle("fast")
    })
})
