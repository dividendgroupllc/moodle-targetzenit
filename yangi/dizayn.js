// Yangi dizayn skriptlari. build_design.py bilan yig'ilgan.

/* ==== fan rangi ==== */
// Fan rangi: ro'yxat Moodle'dan (yangi.php FAN_RANGLARI), yangi fan — nomidan hisoblanadi.
window.tzmRang = (function() {
    var list = {};
    try { list = JSON.parse(document.getElementById('tz-yangi-matn').textContent).fanlar || {}; } catch (e) { /* ro'yxatsiz */ }
    return function(name) {
        var text = name.trim().toUpperCase(), hash = 0;
        if (Object.prototype.hasOwnProperty.call(list, text)) { return list[text]; }
        for (var i = 0; i < text.length; i++) { hash = (hash * 33 + text.charCodeAt(i)) % 9973; }
        return hash % 14;
    };
})();

// Fanning to'liq nomi: MATH => «Математика». Ro'yxatda yo'q fan o'z nomi bilan qoladi.
window.tzmFan = (function () {
  const FULL = {
    'MATH': ['Математика', 'Matematika', 'Maths'],
    'PHYSICS': ['Физика', 'Fizika', 'Physics'],
    'BIO': ['Биология', 'Biologiya', 'Biology'],
    'BIOLOGY': ['Биология', 'Biologiya', 'Biology'],
    'P.E / GYM': ['Физкультура', 'Jismoniy tarbiya', 'PE'],
    'ENGLISH': ['Английский язык', 'Ingliz tili', 'English'],
    'RUS': ['Русский язык', 'Rus tili', 'Russian'],
    'FINANCE': ['Финансы', 'Moliya', 'Finance'],
    'GER': ['Немецкий язык', 'Nemis tili', 'German'],
    'UZBEK': ['Узбекский язык', 'O‘zbek tili', 'Uzbek'],
    'CHINESE': ['Китайский язык', 'Xitoy tili', 'Chinese'],
    'BUS': ['Бизнес', 'Biznes', 'Business'],
    'ECO': ['Экономика', 'Iqtisodiyot', 'Economics'],
    'AI': ['Искусственный интеллект', 'Sun’iy intellekt', 'Artificial intelligence'],
    'IT': ['Информационные технологии', 'Axborot texnologiyalari', 'Information technology'],
    'SCIENCE': ['Естественные науки', 'Tabiiy fanlar', 'Science'],
    'CHEMISTRY': ['Химия', 'Kimyo', 'Chemistry'],
    'GEO': ['География', 'Geografiya', 'Geography'],
    'HIST.W': ['Всемирная история', 'Jahon tarixi', 'World history'],
    'HIST.U': ['История Узбекистана', 'O‘zbekiston tarixi', 'History of Uzbekistan'],
    'HISTORY': ['История', 'Tarix', 'History'],
    'MUSIC': ['Музыка', 'Musiqa', 'Music'],
    'ART': ['Рисование', 'Tasviriy san’at', 'Art'],
    'CHESS': ['Шахматы', 'Shaxmat', 'Chess'],
    'ROBOTICS': ['Робототехника', 'Robototexnika', 'Robotics']
  };
  const LOC = { ru: 0, uz: 1, en: 2 }[(document.documentElement.lang || 'uz').slice(0, 2)] ?? 1;
  return function (name) {
    const key = name.trim().toUpperCase();
    return document.body.classList.contains('tz-rang') && Object.prototype.hasOwnProperty.call(FULL, key) ? FULL[key][LOC] : name;
  };
})();

/* ==== mobil ==== */
// Мобильный вид: подписи столбцов для карточек (оценки и оплаты).
// Заголовки берутся из самой таблицы, поэтому работают на UZ, RU и EN.
// Этот код нужно добавить в local/targetzenit/js/mobil.js
(function() {
    'use strict';
    function cards() {
        document.querySelectorAll('.tz-baholarim, .tz-tolov-doc .tbl, .tz-scroll .tz-dir-table, .tz-kc-tbl').forEach(function(table) {
            if (!table.tHead) { return; }
            var heads = Array.from(table.tHead.rows[0].cells, function(th) { return th.textContent.trim(); });
            Array.from(table.rows).forEach(function(row) {
                if (row.parentNode === table.tHead) { return; }
                var col = 0;
                Array.from(row.cells).forEach(function(td) {
                    if (td.colSpan === 1 && heads[col]) { td.setAttribute('data-label', heads[col]); }
                    if (/^[—·\s]*$/.test(td.textContent)) { td.setAttribute('data-empty', ''); }
                    col += td.colSpan;
                });
            });
            table.classList.add('tzm-cards');
        });
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', cards);
    } else {
        cards();
    }
})();

// Мобильный вид: цвет предмета по его названию (один предмет всегда одного цвета).
// Этот код тоже нужно добавить в local/targetzenit/js/mobil.js
(function() {
    'use strict';
    function colors() {
        document.querySelectorAll('.tz-oqp .tzp-lesson').forEach(function(lesson) {
            var name = lesson.querySelector('.tzp-what b, .tzp-what a');
            if (!name || !lesson.querySelector('.tzp-time')) { return; }
            // «10 A(full) — BIO · CHSB» → «BIO»
            var text = name.textContent.split('—').pop().split('·')[0].trim().toUpperCase();
            lesson.setAttribute('data-tzm-c', window.tzmRang(text));
        });
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', colors);
    } else {
        colors();
    }
})();

// ===== Мобильный вид: срочное сверху, свайп дней, тема, график =====
// Этот код тоже нужно добавить в local/targetzenit/js/mobil.js
(function() {
    'use strict';
    var lang = (document.documentElement.lang || 'ru').slice(0, 2);
    var TEXT = {
        ru: {
            urgent: 'Срочно', late: 'Просрочено', was: 'срок был', today: 'Сдать сегодня', tomorrow: 'Сдать завтра', until: 'до',
            theme: 'Тема', light: 'Светлая', dark: 'Тёмная', auto: 'Как в системе',
            chart: 'График оценок', chartSub: 'Чем длиннее полоска, тем выше оценка за экзамен.',
            chartNote: 'Если по предмету было два экзамена, под полоской написано, выросла оценка или упала.',
            up: 'Выросла', down: 'Упала', same: 'Не изменилась', change: 'было {a}, стало {b}'
        },
        uz: {
            urgent: 'Shoshilinch', late: 'Muddati o‘tgan', was: 'muddat', today: 'Bugun topshirish kerak', tomorrow: 'Ertaga topshirish kerak', until: 'gacha',
            theme: 'Mavzu', light: 'Yorug‘', dark: 'Qorong‘i', auto: 'Tizimdagidek',
            chart: 'Baholar grafigi', chartSub: 'Chiziq qancha uzun bo‘lsa, imtihon bahosi shuncha yuqori.',
            chartNote: 'Fandan ikkita imtihon bo‘lgan bo‘lsa, chiziq ostida baho oshgani yoki tushgani yozilgan.',
            up: 'Oshdi', down: 'Tushdi', same: 'O‘zgarmadi', change: 'oldin {a}, hozir {b}'
        },
        en: {
            urgent: 'Urgent', late: 'Overdue', was: 'was due', today: 'Due today', tomorrow: 'Due tomorrow', until: 'by',
            theme: 'Theme', light: 'Light', dark: 'Dark', auto: 'Same as system',
            chart: 'Grade chart', chartSub: 'The longer the bar, the higher the exam grade.',
            chartNote: 'If a subject had two exams, the text under the bar says whether the grade went up or down.',
            up: 'Up', down: 'Down', same: 'No change', change: 'was {a}, now {b}'
        }
    };
    var T = TEXT[lang] || TEXT.ru;

    function el(tag, cls, text) {
        var node = document.createElement(tag);
        if (cls) { node.className = cls; }
        if (text !== undefined) { node.textContent = text; }
        return node;
    }

    // --- Даты портала: «14/12/26, 18:00», «18-дек. 23:59», «14-dekabr» ---
    var MONTHS = [['янв', 'yan', 'jan'], ['фев', 'fev', 'feb'], ['мар', 'mar'], ['апр', 'apr'], ['мая', 'май', 'may'], ['июн', 'iyun', 'jun'],
        ['июл', 'iyul', 'jul'], ['авг', 'avg', 'aug'], ['сен', 'sen', 'sep'], ['окт', 'okt', 'oct'], ['ноя', 'noy', 'nov'], ['дек', 'dek', 'dec']];
    function parseDate(text) {
        var m = text.match(/(\d{1,2})\/(\d{1,2})\/(\d{2,4})(?:,?\s*(\d{1,2}):(\d{2}))?/);
        if (m) {
            return new Date(m[3].length === 2 ? 2000 + +m[3] : +m[3], m[2] - 1, +m[1], m[4] ? +m[4] : 23, m[5] ? +m[5] : 59);
        }
        m = text.match(/(\d{1,2})[-\s]+(\p{L}{3,})\.?(?:,?\s*(\d{1,2}):(\d{2}))?/u);
        if (!m) { return null; }
        var month = MONTHS.findIndex(function(names) {
            return names.some(function(n) { return m[2].toLowerCase().indexOf(n) === 0; });
        });
        if (month < 0) { return null; }
        // Год в тексте не указан: берём ближайший к сегодняшнему дню
        var now = new Date();
        return [-1, 0, 1].map(function(d) {
            return new Date(now.getFullYear() + d, month, +m[1], m[3] ? +m[3] : 23, m[4] ? +m[4] : 59);
        }).sort(function(a, b) { return Math.abs(a - now) - Math.abs(b - now); })[0];
    }
    function two(n) { return (n < 10 ? '0' : '') + n; }
    function dayNumber(d) { return Math.round(Date.UTC(d.getFullYear(), d.getMonth(), d.getDate()) / 864e5); }

    // --- Срочное сверху. Срок берём со страницы урока: на главной портал пишет дату, когда задано ---
    function getPage(url) {
        return fetch(url, {credentials: 'same-origin'}).then(function(r) {
            if (!r.ok) { throw new Error(r.status); }
            return r.text();
        }).then(function(html) { return new DOMParser().parseFromString(html, 'text/html'); });
    }
    function homework(todo) {
        var link = todo && todo.querySelector('a[href]');
        if (!link) { return Promise.resolve([]); }
        return getPage(link.href).then(function(doc) {
            var cards = Array.from(doc.querySelectorAll('.tz-oqp .tzp-card')).filter(function(c) { return c.querySelector('a.tzp-btn-pri[href]'); });
            return Promise.all(cards.slice(0, 6).map(function(card) {
                var url = new URL(card.querySelector('a.tzp-btn-pri').getAttribute('href'), link.href).href;
                var topic = card.querySelector('.tz-dl-topic');
                return getPage(url).then(function(lesson) {
                    var pill = lesson.querySelector('.tz-top-holat .tz-pill');
                    var due = pill && parseDate(pill.textContent);
                    if (!due) { return null; }
                    return {title: card.querySelector('.tzp-h3').textContent.trim(), topic: topic ? topic.textContent.trim() : '', url: url, due: +due, hw: true};
                }).catch(function() { return null; });
            }));
        }).catch(function() { return []; });
    }
    function duties() {
        var link = document.querySelector('a.tz-sheet-item[href*="ishlar"]');
        if (!link || !link.querySelector('.tz-mbadge')) { return Promise.resolve([]); }
        return getPage(link.href).then(function(doc) {
            return Array.from(doc.querySelectorAll('a.tz-elon-item[href]')).filter(function(a) {
                return a.querySelector('.tz-elon-tmuhim');
            }).map(function(a) {
                var sub = a.querySelector('.tzp-sub');
                var due = sub && parseDate(sub.textContent);
                return due && {title: a.querySelector('b').textContent.trim(), topic: '', url: new URL(a.getAttribute('href'), link.href).href, due: +due};
            });
        }).catch(function() { return []; });
    }
    function showUrgent(items) {
        var cols = document.querySelector('.tz-oqp > .tzp-cols');
        var now = new Date();
        items.filter(function(i) { return i.hw; }).forEach(function(i) {
            // Исправляем срок в списке «Задания» и ведём сразу на урок
            document.querySelectorAll('.tzp-todo li').forEach(function(li) {
                var b = li.querySelector('a b');
                var small = li.querySelector('small');
                if (!b || b.textContent.indexOf(i.title) !== 0 || (small && small.textContent.trim() !== i.topic)) { return; }
                var d = new Date(i.due);
                b.textContent = b.textContent.replace(/\d{1,2}[-\s]\p{L}+\.?\s*$/u, two(d.getDate()) + '.' + two(d.getMonth() + 1) + ', ' + two(d.getHours()) + ':' + two(d.getMinutes()));
                li.querySelector('a').href = i.url;
            });
        });
        var urgent = items.filter(function(i) { return i.due < now || dayNumber(new Date(i.due)) - dayNumber(now) <= 1; });
        if (!cols || !urgent.length || document.querySelector('.tzm-urgent')) { return; }
        var box = el('section', 'tzm-urgent');
        box.appendChild(el('h2', 'tzp-h3', T.urgent));
        urgent.sort(function(a, b) { return a.due - b.due; }).forEach(function(i) {
            var d = new Date(i.due);
            var time = two(d.getHours()) + ':' + two(d.getMinutes());
            var when = i.due < now ? T.late + ' · ' + T.was + ' ' + two(d.getDate()) + '.' + two(d.getMonth() + 1) + ', ' + time
                : (dayNumber(d) === dayNumber(now) ? T.today : T.tomorrow) + (lang === 'uz' ? ', ' + time + ' ' + T.until : ' ' + T.until + ' ' + time);
            var a = el('a', 'tzm-urgent-item');
            a.href = i.url;
            a.appendChild(el('b', '', i.title));
            if (i.topic) { a.appendChild(el('span', '', i.topic)); }
            a.appendChild(el('small', '', when));
            box.appendChild(a);
        });
        cols.before(box);
    }
    function urgentTop() {
        // Только главная страница ученика
        if (!document.querySelector('.tz-oqp-left > .tzp-card .tzp-lesson, .tz-oqp-right .tzp-todo') || !document.querySelector('.tz-oqp-right')) { return; }
        var todo = document.querySelector('.tz-oqp .tzp-todo');
        var key = 'tzmUrgent:' + lang + ':' + (todo ? todo.textContent.length : 0);
        try {
            var saved = JSON.parse(sessionStorage.getItem(key));
            if (saved && Date.now() - saved.at < 3e5 && Date.now() >= saved.at) { showUrgent(saved.items); return; }
        } catch (e) { /* хранилище недоступно: просто загрузим заново */ }
        Promise.all([homework(todo), duties()]).then(function(r) {
            var items = r[0].concat(r[1]).filter(Boolean);
            try { sessionStorage.setItem(key, JSON.stringify({at: Date.now(), items: items})); } catch (e) { /* не страшно */ }
            showUrgent(items);
        });
    }

    // --- Свайп дней в расписании ---
    function swipeDays() {
        var box = document.querySelector('.tz-oqp-mobjadval');
        var row = box && box.querySelector('.tz-jkunlar');
        if (!row) { return; }
        var start = null;
        function go(step) {
            var chips = Array.from(box.querySelectorAll('.tz-jkun-chip'));
            var next = chips[chips.findIndex(function(c) { return c.classList.contains('tz-on'); }) + step];
            if (!next) { return; }
            next.click();
            row.scrollTo({left: next.offsetLeft - row.offsetLeft - (row.clientWidth - next.offsetWidth) / 2, behavior: 'smooth'});
            var body = box.querySelector('[data-tzkunbody="' + next.getAttribute('data-tzkun') + '"]');
            if (body) {
                body.classList.remove('tzm-from-right', 'tzm-from-left');
                void body.offsetWidth;
                body.classList.add(step > 0 ? 'tzm-from-right' : 'tzm-from-left');
            }
        }
        box.addEventListener('touchstart', function(e) {
            start = e.touches.length === 1 && !row.contains(e.target) ? {x: e.touches[0].clientX, y: e.touches[0].clientY} : null;
        }, {passive: true});
        box.addEventListener('touchend', function(e) {
            if (!start) { return; }
            var dx = e.changedTouches[0].clientX - start.x;
            var dy = e.changedTouches[0].clientY - start.y;
            start = null;
            if (Math.abs(dx) > 50 && Math.abs(dx) > Math.abs(dy) * 1.5) { go(dx < 0 ? 1 : -1); }
        }, {passive: true});
        box.addEventListener('touchcancel', function() { start = null; }, {passive: true});
    }

    // --- Переключатель темы в шторке «Ещё» ---
    function themeSwitch() {
        var langs = document.querySelector('.tz-sheet-langrow');
        if (!langs || !window.tzmTheme) { return; }
        var row = el('div', 'tzm-theme');
        row.setAttribute('role', 'group');
        row.setAttribute('aria-label', T.theme);
        function mark() {
            row.querySelectorAll('button').forEach(function(b) {
                b.setAttribute('aria-pressed', b.dataset.name === window.tzmTheme.get() ? 'true' : 'false');
            });
        }
        ['light', 'dark', 'auto'].forEach(function(name) {
            var b = el('button', '', T[name]);
            b.type = 'button';
            b.dataset.name = name;
            b.addEventListener('click', function() { window.tzmTheme.set(name); mark(); });
            row.appendChild(b);
        });
        mark();
        langs.before(row);
    }

    // --- Кнопка «График оценок» вверху «Моих оценок» ---
    function chartLink() {
        var tabs = document.querySelector('.tz-oqp > .tz-vtabs');
        var exams = document.querySelector('a.tz-sheet-item[href*="imt"]');
        if (!tabs || !exams || !document.querySelector('.tz-baholarim')) { return; }
        var link = el('a', 'tzm-link', T.chart);
        link.href = exams.href + '#tzm-chart';
        tabs.after(link);
    }

    // --- График: оценки за экзамены по предметам, данные из таблицы ниже ---
    function examChart() {
        var table = document.querySelector('.tz-oqp .tzp-card .tz-dir-table:has(th:nth-child(5):last-child)');
        if (!table) { return; }
        var subjects = {};
        Array.from(table.tBodies[0].rows).forEach(function(row) {
            if (row.cells.length !== 5) { return; }
            var grade = parseFloat(row.cells[4].textContent.replace(',', '.'));
            var date = parseDate(row.cells[2].textContent);
            if (!(grade >= 1 && grade <= 5) || !date) { return; }
            var name = row.cells[1].textContent.split('—').pop().trim();
            (subjects[name] = subjects[name] || []).push({g: grade, d: date});
        });
        var names = Object.keys(subjects);
        if (names.length < 2) { return; }
        names.forEach(function(n) { subjects[n].sort(function(a, b) { return a.d - b.d; }); });
        function last(n) { return subjects[n][subjects[n].length - 1].g; }
        names.sort(function(a, b) {   // сначала предметы, где видно изменение, потом по оценке
            return (subjects[b].length > 1) - (subjects[a].length > 1) || last(b) - last(a) || a.localeCompare(b);
        });
        var card = el('section', 'tzp-card tzm-chart');
        card.id = 'tzm-chart';
        card.appendChild(el('h2', 'tzp-h3', T.chart));
        card.appendChild(el('p', 'tzp-sub', T.chartSub));
        var list = el('ul', 'tzm-bars');
        names.forEach(function(n) {
            var all = subjects[n];
            var li = el('li');
            var head = el('div', 'tzm-bar-head');
            head.appendChild(el('span', '', n));
            head.appendChild(el('b', '', last(n)));
            li.appendChild(head);
            var bar = el('div', 'tzm-bar');
            bar.setAttribute('aria-hidden', 'true');
            var fill = el('i');
            fill.style.width = last(n) / 5 * 100 + '%';
            bar.appendChild(fill);
            li.appendChild(bar);
            if (all.length > 1) {
                var before = all[all.length - 2].g;
                var diff = last(n) - before;
                li.appendChild(el('small', diff > 0 ? 'tzm-up' : diff < 0 ? 'tzm-down' : '',
                    (diff > 0 ? '▲ ' + T.up : diff < 0 ? '▼ ' + T.down : T.same) + ': ' + T.change.replace('{a}', before).replace('{b}', last(n))));
            }
            list.appendChild(li);
        });
        card.appendChild(list);
        card.appendChild(el('p', 'tzm-small', T.chartNote));
        var results = table.closest('.tzp-card');
        results.before(card);
        if (location.hash === '#tzm-chart') {
            var toCard = function() { card.scrollIntoView({behavior: 'instant', block: 'start'}); };
            toCard();
            if (document.readyState !== 'complete') {   // после загрузки браузер может сам вернуть страницу наверх
                window.addEventListener('load', function() { setTimeout(toCard, 0); }, {once: true});
            }
        }
    }

    var done = false;
    function init() {
        if (done) { return; }
        done = true;
        document.documentElement.classList.add('tzm-phone');
        [urgentTop, swipeDays, chartLink, examChart].forEach(function(f) {
            try { f(); } catch (e) { if (window.console) { console.error(e); } }
        });
    }
    if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', init); } else { init(); }
})();

/* ==== app ==== */
// Новое поведение портала: тема, ближайший урок, цвета предметов, подсказки.
(function () {
  'use strict';
  const $$ = (q, root) => [...(root || document).querySelectorAll(q)];
  const $ = (q) => document.querySelector(q);

  // --- Всплывающее сообщение вместо системного окна ---
  let toast, timer;
  window.portalToast = (text) => {
    if (!toast) {
      toast = document.createElement('div');
      toast.className = 'toast-msg';
      toast.setAttribute('role', 'status');
      document.body.append(toast);
    }
    toast.textContent = text;
    toast.classList.add('is-on');
    clearTimeout(timer);
    timer = setTimeout(() => toast.classList.remove('is-on'), 3500);
  };

  // --- Кнопка темы в шапке ---
  $('.theme-btn')?.addEventListener('click', () => {
    const dark = document.documentElement.classList.contains('tzm-dark');
    window.tzmTheme.set(dark ? 'light' : 'dark');
    $$('.tzm-theme button').forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.name === window.tzmTheme.get())));
  });

  // --- Цвета предметов в таблице расписания (тот же расчёт, что в mobil.js) ---
  $$('.tz-oqp-deskjadval td a').forEach((a) => {
    const text = (a.querySelector('.tz-dl-subj') || a).textContent.trim().toUpperCase(); // только предмет, без учителя
    a.dataset.tzmC = window.tzmRang(text);
  });

  // --- Часы и ход дня на «Сегодня»: время, дата, отсчёт до урока, шкала уроков ---
  const LESSON_MIN = 45;
  let M = {}; // тексты на языке пользователя, их отдаёт Moodle
  try { M = JSON.parse(document.getElementById('tz-yangi-matn').textContent); } catch (e) { /* без текстов */ }
  const LOC = (document.documentElement.lang || 'ru').slice(0, 2);
  const fill = (s, x) => String(s || '').replace('{x}', x);
  function dayCard() {
    const card = $('#day-card');
    if (!card) return;
    // Узбекских названий в браузерах часто нет, поэтому держим свои
    const UZ_D = ['Yakshanba', 'Dushanba', 'Seshanba', 'Chorshanba', 'Payshanba', 'Juma', 'Shanba'];
    const UZ_M = ['yanvar', 'fevral', 'mart', 'aprel', 'may', 'iyun', 'iyul', 'avgust', 'sentabr', 'oktabr', 'noyabr', 'dekabr'];
    const dayName = LOC === 'uz' ? { format: (d) => UZ_D[d.getDay()] + ', ' + d.getDate() + '-' + UZ_M[d.getMonth()] + ' ' + d.getFullYear() }
      : new Intl.DateTimeFormat(LOC, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
    const ymd = (s) => s.split('-').map((n, i) => n - (i === 1 ? 1 : 0));
    const HOLIDAY = card.dataset.from && card.dataset.back ? { from: ymd(card.dataset.from), back: ymd(card.dataset.back) } : null;
    const pad = (n) => String(n).padStart(2, '0');
    const hm = (m) => pad(Math.floor(m / 60)) + ':' + pad(m % 60);
    const forms = String(M.kun || '').split('|');
    const plural = (n) => n + ' ' + (LOC === 'ru' ? forms[{ one: 0, few: 1 }[new Intl.PluralRules('ru').select(n)] ?? 2] : forms[n === 1 ? 0 : forms.length - 1]);
    const span = (m) => ((m >= 60 ? Math.floor(m / 60) + ' ' + M.soat + ' ' : '') + (m % 60 || !m ? (m % 60) + ' ' + M.daq : '')).trim();
    // пишем в страницу, только если текст изменился: перевод следит за каждой правкой
    const put = (el, t) => { if (el.dataset.v !== t) { el.dataset.v = t; el.textContent = t; } };

    const lessons = $$('.tz-oqp-left .tzp-lesson:not(.tzp-det)').filter((row) => /^\d{1,2}:\d{2}/.test(row.querySelector('.tzp-time b').textContent)).map((row) => {
      const [h, m] = row.querySelector('.tzp-time b').textContent.split(':').map(Number);
      return { row, name: row.querySelector('.tzp-what b').textContent, start: h * 60 + m, end: Number(row.dataset.oxir) || h * 60 + m + LESSON_MIN };
    });
    const rows = lessons.slice();
    lessons.length = 0;
    rows.forEach((r) => {
      const twin = lessons.find((l) => l.start === r.start);
      if (!twin) lessons.push({ ...r });
      else { twin.end = Math.max(twin.end, r.end); if (!twin.name.split(' / ').includes(r.name)) twin.name += ' / ' + r.name; }
    });
    const first = lessons.length ? lessons[0].start : 0;
    const last = lessons.length ? lessons[lessons.length - 1].end : 0;
    const at = (m) => ((m - first) / (last - first)) * 100 + '%';

    const line = $('.day-line');
    line.hidden = !lessons.length;
    const marks = lessons.map((l) => {
      const i = document.createElement('i');
      const name = document.createElement('span');
      const time = document.createElement('small');
      name.textContent = l.name;
      time.textContent = hm(l.start);
      i.style.left = at(l.start);
      i.style.width = ((l.end - l.start) / (last - first)) * 100 + '%';
      i.append(name, time);
      line.append(i);
      return i;
    });
    const pin = document.createElement('b');
    line.append(pin);

    const facts = [0, 1, 2].map(() => {
      const d = document.createElement('div');
      d.append(document.createElement('small'), document.createElement('b'));
      $('.day-facts').append(d);
      return d;
    });
    const fact = (i, label, value) => { put(facts[i].children[0], label); put(facts[i].children[1], value); };

    let minute = -1;
    function tick() {
      const now = new Date();
      const t = now.getHours() * 60 + now.getMinutes();
      put($('.day-clock small'), pad(now.getSeconds()));
      if (t === minute) return;
      minute = t;
      put($('.day-clock b'), hm(t));
      put($('.day-date'), dayName.format(now).replace(/^./, (c) => c.toUpperCase()));

      const cur = lessons.find((l) => l.start <= t && t < l.end);
      const next = lessons.find((l) => l.start > t);
      lessons.forEach((l, i) => {
        marks[i].className = l.end <= t ? 'is-done' : l === cur ? 'is-now' : '';
      });
      rows.forEach((r) => {
        r.row.classList.toggle('tzp-past', r.end <= t);
        r.row.classList.toggle('is-next', !!(cur || next) && r.start === (cur || next).start);
      });
      pin.hidden = t < first || t > last;
      pin.style.left = at(t);

      const [a, b, c] = $('.day-next').children;
      if (cur) {
        put(a, M.hozir); put(b, window.tzmFan(cur.name)); put(c, fill(M.tugashiga, span(cur.end - t)));
      } else if (next) {
        put(a, t < first ? M.birinchi : M.keyingi); put(b, window.tzmFan(next.name)); put(c, hm(next.start) + ' · ' + fill(M.keyin, span(next.start - t)));
      } else {
        const off = !lessons.length && card.dataset.dam; put(a, off ? M.yoq : M.bugunhammasi); put(b, off || (lessons.length ? M.tugadi : M.yoq)); put(c, (off && card.dataset.damizoh) || M.dam);
      }
      card.classList.toggle('is-over', !cur && !next);

      fact(0, M.qoldi, lessons.filter((l) => l.end > t).length + ' / ' + lessons.length);
      const today = new Date(now.getFullYear(), now.getMonth(), now.getDate());
      const days = (d) => Math.round((new Date(...d) - today) / 864e5);
      const dd = (n) => plural(n);
      const toHoliday = (HOLIDAY ? days(HOLIDAY.from) : 0);
      const toLessons = (HOLIDAY ? days(HOLIDAY.back) : 0);
      facts[1].hidden = toLessons <= 0;
      if (toHoliday > 0) fact(1, M.tatilgacha, dd(toHoliday));
      else if (toLessons > 0) fact(1, M.tatil, dd(toLessons));
      fact(2, M.yangiyil, dd(days([now.getFullYear() + 1, 0, 1])));
    }
    tick();
    setInterval(tick, 1000);
  }
  dayCard();

  // --- История оценок открывается и с клавиатуры ---
  $$('.tz-frow').forEach((r) => {
    r.tabIndex = 0;
    r.setAttribute('aria-expanded', 'false');
    r.addEventListener('keydown', (e) => {
      if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); r.click(); }
    });
  });

  // --- Выбранный день расписания всегда виден целиком ---
  $$('.tz-jkun-chip').forEach((c) => c.addEventListener('click', () => c.scrollIntoView({ inline: 'center', block: 'nearest', behavior: 'smooth' })));

  // --- Меню «Ещё»: фокус внутрь при открытии и обратно при закрытии ---
  const wrap = $('#tz-sheetwrap');
  const more = $('#tz-bnav-yana');
  if (wrap && more) {
    new MutationObserver(() => {
      if (!wrap.hidden) wrap.querySelector('a').focus({ preventScroll: true });
      else if (wrap.contains(document.activeElement) || document.activeElement === document.body) more.focus({ preventScroll: true });
    }).observe(wrap, { attributes: true, attributeFilter: ['hidden'] });
    wrap.addEventListener('keydown', (e) => {
      if (e.key !== 'Tab') return;
      const all = $$('a, button', wrap);
      const edge = e.shiftKey ? all[0] : all[all.length - 1];
      if (document.activeElement === edge) { e.preventDefault(); (e.shiftKey ? all[all.length - 1] : all[0]).focus(); }
    });
    // На телефоне меню «Ещё» закрывается свайпом вниз: шторка едет за пальцем, отпустил ниже порога — закрылась
    const sheet = wrap.querySelector('.tz-sheet');
    const dim = wrap.querySelector('.tz-mdim');
    const phone = matchMedia('(max-width: 719px)');
    let drag = null;
    const reset = () => {
      sheet.classList.remove('is-drag', 'is-snap');
      sheet.style.transform = '';
      if (dim) dim.style.opacity = '';
    };
    sheet.addEventListener('touchstart', (e) => {
      if (!phone.matches || e.touches.length !== 1) { drag = null; return; }
      drag = { y: e.touches[0].clientY, t: Date.now(), dy: 0, on: false, top: sheet.scrollTop <= 0 };
    }, { passive: true });
    sheet.addEventListener('touchmove', (e) => {
      if (!drag) return;
      const dy = e.touches[0].clientY - drag.y;
      if (!drag.on) {
        if (!drag.top || dy < 6) { if (dy < -6) drag = null; return; } // тянут вверх — обычная прокрутка
        drag.on = true;
        sheet.classList.add('is-drag');
      }
      e.preventDefault();
      drag.dy = Math.max(0, dy);
      sheet.style.transform = 'translateY(' + drag.dy + 'px)';
      if (dim) dim.style.opacity = String(Math.max(0.15, 1 - drag.dy / sheet.offsetHeight));
    }, { passive: false });
    const end = () => {
      if (!drag || !drag.on) { drag = null; return; }
      const speed = drag.dy / Math.max(1, Date.now() - drag.t);
      const shut = drag.dy > Math.min(140, sheet.offsetHeight * 0.25) || speed > 0.6;
      drag = null;
      sheet.classList.remove('is-drag');
      sheet.classList.add('is-snap');
      // палец уже ушёл: не даём «отпусканию» сработать как нажатию на раздел
      const stop = (ev) => { ev.preventDefault(); ev.stopPropagation(); };
      sheet.addEventListener('click', stop, { capture: true, once: true });
      setTimeout(() => sheet.removeEventListener('click', stop, true), 350);
      if (shut) {
        sheet.style.transform = 'translateY(100%)';
        if (dim) dim.style.opacity = '0';
        setTimeout(() => { wrap.querySelector('[data-tz-yop]').click(); reset(); }, 260);
      } else {
        sheet.style.transform = '';
        if (dim) dim.style.opacity = '';
        setTimeout(reset, 300);
      }
    };
    sheet.addEventListener('touchend', end);
    sheet.addEventListener('touchcancel', end);

    // Если окно стало широким, меню «Ещё» больше не нужно
    matchMedia('(min-width: 1100px)').addEventListener('change', (e) => {
      if (e.matches && !wrap.hidden) wrap.querySelector('[data-tz-yop]').click();
    });
  }

  // --- Боковое меню: группы сворачиваются. «Финансы» прячутся сами, если меню не влезает по высоте ---
  const nav = $('.tz-nav');
  if (nav) {
    const KEY = 'tzmNavGroups';
    let saved = {};
    try { saved = JSON.parse(localStorage.getItem(KEY) || '{}'); } catch (e) { /* выбор не сохранится */ }
    const set = (item, open) => {
      item.g.classList.toggle('is-shut', !open);
      item.btn.setAttribute('aria-expanded', String(open));
    };
    const groups = $$('.nav-group', nav).map((g, i) => {
      const title = g.querySelector(':scope > p');
      if (!title) return null;
      const name = title.textContent.trim();
      const list = document.createElement('div');
      list.className = 'nav-group-list';
      list.id = 'tz-navg-' + i;
      const inner = document.createElement('div');
      while (title.nextSibling) inner.append(title.nextSibling);
      list.append(inner);
      g.append(list);
      const btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'nav-group-btn';
      btn.textContent = name;
      btn.setAttribute('aria-controls', list.id);
      title.textContent = '';
      title.append(btn);
      const item = { g, btn, name, here: !!g.querySelector('.tz-on') };
      btn.addEventListener('click', () => {
        const opening = g.classList.contains('is-shut');
        // Запоминаем только то, что закрыли руками. Открытая группа сама уберёт лишние, если места мало
        if (opening) delete saved[name]; else saved[name] = false;
        try { localStorage.setItem(KEY, JSON.stringify(saved)); } catch (e) { /* не сохранится */ }
        pinned = opening ? item : (pinned === item ? null : pinned);
        fit(true);
      });
      return item;
    }).filter(Boolean);

    let pinned = null; // группа, которую только что открыли руками: её не сворачиваем
    const overflows = () => nav.scrollHeight > nav.clientHeight + 1;
    // Какие группы открыть: всё, что не закрыто руками, а если не влезает,
    // сворачиваем снизу вверх: Финансы, Связь, Школа, Учёба. Группу текущей страницы и открытую руками не трогаем
    function plan() {
      groups.forEach((x) => set(x, x.here || x === pinned || saved[x.name] !== false));
      const spare = groups.filter((x) => !x.here && x !== pinned).reverse();
      for (const x of spare) {
        if (!overflows()) break;
        set(x, false);
      }
      return groups.map((x) => !x.g.classList.contains('is-shut'));
    }
    // Мерить нужно без анимации, иначе высота ещё старая. Потом возвращаем как было и включаем анимацию
    function fit(animate) {
      const before = groups.map((x) => !x.g.classList.contains('is-shut'));
      nav.classList.add('is-measuring');
      const after = plan();
      if (animate) {
        groups.forEach((x, i) => set(x, before[i]));
        void nav.offsetHeight;
        nav.classList.remove('is-measuring');
        groups.forEach((x, i) => set(x, after[i]));
      } else {
        void nav.offsetHeight;
        nav.classList.remove('is-measuring');
      }
    }
    fit(false);
    let wait;
    addEventListener('resize', () => { clearTimeout(wait); wait = setTimeout(() => fit(true), 120); });
  }
}());

/* ==== motion ==== */
// Движение: наклон плиток расписания, счётчики, смена темы.
(function () {
  'use strict';
  const $$ = (q) => [...document.querySelectorAll(q)];
  const calm = matchMedia('(prefers-reduced-motion: reduce)');

  // Переход между страницами прервался (например, изменили размер окна): это не ошибка
  addEventListener('pageswap', (e) => e.viewTransition?.ready.catch(() => {}));

  // Порядковые номера, чтобы элементы появлялись друг за другом
  $$('.tzp-card, [data-tzkunbody]').forEach((box) => box.querySelectorAll('.tzp-lesson').forEach((r, i) => r.style.setProperty('--i', i)));
  $$('.tz-oqp-deskjadval a').forEach((a, i) => a.style.setProperty('--i', i));

  // Ячейка расписания наклоняется к курсору
  document.querySelector('.tz-oqp-deskjadval')?.addEventListener('pointermove', (e) => {
    const a = e.target.closest('a');
    if (!a || calm.matches) return;
    const x = e.offsetX / a.offsetWidth - 0.5;
    const y = e.offsetY / a.offsetHeight - 0.5;
    a.style.setProperty('--ty', x * 26 + 'deg');
    a.style.setProperty('--tx', -y * 26 + 'deg');
  }, { passive: true });

  // Счётчики посещаемости
  if (!calm.matches) {
    $$('.tz-stat-num').forEach((el) => {
      const final = el.textContent;
      const m = final.match(/^(\d+)(%?)$/);
      if (!m || m[1] === '0') return;
      const start = performance.now();
      (function step(now) {
        const t = Math.max(0, Math.min(1, (now - start) / 1000));
        el.textContent = t < 1 ? Math.round(m[1] * (1 - Math.pow(1 - t, 4))) + m[2] : final;
        if (t < 1) requestAnimationFrame(step);
      }(start));
      setTimeout(() => { el.textContent = final; }, 1200); // если вкладка в фоне
    });
  }

  // Тема раскрывается кругом от кнопки
  // круг расходится от кнопки профиля (там теперь выбор темы)
  const set = window.tzmTheme && window.tzmTheme.set;
  if (set && document.startViewTransition) {
    window.tzmTheme.set = (name) => {
      if (calm.matches) { set(name); return; }
      const root = document.documentElement;
      const btn = document.querySelector('.tz-prof-btn, .tz-top-avatar');
      if (!btn) { set(name); return; }
      const r = btn.getBoundingClientRect();
      root.style.setProperty('--x', r.left + r.width / 2 + 'px');
      root.style.setProperty('--y', r.top + r.height / 2 + 'px');
      root.classList.add('theme-vt');
      const vt = document.startViewTransition(() => set(name));
      vt.ready.catch(() => {}); // размер окна изменился: тема просто сменится без эффекта
      vt.finished.finally(() => root.classList.remove('theme-vt'));
    };
  }
}());

/* ==== buttons ==== */
// Кнопки: наклон к курсору, нажатие и волна. Вид описан в buttons.css.
(function () {
  'use strict';
  const KEYS = '.tzp-btn,.btn,.tzc-btn,.tz-hr-btn,.tzm-link,.tzm-urgent-item,.tzp-card .tzp-sub a,' +
    '.tz-dir-chip,.tz-jkun-chip,.tz-kc-nbtn:not(.tz-kc-noff),.tz-sheet-item,.theme-btn,#tz-mchat-back';
  const calm = matchMedia('(prefers-reduced-motion: reduce)');
  const find = (e) => (e.target.closest ? e.target.closest(KEYS) : null);
  let tilted = null;
  let pressed = null;
  let pressedAt = 0;

  // 3D-слой живёт, пока кнопку трогают, и ещё немного, чтобы доиграла пружина
  const timers = new WeakMap();
  function wake(el) { clearTimeout(timers.get(el)); el.classList.add('is-live'); }
  function rest(el) {
    clearTimeout(timers.get(el));
    timers.set(el, setTimeout(() => {
      if (el !== tilted && el !== pressed) el.classList.remove('is-live');
    }, 800));
  }

  function tilt(el, e) {
    const r = el.getBoundingClientRect();
    const x = Math.max(0, Math.min(1, (e.clientX - r.left) / r.width));
    const y = Math.max(0, Math.min(1, (e.clientY - r.top) / r.height));
    const k = Math.min(1, 150 / r.width); // широкие кнопки наклоняются слабее
    el.style.setProperty('--rx', ((x * 2 - 1) * k).toFixed(3));
    el.style.setProperty('--ry', ((y * 2 - 1) * k).toFixed(3));
    el.style.setProperty('--mx', (x * 100).toFixed(1) + '%');
    el.style.setProperty('--my', (y * 100).toFixed(1) + '%');
  }
  function level() {
    if (!tilted) return;
    tilted.style.removeProperty('--rx');
    tilted.style.removeProperty('--ry');
    rest(tilted);
    tilted = null;
  }
  function follow(e) {
    const el = find(e);
    if (el !== tilted) level();
    if (!el || calm.matches) return;
    tilted = el;
    wake(el);
    tilt(el, e);
  }

  document.addEventListener('pointermove', (e) => { if (e.pointerType === 'mouse') follow(e); }, { passive: true });
  document.documentElement.addEventListener('pointerleave', level);

  // Быстрый тап короче анимации, поэтому держим кнопку нажатой хотя бы 120 мс
  document.addEventListener('pointerdown', (e) => {
    const el = find(e);
    if (!el || e.button !== 0) return;
    follow(e);
    pressed?.classList.remove('is-press');
    pressed = el;
    pressedAt = performance.now();
    el.classList.add('is-press');
  }, { passive: true });
  function release(e) {
    const el = pressed;
    if (!el) return;
    pressed = null;
    setTimeout(() => {
      if (pressed !== el) el.classList.remove('is-press');
      if (e.pointerType !== 'mouse' && tilted === el) level();
      rest(el);
    }, Math.max(0, 120 - (performance.now() - pressedAt)));
  }
  addEventListener('pointerup', release);
  addEventListener('pointercancel', release);
  addEventListener('dragend', release);
  addEventListener('pageshow', () => document.querySelectorAll('.is-press').forEach((b) => b.classList.remove('is-press')));

  // Волна: от курсора, а с клавиатуры из центра
  document.addEventListener('click', (e) => {
    const el = find(e);
    if (!el || calm.matches || !el.animate) return;
    const r = el.getBoundingClientRect();
    const byKey = e.detail === 0;
    const wave = document.createElement('i');
    wave.className = 'btn-wave';
    wave.setAttribute('aria-hidden', 'true');
    wave.style.left = (byKey ? r.width / 2 : e.clientX - r.left) + 'px';
    wave.style.top = (byKey ? r.height / 2 : e.clientY - r.top) + 'px';
    el.append(wave);
    const size = Math.hypot(r.width, r.height) / 10;
    const done = () => wave.remove();
    wave.animate([{ transform: 'scale(0)', opacity: 0.28 }, { transform: 'scale(' + size + ')', opacity: 0 }],
      { duration: 600, easing: 'cubic-bezier(.2,.7,.3,1)' }).finished.then(done, done);
  }, true);
}());

/* ==== profil ==== */
// Кнопка с инициалами (или фото) в шапке открывает меню профиля: кто вошёл, тема, язык, смена аккаунта и выход.
// Имя, роль и фото берутся из аккаунта (auth.js), иначе — из самой шапки. Вид — в site.css («Меню профиля») и auth.css.
(function () {
  'use strict';
  let T = {};
  try { T = JSON.parse(document.getElementById('tz-yangi-matn').textContent).profil; } catch (e) { return; }

  const svg = (p, s) => '<svg viewBox="0 0 24 24" width="' + (s || 18) + '" height="' + (s || 18) + '" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' + p + '</svg>';
  const ICON = {
    light: svg('<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/>'),
    dark: svg('<path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/>'),
    auto: svg('<rect x="3" y="4" width="18" height="12" rx="2"/><path d="M8 20h8M12 16v4"/>'),
    exit: svg('<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/>', 20),
    sw: svg('<path d="M16 3l4 4-4 4M20 7H8M8 21l-4-4 4-4M4 17h12"/>', 20),
    search: svg('<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>', 20)
  };
  const auth = () => window.tisAuth || null;
  const me = () => (auth() ? auth().me() : null);

  function init() {
    const av = document.querySelector('.tz-top .tz-top-avatar');
    if (!av || av.tagName === 'BUTTON') return;
    const pageName = (document.querySelector('.tz-top-name') || document.querySelector('.tz-sheet-usr b') || {}).textContent || '';
    const name = () => { const a = me(); return a ? (a.full || a.name) : pageName.trim(); };
    const langSrc = [...document.querySelectorAll('.tz-top-lang .tz-top-lang-btn')];

    // кружок с инициалами становится кнопкой
    const btn = document.createElement('button');
    btn.type = 'button';
    btn.className = av.className + ' tz-prof-btn';
    btn.textContent = av.textContent.trim();
    btn.setAttribute('aria-label', T.open + (name() ? ': ' + name() : ''));
    btn.setAttribute('aria-haspopup', 'menu');
    btn.setAttribute('aria-expanded', 'false');
    av.replaceWith(btn);
    if (auth()) auth().paintAvatar(btn);

    let pop = null;

    function themeButtons() {
      const cur = window.tzmTheme ? window.tzmTheme.get() : 'light';
      return ['light', 'dark', 'auto'].map((n) =>
        '<button type="button" class="tz-prof-seg" data-theme="' + n + '" aria-pressed="' + (cur === n) + '">' + ICON[n] + '<span>' + T[n] + '</span></button>'
      ).join('');
    }

    function close(back) {
      if (!pop) return;
      pop.remove();
      pop = null;
      btn.setAttribute('aria-expanded', 'false');
      document.removeEventListener('pointerdown', outside, true);
      window.removeEventListener('resize', place);
      if (back) btn.focus();
    }
    function outside(e) { if (pop && !pop.contains(e.target) && !btn.contains(e.target)) close(false); }
    function place() {
      if (!pop) return;
      const r = btn.getBoundingClientRect();
      const vw = document.documentElement.clientWidth;
      pop.style.top = r.bottom + 10 + 'px';
      pop.style.right = Math.max(8, vw - r.right) + 'px';
    }

    function open() {
      if (pop) { close(true); return; }
      const a = me();
      pop = document.createElement('div');
      pop.className = 'tz-prof-pop';
      pop.setAttribute('role', 'dialog');
      pop.setAttribute('aria-label', T.open);
      pop.innerHTML =
        '<div class="tz-prof-head"><span class="tz-prof-av" aria-hidden="true">' + btn.textContent + '</span>' +
          '<div><b class="tz-prof-name"></b><small>' + T.role + (a ? ' · <b>@' + auth().esc(a.login) + '</b>' : '') + '</small></div></div>' +
        '<p class="tz-prof-lbl">' + T.theme + '</p><div class="tz-prof-segs" role="group" aria-label="' + T.theme + '">' + themeButtons() + '</div>' +
        (langSrc.length ? '<p class="tz-prof-lbl">' + T.lang + '</p><div class="tz-prof-segs tz-prof-langs" role="group" aria-label="' + T.lang + '"></div>' : '') +
        '<div class="tz-prof-sep"></div>' +
        '<div class="tis-pm">' +
          (window.tisPalette ? '<button type="button" data-pm="search">' + ICON.search + '<span>' + T.search + '</span><kbd>Ctrl K</kbd></button>' : '') +
          (a ? '<button type="button" data-tis-switch>' + ICON.sw + '<span>' + T.sw + '</span></button>' : '') +
          '<a class="tz-prof-exit">' + ICON.exit + '<span>' + T.exit + '</span></a>' +
        '</div>';
      pop.querySelector('.tz-prof-name').textContent = name();
      pop.querySelector('.tz-prof-exit').href = document.querySelector('.tz-top .tz-top-exit').href; // выход Moodle
      if (auth()) auth().paintAvatar(pop.querySelector('.tz-prof-av'));
      // языки — копии ссылок из шапки, со всеми их атрибутами
      const langs = pop.querySelector('.tz-prof-langs');
      langSrc.forEach((l) => {
        const c = l.cloneNode(true);
        c.className = 'tz-prof-seg' + (l.classList.contains('tz-on') ? ' is-on' : '');
        if (l.classList.contains('tz-on')) c.setAttribute('aria-current', 'true');
        langs.appendChild(c);
      });
      document.body.appendChild(pop);
      btn.setAttribute('aria-expanded', 'true');
      place();
      requestAnimationFrame(() => pop && pop.classList.add('is-in'));
      const first = pop.querySelector('[aria-pressed="true"]') || pop.querySelector('button, a');
      if (first) first.focus({ preventScroll: true });

      pop.addEventListener('click', (e) => {
        if (e.target.closest('[data-pm="search"]')) { close(false); window.tisPalette.open(); return; }
        const t = e.target.closest('[data-theme]');
        if (!t || !window.tzmTheme) return;
        window.tzmTheme.set(t.dataset.theme);
        pop.querySelectorAll('[data-theme]').forEach((b) => b.setAttribute('aria-pressed', String(b === t)));
      });
      pop.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') { e.preventDefault(); close(true); return; }
        if (e.key !== 'Tab') return;
        const all = [...pop.querySelectorAll('button, a')];
        const i = all.indexOf(document.activeElement);
        if (e.shiftKey && i <= 0) { e.preventDefault(); all[all.length - 1].focus(); }
        else if (!e.shiftKey && i === all.length - 1) { e.preventDefault(); all[0].focus(); }
      });
      document.addEventListener('pointerdown', outside, true);
      window.addEventListener('resize', place);
    }

    btn.addEventListener('click', open);
    // окна смены аккаунта и выхода (auth.js) закрывают меню сами
    document.addEventListener('click', (e) => { if (pop && e.target.closest('[data-tis-logout], [data-tis-switch]') && pop.contains(e.target)) close(false); }, true);
    // аккаунт изменился (имя, фото) — обновить кнопку
    document.addEventListener('tis:account', () => { if (auth()) auth().paintAvatar(btn); btn.setAttribute('aria-label', T.open + ': ' + name()); });
    // если тему поменяли кнопкой в шапке — обновить отметку в открытом меню
    new MutationObserver(() => {
      if (!pop || !window.tzmTheme) return;
      const cur = window.tzmTheme.get();
      pop.querySelectorAll('[data-theme]').forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.theme === cur)));
    }).observe(document.documentElement, { attributes: true, attributeFilter: ['class'] });
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
  else init();
})();

/* ==== sana ==== */
// Свой календарь вместо серого окна браузера у полей <input type="date">.
// Настоящее поле остаётся в форме (имя, min/max, onchange работают как раньше), его просто не видно.
// Вид описан в site.css, раздел «Календарь».
(function () {
  'use strict';
  const LANG = (document.documentElement.lang || 'ru').slice(0, 2);
  const ALL = {
    ru: { m: ['Январь', 'Февраль', 'Март', 'Апрель', 'Май', 'Июнь', 'Июль', 'Август', 'Сентябрь', 'Октябрь', 'Ноябрь', 'Декабрь'],
          w: ['Пн', 'Вт', 'Ср', 'Чт', 'Пт', 'Сб', 'Вс'], empty: 'дд.мм.гггг', clear: 'Очистить', today: 'Сегодня',
          prev: 'Предыдущий месяц', next: 'Следующий месяц', pick: 'Выбрать дату' },
    uz: { m: ['Yanvar', 'Fevral', 'Mart', 'Aprel', 'May', 'Iyun', 'Iyul', 'Avgust', 'Sentabr', 'Oktabr', 'Noyabr', 'Dekabr'],
          w: ['Du', 'Se', 'Ch', 'Pa', 'Ju', 'Sh', 'Ya'], empty: 'kk.oo.yyyy', clear: 'Tozalash', today: 'Bugun',
          prev: 'Oldingi oy', next: 'Keyingi oy', pick: 'Sanani tanlash' },
    en: { m: ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'],
          w: ['Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa', 'Su'], empty: 'dd.mm.yyyy', clear: 'Clear', today: 'Today',
          prev: 'Previous month', next: 'Next month', pick: 'Pick a date' }
  };
  const L = ALL[LANG] || ALL.ru;

  const pad = (n) => String(n).padStart(2, '0');
  const iso = (d) => d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate());
  const parse = (s) => {
    const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(s || '');
    return m ? new Date(+m[1], +m[2] - 1, +m[3]) : null;
  };
  const show = (d) => pad(d.getDate()) + '.' + pad(d.getMonth() + 1) + '.' + d.getFullYear();
  const same = (a, b) => a && b && a.getFullYear() === b.getFullYear() && a.getMonth() === b.getMonth() && a.getDate() === b.getDate();
  const ICON = '<svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="16" rx="3"/><path d="M3 10h18M8 3v4M16 3v4"/></svg>';
  const ARROW = (d) => '<svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="' + d + '"/></svg>';

  let open = null; // { input, field, pop, view, focus }

  function close(back) {
    if (!open) return;
    const { field, pop } = open;
    pop.remove();
    field.setAttribute('aria-expanded', 'false');
    document.removeEventListener('pointerdown', outside, true);
    window.removeEventListener('resize', place);
    window.removeEventListener('scroll', place, true);
    open = null;
    if (back) field.focus();
  }
  function outside(e) {
    if (open && !open.pop.contains(e.target) && !open.field.contains(e.target)) close(false);
  }

  function setValue(input, field, d) {
    input.value = d ? iso(d) : '';
    paint(input, field);
    input.dispatchEvent(new Event('input', { bubbles: true }));
    input.dispatchEvent(new Event('change', { bubbles: true }));
  }
  function paint(input, field) {
    const d = parse(input.value);
    const txt = field.querySelector('.tz-sana-txt');
    txt.textContent = d ? show(d) : L.empty;
    field.classList.toggle('is-empty', !d);
  }

  function allowed(input, d) {
    const min = parse(input.min), max = parse(input.max);
    return !(min && d < min) && !(max && d > max);
  }

  function render() {
    const { input, pop, view, focus } = open;
    const sel = parse(input.value), now = new Date();
    const y = view.getFullYear(), m = view.getMonth();
    const first = new Date(y, m, 1);
    const start = new Date(y, m, 1 - ((first.getDay() + 6) % 7));
    const min = parse(input.min), max = parse(input.max);
    pop.querySelector('.tz-sana-title').textContent = L.m[m] + ' ' + y;
    pop.querySelector('[data-go="-1"]').disabled = !!(min && new Date(y, m, 0) < min);
    pop.querySelector('[data-go="1"]').disabled = !!(max && new Date(y, m + 1, 1) > max);
    pop.querySelector('[data-act="today"]').disabled = !allowed(input, new Date(now.getFullYear(), now.getMonth(), now.getDate()));
    const grid = pop.querySelector('.tz-sana-days');
    grid.textContent = '';
    for (let i = 0; i < 42; i++) {
      const d = new Date(start.getFullYear(), start.getMonth(), start.getDate() + i);
      const b = document.createElement('button');
      b.type = 'button';
      b.className = 'tz-sana-day';
      b.textContent = d.getDate();
      b.dataset.date = iso(d);
      b.setAttribute('aria-label', d.getDate() + ' ' + L.m[d.getMonth()] + ' ' + d.getFullYear());
      if (d.getMonth() !== m) b.classList.add('is-out');
      if ((i % 7) > 4) b.classList.add('is-weekend');
      if (same(d, now)) { b.classList.add('is-today'); b.setAttribute('aria-current', 'date'); }
      if (same(d, sel)) { b.classList.add('is-on'); b.setAttribute('aria-pressed', 'true'); }
      if (!allowed(input, d)) b.disabled = true;
      b.tabIndex = same(d, focus) ? 0 : -1;
      grid.appendChild(b);
    }
  }

  function move(days, months) {
    const f = open.focus;
    const next = months ? new Date(f.getFullYear(), f.getMonth() + months, Math.min(f.getDate(), 28)) : new Date(f.getFullYear(), f.getMonth(), f.getDate() + days);
    open.focus = next;
    if (next.getMonth() !== open.view.getMonth() || next.getFullYear() !== open.view.getFullYear()) {
      open.view = new Date(next.getFullYear(), next.getMonth(), 1);
    }
    render();
    const b = open.pop.querySelector('[data-date="' + iso(next) + '"]');
    if (b) b.focus();
  }

  function place() {
    if (!open) return;
    const { field, pop } = open;
    const r = field.getBoundingClientRect();
    const w = pop.offsetWidth, h = pop.offsetHeight;
    const vw = document.documentElement.clientWidth, vh = window.innerHeight;
    let left = Math.min(Math.max(8, r.left), vw - w - 8);
    let top = r.bottom + 8;
    if (top + h > vh - 8) {                       // снизу не влезает: сверху, а если и там нет места — по центру экрана
      top = r.top - h - 8 >= 8 ? r.top - h - 8 : (vh - h) / 2;
      if (top === (vh - h) / 2) left = (vw - w) / 2;
    }
    pop.style.left = left + 'px';
    pop.style.top = Math.max(8, top) + 'px';
  }

  function openFor(input, field) {
    if (open && open.input === input) { close(true); return; }
    close(false);
    const sel = parse(input.value);
    const today = new Date();
    let focus = sel || new Date(today.getFullYear(), today.getMonth(), today.getDate());
    const max = parse(input.max), min = parse(input.min);
    if (max && focus > max) focus = max;
    if (min && focus < min) focus = min;
    const pop = document.createElement('div');
    pop.className = 'tz-sana-pop';
    pop.setAttribute('role', 'dialog');
    pop.setAttribute('aria-label', L.pick);
    pop.innerHTML =
      '<div class="tz-sana-head">' +
        '<button type="button" class="tz-sana-nav" data-go="-1" aria-label="' + L.prev + '">' + ARROW('M15 18l-6-6 6-6') + '</button>' +
        '<b class="tz-sana-title" aria-live="polite"></b>' +
        '<button type="button" class="tz-sana-nav" data-go="1" aria-label="' + L.next + '">' + ARROW('M9 18l6-6-6-6') + '</button>' +
      '</div>' +
      '<div class="tz-sana-week" aria-hidden="true">' + L.w.map((w, i) => '<span' + (i > 4 ? ' class="is-weekend"' : '') + '>' + w + '</span>').join('') + '</div>' +
      '<div class="tz-sana-days" role="grid"></div>' +
      '<div class="tz-sana-foot">' +
        '<button type="button" class="tz-sana-link" data-act="clear">' + L.clear + '</button>' +
        '<button type="button" class="tz-sana-link tz-sana-today" data-act="today">' + L.today + '</button>' +
      '</div>';
    document.body.appendChild(pop);
    open = { input, field, pop, view: new Date(focus.getFullYear(), focus.getMonth(), 1), focus };
    field.setAttribute('aria-expanded', 'true');
    render();
    place();
    requestAnimationFrame(() => pop.classList.add('is-in'));
    const cur = pop.querySelector('.tz-sana-day[tabindex="0"]');
    if (cur) cur.focus();

    pop.addEventListener('click', (e) => {
      const day = e.target.closest('.tz-sana-day');
      const go = e.target.closest('[data-go]');
      const act = e.target.closest('[data-act]');
      if (day && !day.disabled) { setValue(input, field, parse(day.dataset.date)); close(true); }
      else if (go) {
        const v = open.view;
        open.view = new Date(v.getFullYear(), v.getMonth() + +go.dataset.go, 1);
        open.focus = new Date(open.view.getFullYear(), open.view.getMonth(), Math.min(open.focus.getDate(), 28));
        render();
        place();
      } else if (act && act.dataset.act === 'clear') { setValue(input, field, null); close(true); }
      else if (act && act.dataset.act === 'today') {
        const t = new Date();
        setValue(input, field, new Date(t.getFullYear(), t.getMonth(), t.getDate()));
        close(true);
      }
    });
    pop.addEventListener('keydown', (e) => {
      const onDay = e.target.classList && e.target.classList.contains('tz-sana-day');
      if (e.key === 'Escape') { e.preventDefault(); close(true); return; }
      if (e.key === 'Tab') { // фокус не уходит из календаря
        const all = [...pop.querySelectorAll('button:not(:disabled)')].filter((b) => b.tabIndex !== -1);
        const i = all.indexOf(document.activeElement);
        if (e.shiftKey && i <= 0) { e.preventDefault(); all[all.length - 1].focus(); }
        else if (!e.shiftKey && i === all.length - 1) { e.preventDefault(); all[0].focus(); }
        return;
      }
      if (!onDay) return;
      const k = { ArrowLeft: [-1], ArrowRight: [1], ArrowUp: [-7], ArrowDown: [7], PageUp: [0, -1], PageDown: [0, 1] }[e.key];
      if (k) { e.preventDefault(); move(k[0], k[1] || 0); }
    });
    document.addEventListener('pointerdown', outside, true);
    window.addEventListener('resize', place);
    window.addEventListener('scroll', place, true);
  }

  function enhance(input) {
    if (input.dataset.sana) return;
    input.dataset.sana = '1';
    const field = document.createElement('button');
    field.type = 'button';
    field.className = 'tz-sana-field';
    field.setAttribute('aria-haspopup', 'dialog');
    field.setAttribute('aria-expanded', 'false');
    const label = input.labels && input.labels[0] ? input.labels[0].textContent.trim() : (input.getAttribute('aria-label') || input.title || '');
    field.setAttribute('aria-label', (label ? label + ' ' : '') + L.pick);
    field.innerHTML = '<span class="tz-sana-txt"></span>' + ICON;
    input.classList.add('tz-sana-real');
    input.tabIndex = -1;
    input.setAttribute('aria-hidden', 'true');
    input.after(field);
    paint(input, field);
    field.addEventListener('click', () => openFor(input, field));
    field.addEventListener('keydown', (e) => {
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); openFor(input, field); }
    });
    // если значение поменяли скриптом (например, сброс фильтра) — обновить надпись
    input.addEventListener('change', () => paint(input, field));
  }

  function init() { document.querySelectorAll('input[type=date]').forEach(enhance); }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
  else init();
})();

/* ==== ustoz ==== */
// Карточка учителя: нажатие на урок в расписании открывает фото и характеристики учителя.
(function () {
  'use strict';
  if (!document.body.classList.contains('page-jadval')) return;

  const calm = matchMedia('(prefers-reduced-motion: reduce)');
  const lang = (document.documentElement.lang || 'ru').slice(0, 2);
  const T = {
    ru: { close: 'Закрыть', teacher: 'Учитель', perWeek: 'уроков в неделю', hours: 'часов в неделю', days: 'дней в неделю',
      lavozim: 'Должность', staj: 'Стаж', talim: 'Образование', tillar: 'Языки', yutuqlar: 'Достижения', haqida: 'О себе',
      week: 'Уроки с тобой на этой неделе', thisLesson: 'Этот урок', open: 'Открыть урок', room: 'каб.', subjects: 'Предметы',
      empty: 'Характеристики пока не заполнены' },
    uz: { close: 'Yopish', teacher: "O'qituvchi", perWeek: 'haftada dars', hours: 'haftada soat', days: 'haftada kun',
      lavozim: 'Lavozim', staj: 'Tajriba', talim: "Ta'lim", tillar: 'Tillar', yutuqlar: 'Yutuqlar', haqida: "O'zi haqida",
      week: 'Bu haftadagi darslaringiz', thisLesson: 'Bu dars', open: 'Darsni ochish', room: 'xona', subjects: 'Fanlar',
      empty: "Ma'lumotlar hali kiritilmagan" },
    en: { close: 'Close', teacher: 'Teacher', perWeek: 'lessons a week', hours: 'hours a week', days: 'days a week',
      lavozim: 'Position', staj: 'Experience', talim: 'Education', tillar: 'Languages', yutuqlar: 'Achievements', haqida: 'About',
      week: 'Your lessons together this week', thisLesson: 'This lesson', open: 'Open lesson', room: 'room', subjects: 'Subjects',
      empty: 'Details not filled in yet' }
  }[lang] || {};

  const norm = (s) => (s || '').toLowerCase().replace(/[’ʻʼ`]/g, "'").replace(/\s+/g, ' ').trim();
  const esc = (s) => String(s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const data = {};
  Object.entries(window.TZ_USTOZLAR || {}).forEach(([k, v]) => { data[norm(k)] = v; });

  // ---- Все уроки недели из таблицы ----
  const table = document.querySelector('.tz-oqp-deskjadval table');
  if (!table) return;
  const days = [...table.querySelectorAll('thead th')].slice(1).map((th) => ({ name: th.firstChild.textContent.trim(), today: th.classList.contains('is-today') }));
  const slots = [];
  const lessons = []; // {href, subj, teacher, key, room, day, slot}
  [...table.tBodies[0].rows].forEach((tr, r) => {
    const first = tr.cells[0];
    slots.push({ time: first.querySelector('b')?.textContent.trim() || '', label: first.querySelector('small')?.textContent.trim() || '' });
    [...tr.cells].slice(1).forEach((td, d) => {
      [...td.querySelectorAll('a')].forEach((a) => {
      if (!a) return;
      const parts = (a.getAttribute('title') || '').split(' · ');
      const teacher = parts[1] || a.querySelector('.tz-dl-teacher')?.textContent || '';
      if (!teacher.trim()) return;
      lessons.push({
        href: a.getAttribute('href'), subj: a.querySelector('.tz-dl-subj')?.textContent.trim() || parts[0] || '',
        teacher: teacher.trim(), key: norm(teacher), room: a.querySelector('.tz-dl-room')?.textContent.trim() || '',
        day: td.dataset.kun ? Number(td.dataset.kun) : d, slot: r, el: a
      });
      });
    });
  });
  const byHref = {};
  lessons.forEach((l) => { byHref[l.href] = l; });

  const prettyName = (key) => {
    const known = Object.keys(window.TZ_USTOZLAR || {}).find((k) => norm(k) === key);
    if (known) return known;
    const raw = lessons.find((l) => l.key === key)?.teacher || key;
    return raw === raw.toUpperCase() ? raw.toLowerCase().replace(/(^|\s)\S/g, (c) => c.toUpperCase()) : raw;
  };
  const initials = (name) => {
    const w = name.split(' ').filter((x) => /^\p{L}/u.test(x));
    return ((w[0] || '')[0] + ((w.length > 1 ? w[w.length - 1] : '')[0] || '')).toUpperCase();
  };
  const hueOf = (el, key) => {
    const v = parseFloat(getComputedStyle(el).getPropertyValue('--h'));
    if (!isNaN(v) && el.closest('[data-tzm-c]')) return v;
    let h = 0; for (const c of key) h = (h * 31 + c.charCodeAt(0)) % 360;
    return h;
  };

  // ---- Окно ----
  let wrap = null, lastFocus = null, fromRect = null;

  function open(lesson, srcEl) {
    if (wrap) close(true);
    const key = lesson.key;
    const info = data[key] || {};
    const mine = lessons.filter((l) => l.key === key);
    const subjects = [...new Set(mine.map((l) => l.subj))];
    const daySet = new Set(mine.map((l) => l.day));
    const name = prettyName(key);
    const hue = hueOf(srcEl, key);

    const facts = ['lavozim', 'staj', 'talim', 'tillar', 'yutuqlar']
      .filter((f) => info[f])
      .map((f, i) => `<div class="tzu-fact" style="--i:${i}"><dt>${T[f]}</dt><dd>${esc(info[f])}</dd></div>`).join('');

    const grid = slots.map((s, r) => `<div class="tzu-wk-t">${esc(s.time)}</div>` + days.map((d, c) => {
      const l = mine.find((m) => m.day === c && m.slot === r);
      const cls = ['tzu-wk-c', l ? 'on' : '', l && l.href === lesson.href ? 'cur' : '', d.today ? 'today' : ''].join(' ');
      const tip = l ? `${l.subj} · ${d.name} · ${s.time}` : '';
      return `<span class="${cls}" style="--i:${r * days.length + c}"${tip ? ` title="${esc(tip)}"` : ''}>${l ? esc(l.subj.slice(0, 3)) : ''}</span>`;
    }).join('')).join('');

    const ava = info.photo
      ? `<img src="${esc(info.photo)}" alt="${esc(name)}" onerror="this.replaceWith(Object.assign(document.createElement('b'),{textContent:'${initials(name)}'}))">`
      : `<b>${esc(initials(name))}</b>`;

    const d = days[lesson.day] || {}, s = slots[lesson.slot] || {};
    wrap = document.createElement('div');
    wrap.className = 'tzu-wrap';
    wrap.innerHTML = `
      <div class="tzu-dim" data-tzu-close></div>
      <div class="tzu-card" role="dialog" aria-modal="true" aria-labelledby="tzu-name" style="--uh:${hue}">
        <button class="tzu-x" type="button" aria-label="${T.close}" data-tzu-close>
          <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><path d="M6 6l12 12M18 6 6 18"/></svg></button>
        <div class="tzu-hero"><i></i><i></i><i></i></div>
        <div class="tzu-ava"><span class="tzu-ring"></span>${ava}</div>
        <div class="tzu-body">
          <p class="tzu-kicker">${T.teacher}</p>
          <h2 id="tzu-name" class="tzu-name">${esc(name)}</h2>
          <div class="tzu-chips" aria-label="${T.subjects}">${subjects.map((x, i) => `<span style="--i:${i}">${esc(x)}</span>`).join('')}</div>
          <div class="tzu-stats">
            <div style="--i:0"><b data-n="${mine.length}">${mine.length}</b><small>${T.perWeek}</small></div>
            <div style="--i:1"><b data-n="${Math.round(mine.length * 45 / 6) / 10}">${Math.round(mine.length * 45 / 6) / 10}</b><small>${T.hours}</small></div>
            <div style="--i:2"><b data-n="${daySet.size}">${daySet.size}</b><small>${T.days}</small></div>
          </div>
          ${facts ? `<dl class="tzu-facts">${facts}</dl>` : ''}
          ${info.haqida ? `<p class="tzu-about">${esc(info.haqida)}</p>` : ''}
          <h3 class="tzu-h3">${T.week}</h3>
          <div class="tzu-week" style="--cols:${days.length}">
            <span></span>${days.map((x) => `<span class="tzu-wk-d${x.today ? ' today' : ''}">${esc(x.name.slice(0, 2))}</span>`).join('')}
            ${grid}
          </div>
          <div class="tzu-this">
            <div><small>${T.thisLesson}</small><b>${esc(lesson.subj)}</b><span>${esc(d.name || '')} · ${esc(s.time || '')} · ${esc(s.label || '')}${lesson.room ? ' · ' + esc(lesson.room) : ''}</span></div>
            <a class="tzp-btn" href="${esc(lesson.href)}">${T.open}</a>
          </div>
        </div>
      </div>`;
    document.body.appendChild(wrap);
    document.documentElement.classList.add('tzu-lock');
    lastFocus = document.activeElement;
    fromRect = srcEl.getBoundingClientRect();

    const card = wrap.querySelector('.tzu-card');
    if (!calm.matches) {
      const cr = card.getBoundingClientRect();
      const dx = fromRect.left + fromRect.width / 2 - (cr.left + cr.width / 2);
      const dy = fromRect.top + fromRect.height / 2 - (cr.top + cr.height / 2);
      const sc = Math.max(0.08, fromRect.width / cr.width);
      card.animate([
        { transform: `translate(${dx}px,${dy}px) scale(${sc})`, opacity: 0, borderRadius: '40px' },
        { opacity: 1, offset: 0.35 },
        { transform: 'none', opacity: 1 }
      ], { duration: 560, easing: 'cubic-bezier(.2,.9,.25,1.1)' });
      countUp(card);
    }
    wrap.classList.add('is-open');
    card.querySelector('.tzu-x').focus({ preventScroll: true });
  }

  function countUp(root) {
    root.querySelectorAll('[data-n]').forEach((el) => {
      const end = parseFloat(el.dataset.n), dec = String(el.dataset.n).includes('.') ? 1 : 0;
      const t0 = performance.now() + 250;
      (function step(now) {
        const t = Math.max(0, Math.min(1, (now - t0) / 900));
        el.textContent = (end * (1 - Math.pow(1 - t, 3))).toFixed(dec);
        if (t < 1) requestAnimationFrame(step);
      }(t0));
    });
  }

  function close(instant) {
    if (!wrap) return;
    const w = wrap; wrap = null;
    document.documentElement.classList.remove('tzu-lock');
    const card = w.querySelector('.tzu-card');
    if (instant || calm.matches || !fromRect) { w.remove(); }
    else {
      const cr = card.getBoundingClientRect();
      const dx = fromRect.left + fromRect.width / 2 - (cr.left + cr.width / 2);
      const dy = fromRect.top + fromRect.height / 2 - (cr.top + cr.height / 2);
      w.classList.remove('is-open'); w.classList.add('is-closing');
      card.animate([{ transform: 'none', opacity: 1 }, { transform: `translate(${dx}px,${dy}px) scale(.15)`, opacity: 0 }],
        { duration: 320, easing: 'cubic-bezier(.5,0,.75,0)', fill: 'forwards' }).finished.then(() => w.remove(), () => w.remove());
      setTimeout(() => w.remove(), 450); // если вкладка в фоне и анимация стоит
    }
    lastFocus?.focus?.({ preventScroll: true });
  }

  // ---- Клики по урокам (таблица и мобильный список) ----
  document.addEventListener('click', (e) => {
    if (e.target.closest('[data-tzu-close]')) { close(); return; }
    if (e.metaKey || e.ctrlKey || e.shiftKey || e.button !== 0) return;
    const a = e.target.closest('.tz-oqp-deskjadval a, .tz-oqp-mobjadval .tzp-lesson');
    if (!a || e.target.closest('.tzu-wrap')) return;
    const link = a.matches('a') ? a : a.querySelector('.tzp-what a');
    const l = link && byHref[link.getAttribute('href')];
    if (!l) return;
    e.preventDefault();
    e.stopPropagation();
    ripple(a, e);
    open(l, a);
  }, true);

  document.addEventListener('keydown', (e) => {
    if (!wrap) return;
    if (e.key === 'Escape') { e.preventDefault(); close(); return; }
    if (e.key === 'Tab') { // фокус остаётся внутри окна
      const f = [...wrap.querySelectorAll('button, a[href]')];
      const i = f.indexOf(document.activeElement);
      if (e.shiftKey && i <= 0) { e.preventDefault(); f[f.length - 1].focus(); }
      else if (!e.shiftKey && i === f.length - 1) { e.preventDefault(); f[0].focus(); }
    }
  });

  // Волна от точки нажатия
  function ripple(el, e) {
    if (calm.matches) return;
    const r = el.getBoundingClientRect();
    const s = document.createElement('span');
    s.className = 'tzu-ripple';
    const size = Math.max(r.width, r.height) * 2.2;
    Object.assign(s.style, { width: size + 'px', height: size + 'px', left: e.clientX - r.left - size / 2 + 'px', top: e.clientY - r.top - size / 2 + 'px' });
    el.appendChild(s);
    s.addEventListener('animationend', () => s.remove());
  }

  // Подсказка: у урока теперь есть карточка учителя
  lessons.forEach((l) => l.el.setAttribute('aria-haspopup', 'dialog'));
}());

/* ==== baho ==== */
// История оценок по предмету: состояние строки для клавиатуры и чтения с экрана
document.querySelectorAll('.tz-frow').forEach((r) => r.addEventListener('click', () => setTimeout(() => {
  const d = document.getElementById('tz-fd-' + r.dataset.fd);
  if (d) r.setAttribute('aria-expanded', String(d.style.display !== 'none'));
})));

/* ==== wow ==== */
// «Сегодня»: красный шар бьёт в часы, по карточкам идёт волна, шар докатывается до нужного времени на линии дня.
// Это вступление играет один раз. Дальше живут цифры часов, свет и наклон карточек под мышкой.
(function () {
  'use strict';
  const card = document.getElementById('day-card');
  if (!card || !card.animate || matchMedia('(prefers-reduced-motion: reduce)').matches) return;
  const main = document.querySelector('.tz-main');
  const clock = card.querySelector('.day-clock');
  const SPRING = CSS.supports('transition-timing-function', 'linear(0,1)')
    ? 'linear(0,.28 7%,.82 17%,1.12 27%,1.15 33%,1.05 46%,.98 59%,.99 70%,1)' : 'cubic-bezier(.3,1.5,.5,1)';
  const rnd = (a, b) => a + Math.random() * (b - a);

  // ---------- Цифры ----------
  const nums = [...clock.children].map((src) => {
    const box = document.createElement(src.tagName);
    box.className = 'wow-num';
    box.setAttribute('aria-hidden', 'true');
    box.setAttribute('data-i18n-skip', '');
    src.classList.add('wow-src');
    const n = { src, box, text: '' };
    new MutationObserver(() => show(n)).observe(src, { childList: true, characterData: true, subtree: true });
    return n;
  });
  nums.forEach((n) => { clock.append(n.box); show(n, true); });

  function show(n, first) {
    const t = n.src.textContent;
    if (t === n.text) return;
    if (first || t.length !== n.text.length) {
      n.box.innerHTML = [...t].map((c) => '<span class="wow-d"><i>' + c + '</i></span>').join('');
    } else {
      [...t].forEach((c, i) => {
        if (c === n.text[i]) return;
        const d = n.box.children[i];
        const old = d.firstElementChild;
        const strip = d.querySelector('.wow-strip');
        if (strip) { old.textContent = c; strip.firstElementChild.textContent = c; return; } // барабан ещё крутится
        [...d.children].slice(1).forEach((x) => x.remove());
        const now = document.createElement('i');
        now.textContent = c;
        old.replaceWith(now, old);
        if (document.hidden) { old.remove(); return; }
        const o = { duration: 420, easing: 'cubic-bezier(.3,1.35,.5,1)' };
        now.animate([{ transform: 'translateY(100%)' }, { transform: 'none' }], o);
        old.animate([{ transform: 'none' }, { transform: 'translateY(-100%)' }], o).finished.then(() => old.remove(), () => old.remove());
      });
    }
    n.text = t;
  }

  // Барабан: цифры прокручиваются и останавливаются по очереди
  function spin(delay, turns) {
    [...nums[0].box.children, ...nums[1].box.children].map((d) => [d, d.getBoundingClientRect().height]).forEach(([d, h], k) => {
      const real = d.firstElementChild;
      if (!/\d/.test(real.textContent) || d.querySelector('.wow-strip')) return;
      const strip = document.createElement('i');
      strip.className = 'wow-strip';
      const len = turns + k * 2;
      let html = '<span>' + real.textContent + '</span>';
      for (let i = 0; i < len; i++) html += '<span>' + Math.floor(Math.random() * 10) + '</span>';
      strip.innerHTML = html;
      d.append(strip);
      real.style.opacity = 0;
      const end = () => { strip.remove(); [...d.children].forEach((x) => { x.style.opacity = ''; }); };
      strip.animate([{ transform: 'translateY(' + -h * len + 'px)' }, { transform: 'translateY(0)' }],
        { duration: 620 + k * 130, delay, easing: 'cubic-bezier(.12,.75,.2,1.04)', fill: 'both' }).finished.then(end, end);
    });
  }

  // ---------- Сцена для шара, колец и искр ----------
  function stage(life) {
    const s = document.createElement('div');
    s.className = 'wow-stage';
    s.setAttribute('aria-hidden', 'true');
    document.body.append(s);
    setTimeout(() => s.remove(), life);
    return s;
  }
  const put = (s, cls) => { const e = document.createElement('div'); e.className = cls; s.append(e); return e; };
  const FLAKE = '<svg viewBox="-12 -12 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round">' +
    [0, 60, 120].map((a) => '<path transform="rotate(' + a + ')" d="M0-10V10M-3-8 0-5 3-8M-3 8 0 5 3 8"/>').join('') + '</svg>';

  function boom(s, x, y, delay) {
    const far = Math.max(innerWidth, innerHeight) / 450;
    const small = innerWidth < 720;
    put(s, 'wow-glow').animate([
      { transform: 'translate(' + x + 'px,' + y + 'px) scale(.2)', opacity: 0 },
      { transform: 'translate(' + x + 'px,' + y + 'px) scale(1)', opacity: 1, offset: 0.18 },
      { transform: 'translate(' + x + 'px,' + y + 'px) scale(1.7)', opacity: 0 }
    ], { duration: 900, delay, easing: 'ease-out', fill: 'both' });
    for (let i = 0; i < 5; i++) {
      const ring = put(s, 'wow-ring');
      ring.style.cssText = ['border-color:var(--red)', 'border-color:#3f7fd6;border-width:44px', 'border-color:#dfe8f4;border-width:14px', 'border-color:var(--red);border-width:10px', 'border-color:#e9b64a;border-width:8px'][i];
      ring.animate([
        { transform: 'translate(' + x + 'px,' + y + 'px) scale(.02)', opacity: 0.9 },
        { transform: 'translate(' + x + 'px,' + y + 'px) scale(' + far * (1.25 - i * 0.17) + ')', opacity: 0 }
      ], { duration: 900 + i * 150, delay: delay + i * 95, easing: 'cubic-bezier(.15,.6,.4,1)', fill: 'forwards' });
    }
    const colors = ['var(--red)', '#3f7fd6', '#e9b64a', '#f2f6fc'];
    const N = small ? 30 : 56;
    for (let i = 0; i < N; i++) {
      const b = put(s, 'wow-bit' + (i % 2 ? ' is-flake' : ''));
      if (i % 2) b.innerHTML = FLAKE; else b.style.background = colors[(i / 2) % 4];
      const a = i / N * 6.283 + rnd(-0.15, 0.15);
      const d = rnd(140, Math.min(820, innerWidth * 0.62));
      const px = x + Math.cos(a) * d;
      const py = y + Math.sin(a) * d * 0.8;
      const k = rnd(0.7, 2.3);
      b.animate([
        { transform: 'translate(' + x + 'px,' + y + 'px) scale(0)', opacity: 1 },
        { transform: 'translate(' + px + 'px,' + py + 'px) scale(' + k + ') rotate(' + rnd(-200, 200) + 'deg)', opacity: 1, offset: 0.5, easing: 'ease-in' },
        { transform: 'translate(' + (px + rnd(-20, 20)) + 'px,' + (py + 220) + 'px) scale(' + k * 0.5 + ') rotate(' + rnd(-360, 360) + 'deg)', opacity: 0 }
      ], { duration: rnd(1100, 1900), delay, easing: 'cubic-bezier(.1,.8,.3,1)', fill: 'both' });
    }
  }

  // Экран вздрагивает и затухает
  function quake(delay, k) {
    [main, document.querySelector('.tz-nav'), document.querySelector('.tz-top')].forEach((e) => {
      if (!e) return;
      e.animate([0, 1, -0.8, 0.6, -0.42, 0.26, -0.12, 0].map((a, i) => ({ translate: a * 13 * k + 'px ' + (i % 2 ? -1 : 1) * a * 9 * k + 'px' })),
        { duration: 560, delay, easing: 'linear' });
    });
  }
  // Цифры разлетаются от удара и собираются обратно
  function blast(delay) {
    const w = Math.min(1, innerWidth / 1200);
    [...nums[0].box.children, ...nums[1].box.children].forEach((d, i, a) => {
      const side = (i / (a.length - 1) - 0.45) * 2;
      d.animate([
        { transform: 'perspective(800px)', easing: 'cubic-bezier(.1,.8,.3,1)' },
        { transform: 'perspective(800px) translate3d(' + (side * 260 + rnd(-40, 40)) * w + 'px,' + rnd(-70, 120) * w + 'px,' + rnd(60, 260) + 'px) rotateX(' + rnd(-160, 160) + 'deg) rotateY(' + rnd(-160, 160) + 'deg) rotateZ(' + rnd(-70, 70) + 'deg)', offset: 0.32, easing: 'cubic-bezier(.45,0,.2,1.25)' },
        { transform: 'perspective(800px)' }
      ], { duration: 1150 + i * 45, delay });
    });
  }

  // ---------- Волна по карточкам ----------
  const parts = () => [...main.querySelectorAll('.day-next,.day-facts>div,#exam-entry>*,.tzm-urgent,.tz-oqp-left .tzp-h3,.tzp-lesson,.tz-oqp-right>.tzp-card')];
  const centre = (e) => { const r = e.getBoundingClientRect(); return [r.left + r.width / 2, r.top + r.height / 2]; };
  // сначала меряем всё, потом двигаем: так браузер считает раскладку один раз
  const all = (fn, x, y, delay) => parts().map((e) => [e, centre(e)]).forEach(([e, c]) => fn(e, x, y, delay, c));
  function rise(e, x, y, delay, [cx, cy] = centre(e)) {
    const d = Math.min(620, Math.hypot(cx - x, cy - y) * 0.5);
    const side = Math.max(-1, Math.min(1, (cx - x) / 500));
    e.animate([{ opacity: 0 }, { opacity: 1 }], { duration: 220, delay: delay + d, fill: 'backwards' });
    e.animate([{ transform: 'perspective(900px) translate3d(' + side * 190 + 'px,240px,-420px) rotateX(-82deg) rotateY(' + side * 48 + 'deg) rotateZ(' + side * 9 + 'deg)' }, { transform: 'perspective(900px)' }],
      { duration: 1150, delay: delay + d, easing: SPRING, fill: 'backwards' });
  }

  // ---------- Линия дня ----------
  const line = card.querySelector('.day-line');
  const pin = line.querySelector(':scope>b');
  function light(from, ms, share) {
    line.querySelectorAll('i>span').forEach((e) => {
      const k = parseFloat(e.parentElement.style.left) / 100;
      e.animate([{ transform: 'none' }, { transform: 'translateY(-20px) scale(1.2) rotate(-4deg)', offset: 0.3 }, { transform: 'none' }],
        { duration: 520, delay: from + (share > 0 ? Math.min(1, k / share) : k) * ms * 0.8 + (k > share ? (k - share) * 500 : 0), easing: 'ease-out' });
    });
  }

  function puff(s, x, y, delay) {
    const g = put(s, 'wow-ring');
    g.style.borderWidth = '60px';
    g.animate([{ transform: 'translate(' + x + 'px,' + y + 'px) scale(.02)', opacity: 0.9 }, { transform: 'translate(' + x + 'px,' + y + 'px) scale(.2)', opacity: 0 }],
      { duration: 520, delay, easing: 'ease-out', fill: 'forwards' });
    for (let i = 0; i < 12; i++) {
      const b = put(s, 'wow-bit');
      b.style.background = ['var(--red)', '#e9b64a', '#3f7fd6'][i % 3];
      const a = i / 12 * 6.283;
      b.animate([{ transform: 'translate(' + x + 'px,' + y + 'px) scale(.9)', opacity: 1 }, { transform: 'translate(' + (x + Math.cos(a) * rnd(50, 100)) + 'px,' + (y + Math.sin(a) * rnd(40, 80)) + 'px) scale(.2)', opacity: 0 }],
        { duration: rnd(450, 700), delay, easing: 'cubic-bezier(.1,.8,.3,1)', fill: 'forwards' });
      b.animate([{ opacity: 0 }, { opacity: 0 }], { duration: delay });
    }
  }

  // ---------- Вступление ----------
  function full() {
    const [x, y] = centre(nums[0].box);
    const HIT = 760;
    const s = stage(4400);
    const tail = [0, 1, 2, 3].map(() => put(s, 'wow-ball is-tail'));
    const ball = put(s, 'wow-ball');
    const at = (px, py, k) => 'translate(' + px + 'px,' + (py) + 'px) scale(' + k + ')';
    // из-за края экрана, крупно к зрителю, замах и удар
    const W = innerWidth;
    const H = innerHeight;
    const big = Math.min(W, H) / 64;
    const path = [
      { transform: at(W * 1.15, H * 1.2, big * 0.5), easing: 'cubic-bezier(.2,.6,.4,1)' },
      { transform: at(W * 0.68, H * 0.6, big * 0.92), offset: 0.52, easing: 'cubic-bezier(.7,0,1,.6)' },
      { transform: at(x, y, 0.55) }
    ];
    ball.animate(path, { duration: HIT, fill: 'both' });
    tail.forEach((t, i) => {
      t.animate(path, { duration: HIT, delay: 26 * (i + 1), fill: 'both' });
      t.animate([{ opacity: 0 }, { opacity: 0, offset: 0.55 }, { opacity: 0.34 - i * 0.07, offset: 0.8 }, { opacity: 0 }], { duration: HIT, delay: 26 * (i + 1), fill: 'both' });
    });
    boom(s, x, y, HIT);
    card.animate([{ transform: 'none' }, { transform: 'perspective(1100px) rotateX(13deg) rotateY(-15deg) scale(.9)', offset: 0.16 }, { transform: 'none' }],
      { duration: 1100, delay: HIT, easing: SPRING });
    quake(HIT, 1);
    blast(HIT);
    spin(HIT, 12);
    all(rise, x, y, HIT);

    // шар отскакивает на линию дня и катится до текущего времени
    if (line.hidden || !line.offsetHeight) { ball.animate([{ opacity: 1 }, { opacity: 0 }], { duration: 200, delay: HIT, fill: 'forwards' }); return; }
    const l = line.getBoundingClientRect();
    const late = pin.hidden && line.querySelectorAll('.is-done').length > 0;
    const share = pin.hidden ? (late ? 1 : 0) : parseFloat(pin.style.left) / 100;
    const ly = l.top + 18;
    const DROP = 430;
    const ROLL = 350 + 650 * share;
    const T0 = HIT + 40;
    const size = 0.34;
    ball.animate([
      { transform: at(x, y, 0.55), easing: 'cubic-bezier(.2,.6,.5,1)' },
      { transform: at((x + l.left) / 2, y - 90, 0.6), offset: 0.45, easing: 'cubic-bezier(.5,0,.9,.5)' },
      { transform: at(l.left + 4, ly, size) }
    ], { duration: DROP, delay: T0, fill: 'forwards' });
    ball.animate([{ transform: at(l.left + 4, ly, size) }, { transform: at(l.left + l.width * share, ly, size) }],
      { duration: ROLL, delay: T0 + DROP, easing: 'cubic-bezier(.35,.1,.2,1)', fill: 'forwards' });
    ball.animate([{ opacity: 1 }, { opacity: 0 }], { duration: 160, delay: T0 + DROP + ROLL, fill: 'forwards' });
    light(T0 + DROP, ROLL, share);
    // на месте шар лопается в маленький салют
    puff(s, l.left + l.width * share, ly, T0 + DROP + ROLL);
    pin.animate([{ transform: 'scaleY(0)' }, { transform: 'scaleY(1)' }], { duration: 500, delay: T0 + DROP + ROLL - 40, easing: SPRING, fill: 'backwards' });

    // «Срочно» появляется чуть позже остального
    const seen = performance.now();
    const mo = new MutationObserver((ms) => ms.forEach((m) => m.addedNodes.forEach((n) => {
      if (n.nodeType === 1 && n.matches('.tzm-urgent')) rise(n, x, y, Math.max(0, HIT - (performance.now() - seen)));
    })));
    mo.observe(main.querySelector('.tz-oqp'), { childList: true });
    setTimeout(() => mo.disconnect(), 2000);
  }

  // Вступление играет один раз: после этого в браузере остаётся отметка
  let fresh = false;
  try { fresh = !localStorage.getItem('tzmWow'); } catch (e) { /* хранилище недоступно: обойдёмся без вступления */ }
  function start(smooth) {
    if (!fresh) return;
    try { localStorage.setItem('tzmWow', '1'); } catch (e) { /* не страшно */ }
    if (smooth && scrollY < 80) full();
  }
  // Ждём, пока страница догрузится и кадры пойдут ровно, но не дольше полутора секунд. Не дождались — компьютер слабый, показываем без вступления
  if (fresh) main.classList.add('wow-wait');
  setTimeout(() => main.classList.remove('wow-wait'), 2500); // запас: карточки не останутся скрытыми, даже если кадры не идут
  const t0 = performance.now();
  let ready = document.readyState === 'complete';
  addEventListener('load', () => { ready = true; });
  let prev = t0;
  let even = 0;
  function wait(now) {
    even = now - prev < 34 ? even + 1 : 0;
    prev = now;
    const smooth = ready && even >= 4;
    if (smooth || performance.now() - t0 > 1500) { start(smooth); main.classList.remove('wow-wait'); } else requestAnimationFrame(wait);
  }
  const go = () => requestAnimationFrame(wait);
  if (!fresh) { /* вступление уже было */ } else if (document.hidden) { main.classList.remove('wow-wait'); document.addEventListener('visibilitychange', go, { once: true }); } else go();

  // ---------- Мышка: свет, наклон, глубина ----------
  if (!matchMedia('(hover: hover) and (pointer: fine)').matches) return;
  const LIT = '.day-card,.ex-entry,.tzm-urgent,.tzp-lesson,.tz-oqp-right>.tzp-card';
  const TILT = '.tzp-lesson,.day-next,.day-facts>div';
  const deep = [[clock, 20], [card.querySelector('.day-next'), -14], [card.querySelector('.day-facts'), 10], [card.querySelector('.day-date'), 12]];
  deep.forEach((d) => d[0].classList.add('wow-deep'));
  let tilted = null;
  let ev = null;
  function move() {
    const e = ev;
    ev = null;
    const t = e.target.closest ? e.target : null;
    const lit = t && t.closest(LIT);
    if (lit) {
      if (!lit.classList.contains('wow-lit')) {
        lit.classList.add('wow-lit');
        const l = document.createElement('i');
        l.className = 'wow-light';
        l.setAttribute('aria-hidden', 'true');
        lit.prepend(l);
      }
      const r = lit.getBoundingClientRect();
      const l = lit.firstElementChild;
      l.style.setProperty('--lx', e.clientX - r.left + 'px');
      l.style.setProperty('--ly', e.clientY - r.top + 'px');
    }
    const el = t && t.closest(TILT);
    if (tilted && tilted !== el) { tilted.classList.remove('is-on'); tilted.style.transform = ''; tilted = null; }
    if (el) {
      const r = el.getBoundingClientRect();
      const x = Math.max(-0.5, Math.min(0.5, (e.clientX - r.left) / r.width - 0.5));
      const y = Math.max(-0.5, Math.min(0.5, (e.clientY - r.top) / r.height - 0.5));
      el.classList.add('wow-tilt', 'is-on');
      el.style.transform = 'perspective(700px) rotateX(' + (-y * 26).toFixed(2) + 'deg) rotateY(' + (x * 28).toFixed(2) + 'deg) translateZ(34px)';
      tilted = el;
    }
    const inside = t && card.contains(t);
    const c = inside && card.getBoundingClientRect();
    deep.forEach(([d, k]) => { d.style.translate = inside ? ((e.clientX - c.left) / c.width - 0.5) * k * 2 + 'px ' + ((e.clientY - c.top) / c.height - 0.5) * k + 'px' : ''; });
  }
  main.addEventListener('pointermove', (e) => { if (!ev) requestAnimationFrame(move); ev = e; }, { passive: true });
  main.addEventListener('pointerleave', () => {
    if (tilted) { tilted.classList.remove('is-on'); tilted.style.transform = ''; tilted = null; }
    deep.forEach(([d]) => { d.style.translate = ''; });
  });
}());

/* ==== knopki ==== */
// Кнопки: тянутся к мышке, заливаются цветом, при нажатии проседают, пружинят и становятся оранжевыми.
// Пружина считается только у тех кнопок, которые сейчас двигаются.
(function () {
  'use strict';
  if (matchMedia('(prefers-reduced-motion: reduce)').matches) return;
  // заливка + притяжение
  const FULL = '.tzp-btn,.btn:not(.btn-close),.tzc-btn,.tz-hr-btn,.tzm-link,.tzp-card .tzp-sub a,.tz-dir-chip,.tz-jkun-chip,.tz-kc-nbtn:not(.tz-kc-noff),.tg-btn,.tis-btn';
  // без заливки: большие карточки-кнопки
  const BIG = '.tzm-urgent-item,.tis-demo-b,.pt-class,.pt-kid';
  // мелкие и меню: только пружина
  const SMALL = '.tz-nav-tab,.tz-bnav-item,.tz-sheet-item,.tz-vtab,.tg-iconbtn,.tg-send,.pt-tabs button,.tz-top-lang-btn,.tis-tabs button,.tis-search-btn,.tz-prof-btn,a.tg-chip';
  const ALL = FULL + ',' + BIG + ',' + SMALL;
  const find = (e) => {
    const b = e.target.closest ? e.target.closest(ALL) : null;
    return b && !b.disabled && b.getAttribute('aria-disabled') !== 'true' ? b : null;
  };
  const chosen = (b) => b.matches('.tz-on,[aria-pressed=true],[aria-selected=true]');

  // ---------- Пружина ----------
  const state = new WeakMap(); // место, скорость и цель: сдвиг x, y и размер по x, y
  const live = new Set();
  let raf = 0;
  let last = 0;
  function aim(b, x, y, sx, sy) {
    let s = state.get(b);
    if (!s) { s = { p: [0, 0, 1, 1], v: [0, 0, 0, 0] }; state.set(b, s); }
    s.t = [x, y, sx, sy];
    live.add(b);
    if (!raf) { last = performance.now(); raf = requestAnimationFrame(frame); }
    return s;
  }
  function frame(now) {
    const dt = Math.min(0.032, Math.max(0.001, (now - last) / 1000));
    last = now;
    live.forEach((b) => {
      const s = state.get(b);
      let moving = false;
      const n = Math.ceil(dt / 0.008);
      for (let i = 0; i < 4; i++) {
        for (let k = 0; k < n; k++) {
          s.v[i] += ((s.t[i] - s.p[i]) * 420 - s.v[i] * 15) * (dt / n);
          s.p[i] += s.v[i] * (dt / n);
        }
        const unit = i < 2 ? 0.05 : 0.0008;
        if (Math.abs(s.t[i] - s.p[i]) > unit || Math.abs(s.v[i]) > unit * 20) moving = true;
      }
      if (!b.isConnected) { live.delete(b); return; }
      const rest = !moving && s.t[0] === 0 && s.t[1] === 0 && s.t[2] === 1 && s.t[3] === 1;
      b.style.translate = rest ? '' : s.p[0].toFixed(2) + 'px ' + s.p[1].toFixed(2) + 'px';
      b.style.scale = rest ? '' : s.p[2].toFixed(4) + ' ' + s.p[3].toFixed(4);
      if (!moving) live.delete(b);
    });
    raf = live.size ? requestAnimationFrame(frame) : 0;
  }

  // ---------- Мышка ----------
  const mouse = matchMedia('(hover: hover) and (pointer: fine)').matches;
  let over = null;
  let box = null;
  let down = null;
  function rectOf(b) { // место кнопки без учёта её собственного сдвига
    const r = b.getBoundingClientRect();
    const s = state.get(b);
    const [x, y] = s ? s.p : [0, 0];
    return { x: r.left - x + r.width / 2, y: r.top - y + r.height / 2, w: b.offsetWidth || r.width, h: b.offsetHeight || r.height };
  }
  function skin(b) {
    b.classList.add('kn');
    if (b.matches(FULL)) b.classList.add('kn-full');
    if (getComputedStyle(b).position === 'static') b.classList.add('kn-pos');
    let k = b.querySelector(':scope>kn-skin');
    if (!k) { k = document.createElement('kn-skin'); k.setAttribute('aria-hidden', 'true'); b.append(k); }
    return k;
  }
  function point(b, e) {
    const k = b.querySelector(':scope>kn-skin');
    if (!k) return;
    const r = k.getBoundingClientRect();
    k.style.setProperty('--kx', (Math.max(0, Math.min(1, (e.clientX - r.left) / r.width)) * 100).toFixed(1) + '%');
    k.style.setProperty('--ky', (Math.max(0, Math.min(1, (e.clientY - r.top) / r.height)) * 100).toFixed(1) + '%');
  }
  function pull(b, e) {
    if (b.matches(SMALL)) { const g = box.w > 120 ? 1 : 1.06; aim(b, 0, 0, g, box.w > 120 ? 1.04 : g); return; }
    const big = b.matches(BIG);
    const dx = Math.max(-1, Math.min(1, (e.clientX - box.x) / (box.w / 2)));
    const dy = Math.max(-1, Math.min(1, (e.clientY - box.y) / (box.h / 2)));
    const grow = big ? 1.02 : 1 + Math.min(0.07, 10 / box.w);
    aim(b, dx * (big ? 5 : 9), dy * (big ? 4 : 7), grow, big ? 1.03 : 1.07);
  }
  function enter(b, e) {
    over = b;
    box = rectOf(b);
    if (b.matches(FULL) && !chosen(b)) {
      const k = skin(b);
      k.style.setProperty('--kd', Math.ceil(Math.hypot(box.w, box.h) * 2.1) + 'px');
      point(b, e);
      k.getBoundingClientRect();
      b.classList.add('kn-in');
    }
    pull(b, e);
    // мышка влетела: кнопка сплющивается в её сторону
    const s = state.get(b);
    s.v[2] += b.matches(BIG) ? 0.25 : 1.3;
    s.v[3] -= b.matches(BIG) ? 0.25 : 1.6;
  }
  function leave(e) {
    const b = over;
    if (!b) return;
    over = null;
    if (e) point(b, e);
    b.classList.remove('kn-in');
    if (b.classList.contains('kn-hot')) cold(b, 200);
    aim(b, 0, 0, 1, 1);
  }
  if (mouse) {
    document.addEventListener('pointermove', (e) => {
      if (e.pointerType !== 'mouse') return;
      const b = find(e);
      if (b !== over) { leave(e); if (b) enter(b, e); } else if (b && b !== down) pull(b, e);
    }, { passive: true });
    document.documentElement.addEventListener('pointerleave', leave);
    addEventListener('scroll', () => { if (over) box = rectOf(over); }, { passive: true });
  }

  // ---------- Нажатие ----------
  document.addEventListener('pointerdown', (e) => {
    const b = find(e);
    if (!b || e.button !== 0) return;
    down = b;
    const wide = b.offsetWidth > 260;
    aim(b, 0, 2, wide ? 0.98 : 0.95, wide ? 0.93 : 0.89);
    if (e.pointerType === 'mouse') hot(b); // сразу, чтобы успеть до перехода
  }, { passive: true });
  function up(e) {
    const b = down;
    if (!b) return;
    down = null;
    const s = b === over ? (pull(b, e), state.get(b)) : aim(b, 0, 0, 1, 1);
    const k = b.offsetWidth > 260 ? 0.35 : 1;
    s.v[2] += b.matches(SMALL) && b.offsetWidth > 120 ? 0 : 2.6 * k; // пункты меню не вылезают за край панели
    s.v[3] += 3.6 * k;
  }
  addEventListener('pointerup', up);
  addEventListener('pointercancel', up);
  addEventListener('dragend', up);
  // пальцем и с клавиатуры: по готовому нажатию, чтобы не менять цвет при прокрутке
  document.addEventListener('click', (e) => {
    const b = find(e);
    if (!b || (e.pointerType === 'mouse' && e.detail)) return;
    hot(b);
    if (!e.detail) { const s = aim(b, 0, 0, 1, 1); s.v[2] += 3; s.v[3] -= 4; }
  }, true);
  addEventListener('pageshow', (e) => { if (e.persisted) { document.querySelectorAll('.kn-in,.kn-hot').forEach((b) => b.classList.remove('kn-in', 'kn-hot')); over = null; } });

  // ---------- Цвет нажатия ----------
  // Нажали — кнопка оранжевая, пока на ней мышка. Пальцем или с клавиатуры — на секунду
  const cool = new WeakMap();
  function hot(b) {
    if (document.documentElement.classList.contains('ex-live')) return;
    skin(b);
    b.classList.add('kn-hot');
    clearTimeout(cool.get(b));
    if (b !== over) cold(b, 1000);
  }
  function cold(b, ms) {
    clearTimeout(cool.get(b));
    cool.set(b, setTimeout(() => b.classList.remove('kn-hot'), ms));
  }
}());

/* ==== ranglar ==== */
// Fan rangi, mavzuga mos rasm va to'liq nomi: jadval, darslar, baholar, sharhlar, vazifalar
(function () {
  'use strict';
  // W — och chiziqlar, Y — aniq chiziqlar; har fan uchun [chap, o'ng] rasm, maydon 120x120
  const t = (x, y, size, text, col, rot) => '<text x="' + x + '" y="' + y + '" font-size="' + size + '" font-family="Georgia,serif" font-weight="700" fill="' + (col || 'W') + '"' + (rot ? ' transform="rotate(' + rot + ' ' + x + ' ' + y + ')"' : '') + '>' + text + '</text>';
  const p = (d, col, fill) => '<path d="' + d + '" stroke="' + (col || 'W') + '" fill="' + (fill || 'none') + '"/>';
  const c = (x, y, r, col, fill) => '<circle cx="' + x + '" cy="' + y + '" r="' + r + '" stroke="' + (col || 'W') + '" fill="' + (fill || 'none') + '"/>';
  const say = (word, size) => p('M44 14h66q8 0 8 8v30q0 8-8 8H78L64 74V60H44q-8 0-8-8V22q0-8 8-8z', 'Y') + '<text x="77" y="44" text-anchor="middle" font-size="' + Math.round(size * 0.78) + '" font-family="Arial,sans-serif" font-weight="800" fill="Y">' + word + '</text>';
  const star = (x, y, k, col) => '<path transform="translate(' + x + ' ' + y + ') scale(' + k + ')" d="M0-10 3-3.500 10-3 4.500 1.500 6.500 9 0 5-6.500 9-4.500 1.500-10-3-3-3.500z" stroke="none" fill="' + (col || 'Y') + '"/>';
  const leaf = 'M14 106C8 58 46 20 106 16c4 60-34 98-92 90zM14 106 76 46M40 80V54M40 80h28M58 62V40M58 62h24';
  const ART = {
    MATH: [t(4, 56, 58, 'π', 'Y') + t(48, 40, 34, '÷') + t(14, 104, 40, '√x') + t(76, 84, 40, '+', 'Y'), p('M14 104V24l74 80z', 'Y') + p('M14 90h14v14') + t(56, 48, 46, '∑') + t(88, 90, 34, '%')],
    PHYSICS: [p('M22 20v38a28 28 0 0 0 56 0V20H60v38a10 10 0 0 1-20 0V20zM22 34h18M60 34h18', 'Y') + p('M6 104q12-22 24 0t24 0 24 0 24 0'), '<g stroke="W" fill="none"><ellipse cx="62" cy="60" rx="52" ry="19"/><ellipse cx="62" cy="60" rx="52" ry="19" transform="rotate(60 62 60)"/><ellipse cx="62" cy="60" rx="52" ry="19" transform="rotate(120 62 60)"/></g>' + c(62, 60, 9, 'Y', 'Y') + c(112, 56, 5, 'Y', 'Y') + c(34, 20, 5, 'Y', 'Y')],
    BIO: [p('M24 4c0 28 44 28 44 56s-44 28-44 56M68 4c0 28-44 28-44 56s44 28 44 56', 'Y') + p('M28 16h36M34 28h24M28 48h36M28 72h36M34 90h24M28 104h36'), p(leaf, 'Y')],
    CHEMISTRY: [c(30, 34, 14, 'Y') + c(78, 58, 18) + c(34, 90, 10, 'Y') + p('M42 42 62 50M42 84 64 70'), p('M46 12h30M52 12v32L22 98q-5 10 6 10h66q11 0 6-10L70 44V12M36 76h50', 'Y') + c(52, 90, 5) + c(70, 86, 4)],
    ENGLISH: [t(2, 58, 58, 'A', 'Y', -8) + t(46, 96, 52, 'B') + t(8, 114, 34, 'c'), say('Hello!', 27) + t(70, 114, 28, 'abc')],
    GER: [t(2, 58, 54, 'Ä', 'Y', -6) + t(44, 98, 48, 'ß') + t(2, 114, 34, 'ü'), say('Hallo!', 27) + t(66, 114, 28, 'äöü')],
    RUS: [t(2, 58, 54, 'Я', 'Y', -6) + t(42, 98, 48, 'Ж') + t(4, 114, 34, 'ю'), say('Привет', 23) + t(56, 114, 28, 'абв')],
    UZBEK: [t(0, 54, 46, 'O‘', 'Y', -5) + t(40, 98, 46, 'G‘') + t(2, 114, 32, 'sh'), say('Salom!', 25) + p('M84 80l8 8h11v11l8 8-8 8H92l-8 8-8-8H65v-11l-8-8 8-8V88h11z')],
    CHINESE: [t(2, 62, 58, '你', 'Y') + t(40, 112, 50, '好'), p('M26 34q34-24 68 0v44q-34 24-68 0zM60 8v14M60 90v24M44 25v62M76 25v62', 'Y')],
    ECO: [p('M8 108h104M18 108V78h16v30M46 108V58h16v50M74 108V34h16v74', 'Y') + p('M10 56 42 32l20 10L104 8M88 8h16v16'), c(60, 60, 46) + p('M14 60h92M60 14c-30 28-30 64 0 92M60 14c30 28 30 64 0 92M22 36h76M22 84h76') + t(48, 74, 40, '$', 'Y')],
    FINANCE: [c(38, 42, 28, 'Y') + t(27, 56, 40, '$', 'Y') + p('M10 92c0-8 56-8 56 0s-56 8-56 0v14c0 8 56 8 56 0V92'), p('M60 60V12a48 48 0 1 0 48 48z') + p('M72 48V6a42 42 0 0 1 42 42z', 'Y') + t(34, 92, 30, '%')],
    BUS: [p('M8 42h84v58H8zM34 42V26h32v16M8 66h84M44 60h12v12H44z', 'Y') + p('M100 30l10-10M104 44h12M92 22V8'), p('M60 10a34 34 0 0 0-20 62v14h40V72a34 34 0 0 0-20-62zM44 96h32M50 106h20', 'Y') + p('M50 54l10 10 10-10M60 64v20M10 44H2M118 44h-8M18 14l-6-6M102 14l6-6')],
    AI: [p('M30 30h60v60H30zM44 30V12M60 30V12M76 30V12M44 108V90M60 108V90M76 108V90M30 44H12M30 60H12M30 76H12M108 44H90M108 60H90M108 76H90') + t(42, 72, 32, 'AI', 'Y'), p('M20 30 60 16 100 34 88 80 44 98 18 66zM20 30l68 50M60 16 44 98M100 34 18 66') + [[20, 30], [60, 16], [100, 34], [88, 80], [44, 98], [18, 66]].map((a) => c(a[0], a[1], 7, 'Y', 'Y')).join('')],
    IT: [t(0, 74, 64, '{ }', 'Y'), p('M8 18h104v70H8zM42 104h36M60 88v16') + p('M42 38 26 53l16 15M78 38l16 15-16 15M66 34 54 72', 'Y')],
    'P.E / GYM': [c(50, 56, 42, 'Y') + p('M50 38l17 12-6 20H39l-6-20zM50 38V14M67 50l22-8M61 70l14 20M39 70 25 90M33 50l-22-8', 'Y'), p('M8 44v32M20 32v56M100 32v56M112 44v32M20 60h80') + p('M30 26q30-26 60 0M30 98q30 20 60 0', 'Y')],
    'PER DEV': [p('M2 108 46 34l22 36 14-18 34 56z') + p('M46 34V6h26l-7 9 7 9H46', 'Y'), p('M60 104C-8 62 14 10 44 18q12 4 16 18 4-14 16-18c30-8 52 44-16 86z', 'Y') + p('M34 62h14l8-18 10 32 8-14h14')],
    'G PRES': [p('M34 56V28a18 18 0 0 1 36 0v28a18 18 0 0 1-36 0zM22 52a30 30 0 0 0 60 0M52 84v24M34 108h36', 'Y'), p('M10 16h100v60H10zM60 76v14M60 90 38 112M60 90l22 22') + p('M26 60l18-18 14 10 30-24', 'Y')],
    EXTRA: [star(34, 34, 2.600) + star(78, 74, 1.800, 'W') + star(26, 96, 1.300) + star(88, 20, 1, 'W'), p('M60 6c24 18 26 48 16 74H44C34 54 36 24 60 6zM44 58 26 78v18l18-16M76 58l18 20v18L76 80') + c(60, 42, 9, 'Y') + p('M50 88l10 26 10-26', 'Y')]
  };
  Object.assign(ART, { BIOLOGY: ART.BIO, SCIENCE: ART.CHEMISTRY, BUSINESS: ART.BUS, ECONOMICS: ART.ECO });
  const BOOK = [t(4, 60, 54, '?', 'Y') + t(44, 104, 54, '!'), p('M60 30Q34 12 8 20v72q26-8 52 10 26-18 52-10V20q-26-8-52 10zM60 30v72', 'Y') + p('M20 38q14-2 28 6M20 56q14-2 28 6M72 44q14-8 28-6M72 62q14-8 28-6')];
  const $$ = (q) => [...document.querySelectorAll(q)];
  // «10 A(full) — BIO · CHSB» => BIO; sharh va grafikda fan oxirida: «10 A(full) · MATH»
  const last = (s) => s.split('—').pop().split(' · ')[0].trim();
  const tail = (s) => s.split(/\s+[—·]\s+/).pop().trim();
  const css = document.createElement('style');
  document.head.append(css);
  const ready = new Set();
  function art(name) {
    const key = name.toUpperCase();
    if (ready.has(key)) return key;
    ready.add(key);
    const dark = window.tzmRang(key) === 6;   // sariq fonda rasm to'q
    const url = (body) => 'url("data:image/svg+xml,' + encodeURIComponent('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 120 120"><g stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round">' + body.replace(/"W"/g, dark ? '"#6b330066"' : '"#ffffff61"').replace(/"Y"/g, dark ? '"#4a2300b8"' : '"#ffffffbf"') + '</g></svg>').replace(/'/g, '%27') + '")';
    const pair = Object.prototype.hasOwnProperty.call(ART, key) ? ART[key] : BOOK;
    css.append('[data-fan="' + CSS.escape(key) + '"]{--fa:' + url(pair[0]) + ';--fb:' + url(pair[1]) + '}\n');
    return key;
  }
  // text — fan yozilgan element, box — bo'yaladigan karta
  function mark(text, box, pick) {
    if (!text || !box) return;
    const name = (pick || last)(text.textContent);
    if (!name) return;
    box.dataset.tzmC = window.tzmRang(name);
    box.dataset.fan = art(name);
    const full = window.tzmFan(name);
    if (full === name) return;
    const walk = document.createTreeWalker(text, NodeFilter.SHOW_TEXT);
    while (walk.nextNode()) {
      const n = walk.currentNode, at = n.data.lastIndexOf(name);
      if (at < 0) continue;
      n.data = n.data.slice(0, at) + full + n.data.slice(at + name.length);
      break;
    }
    if (full.length > 16) box.classList.add('is-long');
  }
  function run() {
    if (!document.body.classList.contains('tz-rang')) return;
    $$('.tz-oqp-deskjadval td a').forEach((a) => mark(a.querySelector('.tz-dl-subj') || a, a));
    $$('.tz-oqp .tzp-lesson').forEach((r) => { if (r.querySelector('.tzp-time')) mark(r.querySelector('.tzp-what b, .tzp-what a'), r); });
    $$('.tz-bf').forEach((c) => mark(c.querySelector('.tz-bf-nom > b'), c));
    $$('.tzm-bar-head span').forEach((s) => mark(s, s.closest('li'), tail));
    $$('.tz-sh-pcourse').forEach((s) => mark(s, s.closest('.tz-sh-pblok'), tail));
    if (document.body.classList.contains('page-vaz')) $$('.tz-oqp>.tzp-card>.tzp-h3>b').forEach((b) => mark(b, b.closest('.tzp-card')));
    if (document.body.classList.contains('page-darsim')) {
      $$('.tz-oqp>.tzp-h1').forEach((h) => { mark(h, h); h.classList.add('tz-fan-bosh'); h.closest('.tz-oqp').dataset.tzmC = h.dataset.tzmC; });
    }
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', run); else run();
})();
