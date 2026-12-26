try {
    var theme = localStorage.getItem("chyrp-admin-theme");
    if (theme == "light" || theme == "dark")
        document.documentElement.setAttribute("data-theme", theme);
} catch (e) {}
