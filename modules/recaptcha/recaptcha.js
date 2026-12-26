(function () {
    if (window.chyrpRecaptcha) return;
    window.chyrpRecaptcha = true;
    // Fetch a fresh token when the form is submitted (tokens expire after two minutes).
    document.addEventListener("submit", function (event) {
        var form = event.target, field = form.querySelector("input.chyrp-recaptcha");
        if (!field || form.getAttribute("data-recaptcha-ready")) return;
        event.preventDefault();
        var submitter = event.submitter;
        // Re-submit on the next tick: browsers ignore a submit requested while
        // this submit event is still being dispatched.
        var send = function (token) {
            setTimeout(function () {
                field.value = token || "";
                form.setAttribute("data-recaptcha-ready", "1");
                if (form.requestSubmit) form.requestSubmit(submitter); else form.submit();
                form.removeAttribute("data-recaptcha-ready");
            }, 0);
        };
        if (!window.grecaptcha) return send("");
        grecaptcha.ready(function () {
            grecaptcha.execute(field.getAttribute("data-sitekey"), { action: field.getAttribute("data-action") }).then(send, function () { send(""); });
        });
    }, true);
})();
