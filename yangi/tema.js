// Тёмная тема. Подключается в <head>, чтобы страница не мигала белым.
// На сайте: положить рядом с mobil.js и подключить в <head>.
(function() {
    'use strict';
    var root = document.documentElement;
    var system = window.matchMedia('(prefers-color-scheme: dark)');
    function get() {
        try { return localStorage.getItem('tzmTheme') || 'light'; } catch (e) { return 'light'; }
    }
    function apply() {
        var name = get();
        root.classList.toggle('tzm-dark', name === 'dark' || (name === 'auto' && system.matches));
        var meta = document.querySelector('meta[name=theme-color]');   // цвет строки браузера на телефоне
        if (meta) { meta.content = root.classList.contains('tzm-dark') ? '#070f1e' : '#bfc9d6'; }
    }
    window.tzmTheme = {
        get: get,
        set: function(name) {
            try { localStorage.setItem('tzmTheme', name); } catch (e) { /* тема не сохранится */ }
            apply();
        }
    };
    system.addEventListener('change', apply);
    window.addEventListener('storage', apply);
    apply();

    // Снег (minimal.css): место снежинок берём от часов, поэтому после перехода они там же, где были
    function snow() {
        var list = document.getAnimations ? document.getAnimations().filter(function(a) { return a.animationName === 'sn-fall'; }) : [];
        list.forEach(function(a) {
            var loop = a.effect.getTiming().duration;
            if (a.playState !== 'paused') { a.startTime = document.timeline.currentTime - Date.now() % loop; }
        });
        return list.length;
    }
    (function wait(n) {
        if ((!document.body || !snow()) && n < 120) { requestAnimationFrame(function() { wait(n + 1); }); }
    })(0);
    window.addEventListener('pageshow', function(e) { if (e.persisted) { snow(); } });

    // Переход между страницами: на это время содержимое получает своё имя (minimal.css)
    function turn(e) {
        if (!e.viewTransition) { return; }
        root.classList.add('nav-vt');
        var off = function() { root.classList.remove('nav-vt'); };
        e.viewTransition.ready.catch(function() {});
        e.viewTransition.finished.then(off, off);
    }
    window.addEventListener('pageswap', turn);
    window.addEventListener('pagereveal', turn);
})();
