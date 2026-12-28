(function () {
    function paint(el) {
        var text = (el.getAttribute('data-usdt-qr') || '').trim();
        if (!text || typeof qrcode !== 'function') return;
        try {
            var qr = qrcode(0, 'M');
            qr.addData(text);
            qr.make();
            el.innerHTML = qr.createImgTag(5, 8, 'USDT wallet QR');
            var img = el.querySelector('img');
            if (img) {
                img.style.width = '100%';
                img.style.height = 'auto';
                img.style.display = 'block';
            }
        } catch (e) {
            el.textContent = 'QR unavailable';
        }
    }

    function paintAll(root) {
        (root || document).querySelectorAll('[data-usdt-qr]').forEach(paint);
    }

    window.usdtPaintQr = paintAll;

    window.usdtExtractAddress = function (raw) {
        raw = String(raw || '').trim();
        var evm = raw.match(/0x[a-fA-F0-9]{40}/);
        if (evm) return evm[0];
        var tron = raw.match(/T[1-9A-HJ-NP-Za-km-z]{33}/);
        if (tron) return tron[0];
        return raw.replace(/\s+/g, '');
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () { paintAll(document); });
    } else {
        paintAll(document);
    }
})();
