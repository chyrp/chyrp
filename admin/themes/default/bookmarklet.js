(function(){
    var countdown = document.getElementById("countdown");

    if (countdown) {
        var left = 3;
        var tick = function(){
            left--

            if (left == 0)
                return self.close()

            countdown.textContent = countdown.getAttribute((left == 1) ? "data-one" : "data-two")
            setTimeout(tick, 1000)
        }

        document.getElementById("close_window").addEventListener("click", function(event){
            event.preventDefault()
            self.close()
        })

        setTimeout(tick, 1000)
        return
    }

    $(".navigation a").click(function(){
        var id = $(this).attr("data-feather")

        $(".navigation li").removeClass("selected")
        $("[id$='_form']").hide()
        $("#" + id + "_form").show()
        $(".nav_" + id).addClass("selected")
        return false
    })

    $(".navigation").sortable({
        axis: "x",
        containment: ".navigation",
        placeholder: "feathers_sort",
        opacity: 0.8,
        delay: 1,
        revert: true,
        start: function(e, ui){
            ui.placeholder.width(ui.item.width())
        },
        update: function(){
            $.post(Chyrp.data.chyrp_url + "/includes/ajax.php", "action=reorder_feathers&" + $(".navigation").sortable("serialize"))
        }
    })
})();
