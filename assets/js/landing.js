(function () {
    var root = document.documentElement;
    var themeBtn = document.getElementById('lpThemeToggle');
    var header = document.getElementById('lpHeader');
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
            try { localStorage.setItem('solxai-public-theme', nextDark ? 'dark' : 'light'); } catch (e) {}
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

    if (poster && !reducedMotion && window.matchMedia('(pointer:fine)').matches) {
        poster.addEventListener('pointermove', function (ev) {
            var box = poster.getBoundingClientRect();
            var px = (ev.clientX - box.left) / box.width - 0.5;
            var py = (ev.clientY - box.top) / box.height - 0.5;
            poster.style.setProperty('--ry', (px * 4).toFixed(2) + 'deg');
            poster.style.setProperty('--rx', (-py * 3).toFixed(2) + 'deg');
        });
        poster.addEventListener('pointerleave', function () {
            poster.style.setProperty('--ry', '0deg');
            poster.style.setProperty('--rx', '0deg');
        });
    }

    var calc = document.querySelector('[data-calc]');
    if (calc) {
        var days = Number(calc.getAttribute('data-days')) || 22;
        var tabs = calc.querySelectorAll('[data-amount]');
        var money = function (n) {
            return '$' + n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        };
        var out = function (key, value) {
            calc.querySelector('[data-out="' + key + '"]').textContent = value;
        };
        tabs.forEach(function (tab) {
            tab.addEventListener('click', function () {
                var amount = Number(tab.getAttribute('data-amount'));
                var rate = Number(tab.getAttribute('data-rate'));
                var daily = amount * rate / 100;
                tabs.forEach(function (t) { t.setAttribute('aria-pressed', t === tab ? 'true' : 'false'); });
                out('rate', rate + '%');
                out('day', money(daily));
                out('month', money(daily * days));
            });
        });
    }

    var navLinks = document.querySelectorAll('[data-nav]');
    var sections = ['home', 'coin', 'packages', 'referrals', 'ranking', 'tour', 'how-it-works', 'roadmap', 'faq']
        .map(function (id) { return document.getElementById(id); })
        .filter(Boolean);

    function setActive(id) {
        navLinks.forEach(function (link) {
            var on = link.getAttribute('data-nav') === id;
            link.toggleAttribute('data-active', on);
            var chips = link.closest('.v19-nav-chips');
            if (on && chips && chips.offsetParent) {
                var left = link.offsetLeft - (chips.clientWidth - link.offsetWidth) / 2;
                chips.scrollTo({ left: Math.max(0, left), behavior: reducedMotion ? 'auto' : 'smooth' });
            }
        });
    }

    var activeChip = document.querySelector('.v19-nav-chips a[data-active]');
    if (activeChip && activeChip.parentElement.offsetParent) {
        var chipBar = activeChip.parentElement;
        chipBar.scrollLeft = Math.max(0, activeChip.offsetLeft - (chipBar.clientWidth - activeChip.offsetWidth) / 2);
    }

    var scrollLock = null;
    var scrollTimer = 0;

    function releaseScrollLock() {
        clearTimeout(scrollTimer);
        if (!scrollLock) return;
        setActive(scrollLock);
        scrollLock = null;
    }

    function holdScrollLock() {
        clearTimeout(scrollTimer);
        scrollTimer = setTimeout(releaseScrollLock, 160);
    }

    window.addEventListener('scroll', function () {
        if (scrollLock) holdScrollLock();
    }, { passive: true });

    document.addEventListener('click', function (ev) {
        if (ev.defaultPrevented || ev.button !== 0 || ev.metaKey || ev.ctrlKey || ev.shiftKey || ev.altKey) return;
        var link = ev.target.closest ? ev.target.closest('a[href^="#"]') : null;
        if (!link) return;
        var id = link.getAttribute('href').slice(1);
        var target = id ? document.getElementById(id) : null;
        if (!target) return;

        ev.preventDefault();
        var sticky = document.querySelector('.public-sticky');
        var offset = sticky ? sticky.getBoundingClientRect().height : 0;
        var top = id === 'home' ? 0 : target.getBoundingClientRect().top + window.scrollY - offset;
        top = Math.max(0, Math.min(top, root.scrollHeight - window.innerHeight));

        scrollLock = id;
        setActive(id);
        clearTimeout(scrollTimer);
        scrollTimer = setTimeout(releaseScrollLock, 400);
        window.scrollTo({ top: top, behavior: reducedMotion ? 'auto' : 'smooth' });

        if (window.history && history.replaceState) {
            history.replaceState(history.state, '', '#' + id);
        }
    });

    if (sections.length && 'IntersectionObserver' in window) {
        var observer = new IntersectionObserver(function (entries) {
            if (scrollLock) return;
            entries.forEach(function (entry) {
                if (entry.isIntersecting) setActive(entry.target.id);
            });
        }, { rootMargin: '-35% 0px -50% 0px', threshold: 0 });
        sections.forEach(function (section) { observer.observe(section); });
    }
})();
