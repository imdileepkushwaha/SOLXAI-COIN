(function () {
    var panel = document.getElementById('upMinePanel');
    if (!panel) return;

    var live = panel.getAttribute('data-live') === '1';
    var daily = parseFloat(panel.getAttribute('data-daily') || '0') || 0;
    var todayEl = document.getElementById('upMineToday');
    var hashEl = document.getElementById('upMineHash');
    var reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var hex = '0123456789abcdef';

    function pad(n, d) {
        return n.toFixed(d);
    }

    function secondsToday() {
        var now = new Date();
        var start = new Date(now.getFullYear(), now.getMonth(), now.getDate()).getTime();
        return Math.max(0, (now.getTime() - start) / 1000);
    }

    function renderToday() {
        if (!todayEl) return;
        if (!live || daily <= 0) {
            todayEl.textContent = '0.00 SOLX';
            return;
        }
        var mined = Math.min(daily, (secondsToday() / 86400) * daily);
        todayEl.textContent = pad(mined, 6) + ' SOLX';
    }

    function randomHash() {
        var out = '0x';
        for (var i = 0; i < 16; i++) {
            out += hex.charAt(Math.floor(Math.random() * 16));
        }
        return out;
    }

    renderToday();

    if (!live) {
        if (hashEl) hashEl.textContent = 'Miner paused';
        return;
    }

    setInterval(renderToday, reduceMotion ? 1000 : 80);
    if (hashEl) {
        setInterval(function () { hashEl.textContent = randomHash(); }, reduceMotion ? 1200 : 160);
        hashEl.textContent = randomHash();
    }
})();
