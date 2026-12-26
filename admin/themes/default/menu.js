(function () {
    var toggle = document.querySelector(".menu-toggle");

    if (!toggle)
        return;

    toggle.addEventListener("click", function () {
        toggle.setAttribute("aria-expanded", String(toggle.getAttribute("aria-expanded") !== "true"));
    });
})();
