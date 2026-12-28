(function () {
    var root = document.documentElement;
    var themeBtn = document.getElementById('lpThemeToggle');
    var header = document.getElementById('lpHeader');
    var hero = document.getElementById('home');
    var poster = document.getElementById('lpPoster');
    var backTop = document.getElementById('lpBackTop');
    var scrollProgress = document.getElementById('lpScrollProgress');
    var progressBar = scrollProgress ? scrollProgress.querySelector('i') : null;
    var progressRing = backTop ? backTop.querySelector('.lp-top-bar') : null;
    var reducedMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    function isDark() {
        return root.classList.contains('theme-dark');
    }

    function syncThemeButton() {
        if (!themeBtn) return;
        var dark = isDark();
        themeBtn.setAttribute('aria-label', dark ? 'Switch to light mode' : 'Switch to dark mode');
        themeBtn.innerHTML = dark
            ? '<i class="fa-regular fa-sun" aria-hidden="true"></i>'
            : '<i class="fa-regular fa-moon" aria-hidden="true"></i>';
    }

    syncThemeButton();

    if (themeBtn) {
        themeBtn.addEventListener('click', function () {
            var nextDark = !isDark();
            root.classList.toggle('theme-dark', nextDark);
            try { localStorage.setItem('yuvan-public-theme', nextDark ? 'dark' : 'light'); } catch (e) {}
            syncThemeButton();
        });
    }

    var ticking = false;
    function onScroll() {
        if (ticking) return;
        ticking = true;
        requestAnimationFrame(function () {
            ticking = false;
            var y = window.scrollY || root.scrollTop || 0;
            var max = Math.max(1, root.scrollHeight - window.innerHeight);
            var ratio = Math.min(1, Math.max(0, y / max));
            if (header) header.classList.toggle('is-scrolled', y > 18);
            root.toggleAttribute('data-scrolled', y > 18);
            if (progressBar) progressBar.style.transform = 'scaleX(' + ratio.toFixed(4) + ')';
            if (progressRing) progressRing.style.strokeDashoffset = String(138 - 138 * ratio);
            if (backTop) backTop.classList.toggle('is-visible', y > 560);
        });
    }
    onScroll();
    window.addEventListener('scroll', onScroll, { passive: true });
    window.addEventListener('resize', onScroll, { passive: true });

    if (backTop) {
        backTop.addEventListener('click', function () {
            window.scrollTo({ top: 0, behavior: reducedMotion ? 'auto' : 'smooth' });
        });
    }

    if (hero) {
        hero.addEventListener('pointermove', function (ev) {
            var box = hero.getBoundingClientRect();
            var x = ((ev.clientX - box.left) / box.width) * 100;
            var y = ((ev.clientY - box.top) / box.height) * 100;
            hero.style.setProperty('--hx', x + '%');
            hero.style.setProperty('--hy', y + '%');
        });
    }

    if (poster && window.matchMedia('(pointer:fine)').matches) {
        poster.addEventListener('pointermove', function (ev) {
            var box = poster.getBoundingClientRect();
            var px = (ev.clientX - box.left) / box.width - 0.5;
            var py = (ev.clientY - box.top) / box.height - 0.5;
            poster.style.setProperty('--ry', (px * 10).toFixed(2) + 'deg');
            poster.style.setProperty('--rx', (-py * 8).toFixed(2) + 'deg');
        });
        poster.addEventListener('pointerleave', function () {
            poster.style.setProperty('--ry', '0deg');
            poster.style.setProperty('--rx', '0deg');
        });
    }

    var navLinks = document.querySelectorAll('[data-nav]');
    var sections = ['home', 'study-model', 'how-it-works', 'tiers', 'workspace-tools', 'study-faq']
        .map(function (id) { return document.getElementById(id); })
        .filter(Boolean);

    function setActive(id) {
        navLinks.forEach(function (link) {
            var on = link.getAttribute('data-nav') === id;
            if (on) link.setAttribute('data-active', '');
            else link.removeAttribute('data-active');
            if (on && link.closest('.v19-nav-chips')) {
                link.scrollIntoView({ inline: 'center', block: 'nearest', behavior: 'smooth' });
            }
        });
    }

    if (sections.length && 'IntersectionObserver' in window) {
        var observer = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                if (entry.isIntersecting) setActive(entry.target.id);
            });
        }, { rootMargin: '-35% 0px -50% 0px', threshold: 0.05 });
        sections.forEach(function (section) { observer.observe(section); });
    }
})();
