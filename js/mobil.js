// MOBIL QOBIQ skripti — oddiy JS (AMD build kerak emas, recorder.js kabi).
//
// Uch kichik ish:
//  1. «Yana» paneli (bottom sheet): ochish/yopish, fon bosilsa va Escape'da
//     yopiladi, ochiq payt sahifa skroli qulflanadi.
//  2. Kun-chiplari (o'quvchi jadvali, telefon ko'rinishi): [data-tzkun]
//     tugmasi o'z kunini ko'rsatadi, qolganlarini yashiradi.
//  3. Muloqot: telefonda suhbat ochiq bo'lsa ro'yxat yashirin — «‹» tugmasi
//     ro'yxatga qaytaradi (CSS klass almashtiradi, sahifa qayta yuklanmaydi).
(function() {
    'use strict';

    function tayyor(fn) {
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', fn);
        } else {
            fn();
        }
    }

    tayyor(function() {
        // ------------------------------------------------ 1. «Yana» paneli
        var tugma = document.getElementById('tz-bnav-yana');
        var wrap = document.getElementById('tz-sheetwrap');
        if (tugma && wrap) {
            var och = function(holat) {
                wrap.hidden = !holat;
                tugma.setAttribute('aria-expanded', holat ? 'true' : 'false');
                // Sheet ochiq payt orqadagi sahifa surilmasin.
                document.body.style.overflow = holat ? 'hidden' : '';
            };
            tugma.addEventListener('click', function() {
                och(wrap.hidden);
            });
            wrap.addEventListener('click', function(e) {
                if (e.target.hasAttribute('data-tz-yop')) {
                    och(false);
                }
            });
            document.addEventListener('keydown', function(e) {
                if (e.key === 'Escape' && !wrap.hidden) {
                    och(false);
                }
            });
        }

        // ------------------------------------------------ 2. Kun-chiplari
        var chips = document.querySelectorAll('[data-tzkun]');
        if (chips.length) {
            // Faol kun chipi ekrandan tashqarida qolmasin (payshanba/juma).
            var faol = document.querySelector('.tz-jkun-chip.tz-on');
            if (faol && faol.scrollIntoView) {
                faol.scrollIntoView({inline: 'center', block: 'nearest'});
            }
            chips.forEach(function(c) {
                c.addEventListener('click', function() {
                    chips.forEach(function(x) {
                        x.classList.toggle('tz-on', x === c);
                    });
                    document.querySelectorAll('[data-tzkunbody]').forEach(function(p) {
                        p.hidden = (p.getAttribute('data-tzkunbody') !== c.getAttribute('data-tzkun'));
                    });
                });
            });
        }

        // ------------------------------------------------ 3. Muloqot orqaga
        var orqaga = document.getElementById('tz-mchat-back');
        if (orqaga) {
            orqaga.addEventListener('click', function(e) {
                e.preventDefault();
                var w = document.querySelector('.tz-chatwrap');
                if (w) {
                    w.classList.remove('tz-conv-ochiq');
                }
            });
        }
    });
})();
