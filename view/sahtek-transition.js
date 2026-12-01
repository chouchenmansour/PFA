document.addEventListener("DOMContentLoaded", () => {
    const transitionContainer = document.querySelector(".sahtek-transition");

    const tabCountKey = "sahtekOpenTabs";
    const tabRegisteredKey = "sahtekTabRegistered";
    let internalPageChange = false;

    function readOpenTabs() {
        const value = Number.parseInt(localStorage.getItem(tabCountKey) || "0", 10);
        return Number.isFinite(value) && value > 0 ? value : 0;
    }

    function registerTab() {
        if (sessionStorage.getItem(tabRegisteredKey) === "1") return;
        localStorage.setItem(tabCountKey, String(readOpenTabs() + 1));
        sessionStorage.setItem(tabRegisteredKey, "1");
    }

    function releaseTab() {
        if (sessionStorage.getItem(tabRegisteredKey) !== "1") return false;
        const remaining = Math.max(0, readOpenTabs() - 1);
        if (remaining === 0) {
            localStorage.removeItem(tabCountKey);
        } else {
            localStorage.setItem(tabCountKey, String(remaining));
        }
        sessionStorage.removeItem(tabRegisteredKey);
        return remaining === 0;
    }

    registerTab();

    const shouldEnter = sessionStorage.getItem("sahtekPageTransition") === "1";
    sessionStorage.removeItem("sahtekPageTransition");

    if (transitionContainer && shouldEnter) {
        document.body.classList.add("is-entering");
        setTimeout(() => {
            document.body.classList.remove("is-entering");
            document.body.classList.add("reset-position");
            void transitionContainer.offsetWidth;
            document.body.classList.remove("reset-position");
        }, 800);
    }

    function isRealPageNavigation(link, event) {
        if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
            return false;
        }

        if (link.target && link.target !== "_self") return false;
        if (link.hasAttribute("download")) return false;
        if (link.dataset.noTransition !== undefined) return false;
        if (link.hasAttribute("data-bs-toggle") || link.closest("[data-bs-toggle]")) return false;

        const href = link.getAttribute("href");
        if (!href || href.startsWith("#") || href.startsWith("mailto:") || href.startsWith("tel:") || href.startsWith("javascript:")) {
            return false;
        }

        let targetUrl;
        try {
            targetUrl = new URL(href, window.location.href);
        } catch (_) {
            return false;
        }

        if (targetUrl.origin !== window.location.origin) return false;
        if (targetUrl.pathname === window.location.pathname) return false;
        if (!targetUrl.pathname.toLowerCase().endsWith(".php")) return false;

        return true;
    }

    document.querySelectorAll("a[href]").forEach((link) => {
        link.addEventListener("click", (event) => {
            if (!isRealPageNavigation(link, event)) return;

            internalPageChange = true;
            if (!transitionContainer) return;

            event.preventDefault();
            sessionStorage.setItem("sahtekPageTransition", "1");
            document.body.classList.add("is-leaving");

            setTimeout(() => {
                window.location.href = link.href;
            }, 650);
        });
    });

    document.querySelectorAll("form").forEach((form) => {
        form.addEventListener("submit", () => {
            internalPageChange = true;
        });
    });

    window.addEventListener("pagehide", (event) => {
        if (event.persisted || internalPageChange) return;
        if (releaseTab() && navigator.sendBeacon) {
            navigator.sendBeacon("session_close.php");
        }
    });

    window.addEventListener("pageshow", () => {
        document.body.classList.remove("is-leaving");
    });
});
