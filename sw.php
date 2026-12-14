<?php
// SERVICE WORKER — PWA yuragi: push qabul qilish, bildirishnoma bosilganda
// sahifa ochish, aloqasizlikda offline sahifa. (PWA_ARXITEKTURA.md, B4)
//
// NEGA PHP: (1) `Service-Worker-Allowed: /` sarlavhasi — fayl
// /local/targetzenit/ ichida yotsa ham scope butun sayt bo'ladi;
// (2) VERSIYA SHTAMPI plagin versiyasidan olinadi — har deployda fayl
// bayti o'zgaradi va brauzer yangi SW'ni darhol o'rnatadi (aks holda
// eski SW haftalab yashashi mumkin).
//
// LOGIN YO'Q (ataylab): brauzer SW'ni sessiyasiz yuklaydi va yangilaydi.
//
// KESH SIYOSATI — MINIMAL: sahifalar KESHLANMAYDI (Moodle dinamik —
// sesskey, rollar, til), faqat navigatsiya xatosida offline sahifa.

define('NO_MOODLE_COOKIES', true);
// @codingStandardsIgnoreLine
require(__DIR__ . '/../../config.php');

header('Content-Type: text/javascript; charset=utf-8');
header('Service-Worker-Allowed: /');
// SW faylining o'zi keshlanmasin — yangilanish kechikmasin.
header('Cache-Control: no-cache');

$versiya = (string) get_config('local_targetzenit', 'version');
$p = '/local/targetzenit';
?>
'use strict';

const VERSIYA = '<?php echo $versiya; ?>';
const KESH = 'tzpwa-' + VERSIYA;
const OFFLINE = '<?php echo $p; ?>/offline.php';
const IKONKA = '<?php echo $p; ?>/pix/pwa/icon-192.png?v=3';
const KIRISH = '<?php echo $p; ?>/kirish.php';

// ------------------------------------------------------------------ o'rnatish
self.addEventListener('install', function(e) {
    e.waitUntil(
        caches.open(KESH)
            .then(function(c) { return c.addAll([OFFLINE, IKONKA]); })
            .then(function() { return self.skipWaiting(); })
    );
});

self.addEventListener('activate', function(e) {
    e.waitUntil(
        caches.keys().then(function(keys) {
            return Promise.all(keys
                .filter(function(k) { return k.indexOf('tzpwa-') === 0 && k !== KESH; })
                .map(function(k) { return caches.delete(k); }));
        }).then(function() { return self.clients.claim(); })
    );
});

// ------------------------------------------------- fetch: faqat navigatsiya
// Sahifalar doim tarmoqdan (Moodle dinamik). Tarmoq yiqilsa — offline sahifa.
self.addEventListener('fetch', function(e) {
    if (e.request.mode !== 'navigate') {
        return;   // qolgan so'rovlar brauzerning o'ziga
    }
    e.respondWith(
        fetch(e.request).catch(function() {
            return caches.match(OFFLINE);
        })
    );
});

// ------------------------------------------------------------------- push
// Payload formati sender.php dan: {title, body, url, tag}.
self.addEventListener('push', function(e) {
    var d = {};
    try {
        d = e.data ? e.data.json() : {};
    } catch (x) {
        d = {title: 'Target IS', body: e.data ? e.data.text() : ''};
    }
    e.waitUntil(self.registration.showNotification(d.title || 'Target IS', {
        body: d.body || '',
        icon: IKONKA,
        badge: IKONKA,
        tag: d.tag || 'tz',
        data: {url: d.url || KIRISH}
    }));
});

// Bosilganda: ochiq oynamiz bo'lsa o'shanga o'tamiz, bo'lmasa yangi oyna.
self.addEventListener('notificationclick', function(e) {
    e.notification.close();
    var url = new URL(e.notification.data && e.notification.data.url || KIRISH,
        self.location.origin).href;
    e.waitUntil(
        clients.matchAll({type: 'window', includeUncontrolled: true}).then(function(list) {
            for (var i = 0; i < list.length; i++) {
                if (list[i].url.indexOf(self.location.origin) === 0 && 'focus' in list[i]) {
                    if ('navigate' in list[i]) {
                        list[i].navigate(url);
                    }
                    return list[i].focus();
                }
            }
            return clients.openWindow(url);
        })
    );
});

// Obuna brauzer tomonidan almashtirilsa: shu yerda qayta obuna bo'lamiz,
// serverga yozish esa keyingi sahifa ochilishida (js/pwa.js sinxroni) —
// SW ichida sesskey yo'q, autentifikatsiyali WS chaqirib bo'lmaydi.
self.addEventListener('pushsubscriptionchange', function(e) {
    var opt = e.oldSubscription && e.oldSubscription.options;
    if (opt && opt.applicationServerKey) {
        e.waitUntil(self.registration.pushManager.subscribe({
            userVisibleOnly: true,
            applicationServerKey: opt.applicationServerKey
        }).catch(function() { /* keyingi kirishda pwa.js hal qiladi */ }));
    }
});
