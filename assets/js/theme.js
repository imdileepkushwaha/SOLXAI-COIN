/**
 * Light / Dark theme switcher (user + admin + franchise panels).
 * Admin default is dark and stores its own key so User panel stays light.
 */
(function () {
    var root = document.documentElement;
    var isAdmin = root.getAttribute('data-theme-scope') === 'admin';
    var KEY = isAdmin ? 'mlm-admin-theme' : 'mlm-theme';
    var DEFAULT = root.getAttribute('data-theme-default') === 'dark' ? 'dark' : 'light';

    function read() {
        try {
            var saved = localStorage.getItem(KEY);
            if (saved === 'dark' || saved === 'light') return saved;
        } catch (e) { /* ignore */ }
        return DEFAULT;
    }

    function apply(theme, persist) {
        var t = theme === 'dark' ? 'dark' : 'light';
        if (t === 'dark') {
            root.setAttribute('data-theme', 'dark');
        } else {
            root.removeAttribute('data-theme');
        }
        if (persist) {
            try {
                localStorage.setItem(KEY, t);
            } catch (e) { /* ignore */ }
        }
        syncButtons();
        try {
            root.dispatchEvent(new CustomEvent('mlm-themechange', { detail: { theme: t } }));
        } catch (e) { /* ignore */ }
    }

    function setSvgHidden(el, hide) {
        if (!el) return;
        // SVGElement.hidden is unreliable across browsers — use the attribute
        if (hide) el.setAttribute('hidden', '');
        else el.removeAttribute('hidden');
    }

    function syncButtons() {
        var dark = read() === 'dark';
        document.querySelectorAll('[data-theme-toggle]').forEach(function (btn) {
            setSvgHidden(btn.querySelector('.theme-ico-moon'), dark);
            setSvgHidden(btn.querySelector('.theme-ico-sun'), !dark);
            btn.setAttribute('aria-label', dark ? 'Switch to light mode' : 'Switch to dark mode');
            btn.setAttribute('title', dark ? 'Light mode' : 'Dark mode');
            btn.classList.toggle('is-dark', dark);
        });
    }

    function toggle() {
        apply(read() === 'dark' ? 'light' : 'dark', true);
    }

    window.MlmTheme = { get: read, apply: apply, toggle: toggle };

    // Match storage / page default without writing a preference yet.
    apply(read(), false);

    document.addEventListener('DOMContentLoaded', function () {
        syncButtons();
        document.querySelectorAll('[data-theme-toggle]').forEach(function (btn) {
            btn.addEventListener('click', function (e) {
                e.preventDefault();
                toggle();
            });
        });
    });
})();
