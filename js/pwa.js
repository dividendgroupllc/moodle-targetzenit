// PWA QATLAMI (PWA_ARXITEKTURA.md, B6) — oddiy JS, AMD emas.
//
// Vazifalar:
//  1. Service worker ro'yxati (har sahifada, scope '/').
//  2. O'rnatish taklifi: Android — beforeinstallprompt; iOS — yo'riqnoma
//     (Apple avto-taklif bermaydi).
//  3. Push obunasi: FAQAT tugma bosilganda ruxsat so'raladi (avto-popup
//     bloklanadi va odamlar «Rad» bosadi). iOS'da push faqat o'rnatilgan
//     ilovada — avval o'rnatish yo'riqnomasi ko'rsatiladi.
//  4. Obuna sinxroni: brauzer obunani almashtirgan bo'lsa (pushsubscription-
//     change) keyingi kirishda server yangilanadi.
//
// Konfig: window.TZPWA (hook_callbacks::head_pwa beradi) —
//   {loggedin, vapid, s: {til satrlari}}. WS chaqiruvlar M.cfg orqali.
(function() {
    'use strict';

    var C = window.TZPWA || {};
    var S = C.s || {};
    var YOL = '/local/targetzenit';

    if (!('serviceWorker' in navigator)) {
        return;
    }
    navigator.serviceWorker.register(YOL + '/sw.php', {scope: '/'}).catch(function(e) {
        if (window.console) {
            console.warn('TZPWA sw:', e);
        }
    });

    // iOS aniqlash (iPadOS o'zini Mac deb tanishtiradi — maxTouchPoints ajratadi).
    var ios = /iphone|ipad|ipod/i.test(navigator.userAgent)
        || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    var ornatilgan = (window.matchMedia && matchMedia('(display-mode: standalone)').matches)
        || window.navigator.standalone === true;
    var installEvt = null;
    var obunaBor = false;   // haqiqiy pushManager obunasi bormi (sinxron() aniqlaydi)

    window.addEventListener('beforeinstallprompt', function(e) {
        e.preventDefault();
        installEvt = e;
        yangila();
    });
    window.addEventListener('appinstalled', function() {
        installEvt = null;
        yangila();
    });

    if (!C.loggedin) {
        return;   // o'rnatish/obuna UI faqat tizimga kirganlarga
    }

    // ------------------------------------------------------------ yordamchi
    function ws(method, args) {
        var cfg = window.M && M.cfg ? M.cfg : {wwwroot: '', sesskey: ''};
        return fetch(cfg.wwwroot + '/lib/ajax/service.php?sesskey=' + cfg.sesskey
                + '&info=' + method, {
            method: 'POST', credentials: 'same-origin',
            body: JSON.stringify([{index: 0, methodname: method, args: args}])
        }).then(function(r) { return r.json(); }).then(function(j) {
            if (!j || !j[0] || j[0].error) {
                throw new Error(j && j[0] && j[0].exception
                    ? j[0].exception.message : 'WS');
            }
            return j[0].data;
        });
    }
    function u8(b64url) {
        var pad = '='.repeat((4 - b64url.length % 4) % 4);
        var raw = atob((b64url + pad).replace(/-/g, '+').replace(/_/g, '/'));
        var a = new Uint8Array(raw.length);
        for (var i = 0; i < raw.length; i++) {
            a[i] = raw.charCodeAt(i);
        }
        return a;
    }
    function b64url(buf) {
        var s = '';
        var a = new Uint8Array(buf);
        for (var i = 0; i < a.length; i++) {
            s += String.fromCharCode(a[i]);
        }
        return btoa(s).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
    }
    function el(teg, cls, html) {
        var n = document.createElement(teg);
        if (cls) {
            n.className = cls;
        }
        if (html !== undefined) {
            n.innerHTML = html;
        }
        return n;
    }
    var SVG_QONGIROQ = '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 8a6 6 0 1 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.7 21a2 2 0 0 1-3.4 0"/></svg>';
    var SVG_YUKLASH = '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5" y="2" width="14" height="20" rx="3"/><path d="M12 7v7m0 0l-3-3m3 3l3-3"/></svg>';

    // Push bu muhitda umuman mumkinmi (iOS Safari tabida YO'Q).
    function pushBor() {
        return 'PushManager' in window && 'Notification' in window && C.vapid
            && !(ios && !ornatilgan);
    }
    function ornatishTaklifi() {
        return !ornatilgan && (installEvt !== null || ios);
    }

    // -------------------------------------------------------------- obuna
    function obuna() {
        return Notification.requestPermission().then(function(perm) {
            if (perm !== 'granted') {
                throw new Error(S.blocked || 'blocked');
            }
            return navigator.serviceWorker.ready;
        }).then(function(reg) {
            return reg.pushManager.subscribe({
                userVisibleOnly: true,
                applicationServerKey: u8(C.vapid)
            });
        }).then(function(sub) {
            return ws('message_tzpush_subscribe', {
                endpoint: sub.endpoint,
                p256dh: b64url(sub.getKey('p256dh')),
                auth: b64url(sub.getKey('auth')),
                useragent: navigator.userAgent.slice(0, 250)
            }).then(function() {
                obunaBor = true;
                try {
                    localStorage.setItem('tzpushep', sub.endpoint);
                } catch (e) { /* shaxsiy rejim */ }
            });
        });
    }

    // Jim sinxron: ruxsat berilgan-u obuna yangilangan bo'lsa serverga yozish.
    function sinxron() {
        if (!pushBor() || Notification.permission !== 'granted') {
            return;
        }
        navigator.serviceWorker.ready.then(function(reg) {
            return reg.pushManager.getSubscription().then(function(sub) {
                if (sub) {
                    return sub;
                }
                // Ruxsat berilgan, obuna yo'q (yangi SW, brauzer tozalagan) —
                // jim tiklaymiz: granted holatda prompt chiqmaydi.
                return reg.pushManager.subscribe({
                    userVisibleOnly: true,
                    applicationServerKey: u8(C.vapid)
                });
            });
        }).then(function(sub) {
            if (!sub) {
                return;
            }
            obunaBor = true;
            yangila();
            var eski = null;
            try {
                eski = localStorage.getItem('tzpushep');
            } catch (e) { /* bo'sh */ }
            if (eski !== sub.endpoint) {
                ws('message_tzpush_subscribe', {
                    endpoint: sub.endpoint,
                    p256dh: b64url(sub.getKey('p256dh')),
                    auth: b64url(sub.getKey('auth')),
                    useragent: navigator.userAgent.slice(0, 250)
                }).then(function() {
                    try {
                        localStorage.setItem('tzpushep', sub.endpoint);
                    } catch (e) { /* bo'sh */ }
                }).catch(function() { /* keyingi safar */ });
            }
        }).catch(function() { /* bo'sh */ });
    }

    // --------------------------------------------------------- iOS yo'riqnoma
    function iosModal(pushUchun) {
        var dim = el('div', 'tz-iosdim');
        var q = el('div', 'tz-iosmodal');
        q.appendChild(el('h3', '', S.ios_t || 'iPhone'));
        [S.ios_1, S.ios_2, S.ios_3].forEach(function(m, i) {
            q.appendChild(el('div', 'tz-ios-qadam',
                '<span>' + (i + 1) + '</span><p>' + (m || '') + '</p>'));
        });
        if (pushUchun) {
            q.appendChild(el('p', 'tz-ios-izoh', S.ios_push || ''));
        }
        var ok = el('button', 'tz-ios-ok', 'OK');
        ok.type = 'button';
        ok.addEventListener('click', function() {
            dim.remove();
        });
        dim.addEventListener('click', function(e) {
            if (e.target === dim) {
                dim.remove();
            }
        });
        q.appendChild(ok);
        dim.appendChild(q);
        document.body.appendChild(dim);
    }

    // ------------------------------------------------------- «Yana» qatorlari
    var sheetInstall = null;
    var sheetPush = null;

    function sheetQator(ikonka, matn, cb) {
        var a = el('button', 'tz-sheet-item tz-sheet-pwa', ikonka + '<span>' + matn + '</span>');
        a.type = 'button';
        a.addEventListener('click', cb);
        return a;
    }

    function sheetYarat() {
        var lang = document.querySelector('.tz-sheet-langrow');
        var sheet = document.querySelector('.tz-sheet');
        if (!sheet) {
            return;
        }
        var joy = lang || null;

        sheetInstall = sheetQator(SVG_YUKLASH, S.install || 'Install', function() {
            if (installEvt) {
                installEvt.prompt();
            } else {
                iosModal(false);
            }
        });
        sheetPush = sheetQator(SVG_QONGIROQ, S.push_on || 'Notifications', function() {
            if (ios && !ornatilgan) {
                iosModal(true);
                return;
            }
            obuna().then(yangila).catch(function(e) {
                alert((S.err || 'Error: {$a}').replace('{$a}', e.message || ''));
                yangila();
            });
        });
        sheet.insertBefore(sheetInstall, joy);
        sheet.insertBefore(sheetPush, joy);
    }

    // ------------------------------------------------------------- banner
    // Bitta yumshoq taklif kartasi (portal sahifalarining tepasida):
    // avval push (muhimroq), u hal bo'lgach o'rnatish. «Keyinroq» = 14 kun.
    function bannerYarat() {
        // Portal sahifalarida .tz-main; standart Moodle sahifasida (masalan
        // /my da qolgan oddiy xodim) #region-main — taklif hech kimga
        // «ko'rinmas» bo'lib qolmasin (2026-12-11, CEO hodisasi).
        var main = document.querySelector('.tz-main')
            || document.querySelector('#region-main');
        if (!main || document.querySelector('.tz-pwaban')) {
            return;
        }
        var keyin = 0;
        try {
            keyin = parseInt(localStorage.getItem('tzpwaban') || '0', 10);
        } catch (e) { /* bo'sh */ }
        if (Date.now() < keyin) {
            return;
        }

        var pushKerak = (pushBor() && Notification.permission === 'default')
            || (ios && !ornatilgan);
        var installKerak = ornatishTaklifi();
        if (!pushKerak && !installKerak) {
            return;
        }
        var pushRejim = pushKerak;   // ustuvorlik: bildirishnoma

        var ban = el('div', 'tz-pwaban');
        ban.appendChild(el('div', 'tz-pwaban-ic',
            pushRejim ? SVG_QONGIROQ : SVG_YUKLASH));
        ban.appendChild(el('div', 'tz-pwaban-m',
            '<b>' + (pushRejim ? (S.push || '') : (S.install || '')) + '</b>'
            + '<small>' + (pushRejim ? (S.push_sub || '') : (S.install_sub || '')) + '</small>'));
        var ha = el('button', 'tz-pwaban-ha',
            pushRejim ? (S.push_on || 'OK') : (S.install || 'OK'));
        ha.type = 'button';
        ha.addEventListener('click', function() {
            if (pushRejim) {
                if (ios && !ornatilgan) {
                    iosModal(true);
                    return;
                }
                obuna().then(function() {
                    ban.remove();
                    yangila();
                }).catch(function(e) {
                    alert((S.err || 'Error: {$a}').replace('{$a}', e.message || ''));
                });
            } else if (installEvt) {
                installEvt.prompt();
            } else {
                iosModal(false);
            }
        });
        var yoq = el('button', 'tz-pwaban-yoq', S.later || '×');
        yoq.type = 'button';
        yoq.addEventListener('click', function() {
            try {
                localStorage.setItem('tzpwaban',
                    String(Date.now() + 14 * 86400 * 1000));
            } catch (e) { /* bo'sh */ }
            ban.remove();
        });
        var tugmalar = el('div', 'tz-pwaban-btns');
        tugmalar.appendChild(ha);
        tugmalar.appendChild(yoq);
        ban.appendChild(tugmalar);
        main.insertBefore(ban, main.firstChild);
    }

    // Holatga qarab qatorlarni ko'rsatish/yashirish.
    function yangila() {
        if (sheetInstall) {
            sheetInstall.hidden = !ornatishTaklifi();
        }
        if (sheetPush) {
            var span = sheetPush.querySelector('span');
            if (ios && !ornatilgan) {
                sheetPush.hidden = false;
                span.textContent = S.push_on || '';
            } else if (!pushBor()) {
                sheetPush.hidden = true;
            } else if (Notification.permission === 'denied') {
                sheetPush.hidden = false;
                sheetPush.disabled = true;
                span.textContent = S.blocked || '';
            } else if (Notification.permission === 'granted' && obunaBor) {
                sheetPush.hidden = false;
                sheetPush.disabled = true;
                sheetPush.classList.add('tz-ok');
                span.textContent = S.push_ok || '';
            } else {
                sheetPush.hidden = false;
                span.textContent = S.push_on || '';
            }
        }
    }

    function boshla() {
        sheetYarat();
        bannerYarat();
        yangila();
        sinxron();
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boshla);
    } else {
        boshla();
    }
})();
