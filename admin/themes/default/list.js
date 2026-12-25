(function () {
    "use strict";

    document.addEventListener("submit", function (event) {
        var form = event.target;
        if (!form.closest(".list-top") || form.method.toLowerCase() !== "get")
            return;

        Array.prototype.forEach.call(form.elements, function (field) {
            if (field.name && field.name !== "action" && field.value === "")
                field.disabled = true;
        });
    });

    window.addEventListener("pageshow", function () {
        Array.prototype.forEach.call(document.querySelectorAll(".list-top [disabled]"), function (field) {
            field.disabled = false;
        });
    });

    document.addEventListener("click", function (event) {
        Array.prototype.forEach.call(document.querySelectorAll(".list-more[open]"), function (more) {
            if (!more.contains(event.target))
                more.open = false;
        });
    });

    document.addEventListener("keydown", function (event) {
        var more = event.target.closest && event.target.closest(".list-more[open]");
        if (event.key === "Escape" && more) {
            more.open = false;
            more.querySelector("summary").focus();
        }
    });

    var input = document.querySelector("[data-list-suggest]");
    if (!input)
        return;

    var list = document.getElementById(input.getAttribute("aria-controls"));
    var options = Array.prototype.slice.call(list.querySelectorAll("[role=option]"));
    var active = -1;

    function word() {
        var before = input.value.slice(0, input.selectionStart === null ? input.value.length : input.selectionStart);
        var match = before.match(/(\S*)$/);
        return match ? match[1].toLowerCase() : "";
    }

    function shown() {
        return options.filter(function (option) { return !option.hidden; });
    }

    function clear() {
        options.forEach(function (option) { option.removeAttribute("aria-selected"); });
        input.removeAttribute("aria-activedescendant");
        active = -1;
    }

    function mark(index) {
        var visible = shown();
        clear();

        if (visible.length === 0)
            return;

        active = (index + visible.length) % visible.length;

        visible[active].setAttribute("aria-selected", "true");
        input.setAttribute("aria-activedescendant", visible[active].id);
        visible[active].scrollIntoView({ block: "nearest" });
    }

    function open(show) {
        list.hidden = !show;
        input.setAttribute("aria-expanded", show ? "true" : "false");
        if (!show)
            clear();
    }

    function refresh() {
        var typed = word();
        var empty = input.value.trim() === "";
        var statuses = empty && options.some(function (option) { return option.hasAttribute("data-url"); });
        var count = 0;

        options.forEach(function (option) {
            var fits;

            if (option.hasAttribute("data-url")) {
                fits = statuses;
            } else {
                var token = option.getAttribute("data-token").toLowerCase();
                var label = option.textContent.toLowerCase();
                fits = !statuses && count < 8 && (typed === "" || token.indexOf(typed) === 0 || (typed.length > 1 && label.indexOf(typed) !== -1));
            }

            option.hidden = !fits;
            if (fits)
                count++;
        });

        open(count > 0);
        clear();
    }

    function pick(option) {
        if (option.hasAttribute("data-url")) {
            open(false);
            window.location.assign(option.getAttribute("data-url"));
            return;
        }

        var end = input.selectionStart === null ? input.value.length : input.selectionStart;
        var before = input.value.slice(0, end).replace(/\S*$/, "");
        var after = input.value.slice(end).replace(/^\S*/, "");
        var token = option.getAttribute("data-token");

        input.value = before + token + " " + after.replace(/^\s+/, "");
        var caret = (before + token + " ").length;
        input.setSelectionRange(caret, caret);
        open(false);
        input.focus();
    }

    input.addEventListener("focus", refresh);
    input.addEventListener("click", function () {
        if (list.hidden)
            refresh();
    });
    input.addEventListener("input", refresh);
    input.addEventListener("blur", function () { setTimeout(function () { open(false); }, 150); });

    input.addEventListener("keydown", function (event) {
        if (list.hidden) {
            if (event.key === "ArrowDown") {
                refresh();
                event.preventDefault();
            }
            return;
        }

        if (event.key === "ArrowDown" || event.key === "ArrowUp") {
            mark(active < 0 ? (event.key === "ArrowDown" ? 0 : -1) : active + (event.key === "ArrowDown" ? 1 : -1));
            event.preventDefault();
        } else if ((event.key === "Enter" || event.key === "Tab") && active >= 0) {
            pick(shown()[active]);
            event.preventDefault();
        } else if (event.key === "Escape") {
            open(false);
            event.preventDefault();
        }
    });

    list.addEventListener("mousedown", function (event) {
        var option = event.target.closest("[role=option]");
        if (option) {
            pick(option);
            event.preventDefault();
        }
    });
})();
