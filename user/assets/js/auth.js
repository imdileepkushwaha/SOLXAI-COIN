(function () {
    var root = document.documentElement;
    var btn = document.getElementById('ulogThemeToggle');
    if (!btn) return;

    function isDark() {
        return root.classList.contains('theme-dark');
    }

    function sync() {
        var dark = isDark();
        btn.setAttribute('aria-label', dark ? 'Switch to light mode' : 'Switch to dark mode');
        btn.innerHTML = dark
            ? '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg>'
            : '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M21 14.5A8.5 8.5 0 1110.5 3 7 7 0 0021 14.5z"/></svg>';
    }

    sync();
    btn.addEventListener('click', function () {
        var nextDark = !isDark();
        root.classList.toggle('theme-dark', nextDark);
        var key = document.body.getAttribute('data-theme-key') || 'yuvan-public-theme';
        try { localStorage.setItem(key, nextDark ? 'dark' : 'light'); } catch (e) {}
        sync();
    });
})();

(function () {
    var meter = document.querySelector('[data-strength]');
    var pw = document.getElementById('password');
    var confirm = document.getElementById('password_confirm');
    var match = document.querySelector('[data-match]');
    if (!meter || !pw) return;
    var label = meter.querySelector('small');
    var names = ['Strength', 'Weak', 'Fair', 'Good', 'Strong'];

    function update() {
        var v = pw.value;
        var score = 0;
        if (v.length >= 6) {
            score = 1;
            if (v.length >= 10) score++;
            if (/[a-z]/.test(v) && /[A-Z]/.test(v)) score++;
            if (/\d/.test(v) && /[^A-Za-z0-9]/.test(v)) score++;
            else if (/\d/.test(v) || /[^A-Za-z0-9]/.test(v)) score = Math.min(4, score + 1);
        } else if (v.length) {
            score = 1;
        }
        meter.setAttribute('data-level', String(score));
        label.textContent = v.length && v.length < 6 ? 'Too short' : names[score];

        if (match && confirm) {
            var same = confirm.value === v;
            match.textContent = confirm.value ? (same ? 'Passwords match' : 'Passwords do not match') : '';
            match.classList.toggle('is-ok', !!confirm.value && same);
            match.classList.toggle('is-bad', !!confirm.value && !same);
        }
    }
    pw.addEventListener('input', update);
    if (confirm) confirm.addEventListener('input', update);
    update();
})();
