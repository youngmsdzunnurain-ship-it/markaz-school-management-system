(function () {
    "use strict";

    window.markazGoBack = function (destination) {
        // Navigation controls have explicit destinations. Do not use browser
        // history here: it may point to an in-page action or an unrelated view.
        const target = destination || "/dashboard.html";
        let url;

        try {
            url = new URL(target, window.location.origin);
        } catch (_) {
            url = new URL("/dashboard.html", window.location.origin);
        }

        // Keep shared navigation inside MARKAZ.
        if (url.origin !== window.location.origin) {
            url = new URL("/dashboard.html", window.location.origin);
        }

        window.location.assign(url.href);
    };

    function addBackButton() {
        const path = window.location.pathname;
        let header = null;
        const fallback = "/dashboard.html";

        if (path.endsWith("/classes.html")) {
            header = document.querySelector(".classes-topbar");
        } else if (path.endsWith("/students.html")) {
            header = document.querySelector(".students-topbar");
        } else if (path.endsWith("/subjects/index.html")) {
            header = document.querySelector(".subjects-page > header");
        }

        if (!header) return;

        const content = header.querySelector(":scope > div");
        if (!content || header.querySelector("a[data-go-back]")) return;

        const link = document.createElement("a");
        link.href = fallback;
        link.className = "markaz-go-back";
        link.setAttribute("data-go-back", "");
        link.textContent = "← Go Back";
        content.insertBefore(link, content.firstChild);
    }

    document.addEventListener("click", function (event) {
        const link = event.target.closest("a[data-go-back]");
        if (!link) return;

        event.preventDefault();
        window.markazGoBack(link.getAttribute("href") || "/dashboard.html");
    });

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", addBackButton);
    } else {
        addBackButton();
    }
})();
