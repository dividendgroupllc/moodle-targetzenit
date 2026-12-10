/*
 * Yozuv QO'RIQCHISI — yozuvni OCHGAN sahifada ishlaydi (dars.php, index.php).
 *
 * NEGA BU YERDA (dars 159 va 1749 saboqi): yozuv oynasi kichraytirilsa Chrome
 * uni muzlatadi va u O'ZI hech qanday signal bera olmaydi — taymerlari ham,
 * ogohlantirishlari ham u bilan birga qotadi. Natijada ikki darsda jami ~40
 * daqiqa ovoz jimgina yozilmay qolgan. O'qituvchi esa aynan shu — ochgan —
 * sahifada ishlab o'tiradi.
 *
 * Shuning uchun yozuv oynasi (recorder.js) har bo'lakda holatini postMessage
 * bilan shu yerga yuboradi: XABAR KELISHI TO'XTAGANINING O'ZI muammo belgisi,
 * ogohlantirishni esa muzlamagan sahifa beradi — qizil banner, ovozli signal,
 * brauzer bildirishnomasi.
 *
 * Ulanish: recorder.js -> window.opener.postMessage({tz:'tzrec', ...}).
 * Xabar turlari: 'holat' (yozuv ketyapti), 'tamom' (ataylab tugatildi),
 * 'yopildi' (oyna yozuv tugamasdan yopildi), 'xato' (qat'iy xato).
 */
(function () {
    'use strict';

    var holat = {};          // lessonid -> {vaqt, ovoz, devor, aktiv}
    var ac = null;           // ovozli signal (faqat user gesture'da yaratiladi)
    var banner = null;
    var timer = null;
    var oxirgiSignal = 0;

    /**
     * Yozuv tugmasi BOSILGANDA chaqiriladi (user gesture ichida):
     * AudioContext faqat shu paytda ishga tushadi, Notification ruxsati
     * so'rovi ham faqat shu paytda chiqadi. Keyin gesture bo'lmaydi —
     * muammo paytida so'rasak kech bo'lardi.
     */
    window.tzRecWatchArm = function () {
        try {
            var AC = window.AudioContext || window.webkitAudioContext;
            if (AC && !ac) { ac = new AC(); }
            if (ac && ac.state === 'suspended') { ac.resume(); }
        } catch (e) { ac = null; }
        try {
            if (window.Notification && Notification.permission === 'default') {
                Notification.requestPermission();
            }
        } catch (e) { /* qo'llamaydi */ }
        if (!timer) { timer = setInterval(tekshir, 10000); }
    };

    /** Ovozli + bildirishnomali signal — 30 soniyada ko'pi bilan bir marta. */
    function signal(matn) {
        var endi = Date.now();
        if (endi - oxirgiSignal < 30000) { return; }
        oxirgiSignal = endi;
        if (ac) {
            try {
                for (var i = 0; i < 3; i++) {
                    var o = ac.createOscillator();
                    var g = ac.createGain();
                    o.frequency.value = 880;
                    g.gain.value = 0.25;
                    o.connect(g);
                    g.connect(ac.destination);
                    var t = ac.currentTime + i * 0.4;
                    o.start(t);
                    o.stop(t + 0.25);
                }
            } catch (e) { /* ovozsiz davom etamiz */ }
        }
        try {
            if (window.Notification && Notification.permission === 'granted') {
                /* eslint-disable-next-line no-new */
                new Notification('Dars yozuvi', {body: matn});
            }
        } catch (e) { /* qo'llamaydi */ }
    }

    function korsat(matn) {
        if (!banner) {
            banner = document.createElement('div');
            banner.style.cssText = 'position:fixed;top:0;left:0;right:0;'
                + 'z-index:10000;background:#c0392b;color:#fff;padding:10px 16px;'
                + 'font-weight:bold;text-align:center;cursor:pointer;'
                + 'box-shadow:0 2px 8px rgba(0,0,0,.4)';
            banner.title = 'Yopish uchun bosing';
            banner.addEventListener('click', function () {
                banner.style.display = 'none';
            });
            document.body.appendChild(banner);
        }
        banner.textContent = matn;
        banner.style.display = 'block';
        signal(matn);
    }

    function yashir() {
        if (banner) { banner.style.display = 'none'; }
    }

    function tekshir() {
        var endi = Date.now();
        var matn = null;
        Object.keys(holat).forEach(function (k) {
            var h = holat[k];
            if (!h.aktiv) { return; }
            if (endi - h.vaqt > 60000) {
                // Sog'lom yozuv (yashiringanida ham) har ~15 soniyada bo'lak
                // bilan xabar yuboradi — 60 soniya jimlik = oyna muzlagan.
                matn = '⚠ DARS YOZUVI TO\'XTAB QOLGANGA O\'XSHAYDI — yozuv '
                    + 'oynasini oching va ko\'rinadigan joyda qoldiring!';
            } else if (h.devor - h.ovoz > 75) {
                // Oyna tirik, lekin ovoz yig'ilmayapti (yozuvchi/mikrofon).
                matn = '⚠ Dars yozuvi orqada qolmoqda (ovoz '
                    + Math.floor(h.ovoz / 60) + ' daq / o\'tgan vaqt '
                    + Math.floor(h.devor / 60) + ' daq) — yozuv oynasini tekshiring!';
            }
        });
        if (matn) {
            korsat(matn);
        } else {
            yashir();
        }
    }

    window.addEventListener('message', function (ev) {
        if (ev.origin !== window.location.origin) { return; }
        var d = ev.data;
        if (!d || d.tz !== 'tzrec' || !d.lessonid) { return; }
        var h = holat[d.lessonid] = holat[d.lessonid] || {};
        h.vaqt = Date.now();
        h.ovoz = d.ovoz || 0;
        h.devor = d.devor || 0;
        if (d.t === 'tamom') {
            h.aktiv = false;
            yashir();
        } else if (d.t === 'yopildi' || d.t === 'xato') {
            h.aktiv = false;
            oxirgiSignal = 0;   // bu signal kutilmagan — darhol chiqsin
            korsat(d.t === 'yopildi'
                ? '⚠ Yozuv oynasi yozuv tugamasdan yopildi — davom ettirish '
                    + 'uchun yozuv tugmasini qayta bosing.'
                : '⚠ Dars yozuvi xato bilan to\'xtadi — yozuv oynasini tekshiring.');
        } else {
            h.aktiv = true;
            if (!timer) { timer = setInterval(tekshir, 10000); }
        }
    });
}());
