<?php
// O'QUVCHI PORTALI — maket qobig'ida (oquvchi-portal-ui.html).
//
// Faqat o'z ma'lumoti: BUGUN (bugungi darslar + xulosa), Baholarim, Davomat,
// Vazifalar, Imtihonlarim, Olimpiadalar, E'lonlar. Muloqot — o'qituvchilarnikidek
// umumiy chat (muloqot.php). Reyting YO'Q, boshqa o'quvchi ko'rinmaydi.
//
// Baholar Moodle gradebook'ida emas (chorak o'zbekcha mantiqda) — student_view
// backendidan o'qiladi. baholarim.php (standart layout) o'qituvchi boshqa
// o'quvchini ko'rishi uchun qoladi; bu portal — o'quvchining O'ZI uchun.

require(__DIR__ . '/../../config.php');

use local_targetzenit\output\maket;
use local_targetzenit\student_view;
use local_targetzenit\timetable;
use local_targetzenit\journal;
use local_targetzenit\elon;
use local_targetzenit\exam;
use local_targetzenit\turniket;
use local_targetzenit\detention;

require_login();
$ctx = context_system::instance();
// Bu portal o'quvchining ma'lumotini ko'rsatadi: o'quvchining O'ZI ($USER)
// yoki OTA-ONA (Guardian akkaunti — tanlangan FARZAND ma'lumoti). Xodim
// bo'lsa o'z ish portaliga yo'naltiramiz.
$otami = \local_targetzenit\ota::otami();
if (!$otami && !\local_targetzenit\output\maket::oquvchimi()) {
    redirect(new moodle_url('/local/targetzenit/bosh.php'));
}

$view = optional_param('view', 'bugun', PARAM_ALPHA);
$t = fn(string $k, $a = null) => get_string($k, 'local_targetzenit', $a);

$PAGE->set_context($ctx);
$PAGE->set_url(new moodle_url('/local/targetzenit/oquvchi_portal.php', ['view' => $view]
    // Til almashtirilganda tanlangan hafta saqlansin.
    + ($view === 'jadval' && ($sana = optional_param('sana', '', PARAM_ALPHANUMEXT)) !== '' ? ['sana' => $sana] : [])));
$PAGE->set_pagelayout('embedded');
$PAGE->set_title($t('oq_portal'));
$PAGE->requires->css('/local/targetzenit/styles.css');

$year = timetable::current_year();
$uid = (int) $USER->id;
// Ota-ona: barcha ma'lumot TANLANGAN FARZAND bo'yicha (sessiyada turadi,
// ?farzand=ID bilan almashtiriladi — tanlagich chiplar pastda chiziladi).
if ($otami) {
    $uid = \local_targetzenit\ota::joriy((int) $USER->id,
        optional_param('farzand', 0, PARAM_INT));
}

// --------------------------------------------------- yordamchi: chorak tanlash
$terms = array_values(timetable::terms($year));
$joriy_term = function () use ($terms) {
    $bugun = date('Y-m-d');
    foreach ($terms as $i => $tm) {
        if ($bugun >= $tm->startdate && $bugun <= $tm->enddate) {
            return $i;
        }
    }
    return 0;
};

// Baho katagi (baholarim.php naqshi).
$katak = function ($it) {
    $sana = userdate(strtotime($it->lessondate ?? date('Y-m-d')), '%d.%m');
    $izoh = $sana . (!empty($it->topic) ? ' · ' . format_string($it->topic) : '');
    if ($it->grade !== null && $it->grade !== '') {
        $sinf = $it->grade >= 4 ? 'ok' : ($it->grade >= 3 ? 'mid' : 'low');
        return html_writer::tag('span', $it->grade,
            ['class' => 'tz-g tz-g-' . $sinf, 'title' => $izoh]);
    }
    if (($it->attendance ?? 'present') !== 'present') {
        $belgi = journal::CODES_BACK[$it->attendance] ?? '';
        return html_writer::tag('span', $belgi,
            ['class' => 'tz-g tz-g-yoq', 'title' => $izoh]);
    }
    return '';
};

maket::boshla($view);
// O'qituvchi paneli o'lchamida — keng monitor­da gorizontal yoyilib ketmasin.
echo html_writer::start_div('tz-oqp', ['style' => 'max-width:1180px;margin:0 auto']);

if ($otami) {
    if (!$uid) {
        // Farzand akkauntlari hali ochilmagan (ertalabki sinxrondan oldin).
        echo html_writer::div($t('ota_farzand_yoq'), 'tz-mur-ogoh');
        echo html_writer::end_div();
        maket::tugat();
        exit;
    }
    echo \local_targetzenit\ota::tanlagich((int) $USER->id, $uid, $PAGE->url);
}

switch ($view) {

// ==================================================================== BUGUN
case 'bugun':
default:
    if (\local_targetzenit\output\yangi::yoqilgan($view)) {
        echo \local_targetzenit\output\yangi::kun_karta($t('oq_hi',
            s(\local_targetzenit\output\yangi::salom_ismi($USER, !\local_targetzenit\ota::otami()))), $terms);
    } else {
        echo html_writer::div($t('oq_hi', s($USER->firstname)), 'tzp-h1');
        echo html_writer::div($t('oq_bugun_sub'), 'tzp-sub');
    }

    // --------- MA'LUMOTLAR
    $termidx = $joriy_term();
    $term = $terms[$termidx] ?? null;
    $ortachalar = []; $jami = 0; $yoq = 0; $bahosoni = 0;
    foreach (($term ? student_view::grades($uid, $term->startdate, $term->enddate) : []) as $v) {
        if ($v['ortacha'] !== null) {
            $ortachalar[] = $v['ortacha'];
        }
        $bahosoni += count($v['baholar']);
        $d = $v['davomat'];
        $jami += (int) $d['jami'];
        $yoq += (int) $d['absent'] + (int) $d['excused'];
    }
    $umumiy = $ortachalar ? round(array_sum($ortachalar) / count($ortachalar), 1) : null;
    $davpct = $jami ? round(($jami - $yoq) / $jami * 100) : null;

    $vaznear = student_view::homework($uid, $year, 7);
    $elonlar = elon::for_student($uid);

    // Bugungi darslar — _slot (jadval + reja MAVZU) + o'z yozuvi (fakt/baho).
    $darslar = student_view::bugun_darslar($uid, $year, date('Y-m-d'));
    $nowmin = (int) date('G') * 60 + (int) date('i');
    $tomin = fn($s) => preg_match('/(\d{1,2}):(\d{2})/', (string) $s, $m)
        ? (int) $m[1] * 60 + (int) $m[2] : -1;
    $darsurl = fn($d) => new moodle_url('/local/targetzenit/darsim.php',
        ['course' => (int) $d->courseid, 'date' => date('Y-m-d'), 'lessonno' => (int) $d->lessonno]);

    echo html_writer::start_div('tzp-cols');

    // =================== CHAP USTUN: bugungi darslar
    echo html_writer::start_div('tz-oqp-left');
    echo html_writer::start_div('tzp-card');
    echo html_writer::div($t('oq_today_lessons'), 'tzp-h3');
    if (!$darslar) {
        echo html_writer::div($t('oq_no_lessons'), 'tzp-sub');
    } else {
        foreach ($darslar as $d) {
            $bosh = $tomin($d->starttime); $oxir = $tomin($d->endtime);
            $hozir = ($bosh >= 0 && $oxir >= 0 && $nowmin >= $bosh && $nowmin < $oxir);
            $hw = (trim((string) $d->homework) !== '');
            // Mavzu — fakt (o'tilgan) bo'lmasa reja (KTP), ikkalasi ham yo'q bo'lsa bo'sh.
            // QISQARTIRILADI (2026-12-10, foydalanuvchi): KTP avto-mavzusi butun
            // dars rejasini («By the end of the lesson students will…») tutishi
            // mumkin — ro'yxatda o'quvchiga faqat qisqa nom kerak, to'lig'i
            // «Ko'rish» (darsim) sahifasida qoladi.
            $mavzu = (trim((string) $d->topic) !== '')
                ? html_writer::div(
                    shorten_text(format_string($d->topic), 90),
                    'tz-dl-topic', ['title' => format_string($d->topic)]) : '';
            echo html_writer::div(
                html_writer::div(
                    html_writer::tag('b', $d->starttime ? s($d->starttime) : (string) $d->lessonno)
                    . html_writer::tag('small', $t('oq_para') . ' ' . (int) $d->lessonno),
                    'tzp-time')
                . html_writer::div(
                    html_writer::tag('b', format_string($d->subjectname))
                    . ($d->room ? ' · ' . html_writer::tag('span', s($d->room), ['class' => 'tzp-sub']) : '')
                    . ($hozir ? ' ' . html_writer::tag('span', $t('oq_now'), ['class' => 'tzp-nowtag']) : '')
                    . $mavzu, 'tzp-what')
                . ($hw ? html_writer::tag('span', $t('oq_hw_given'),
                    ['class' => 'tz-pill tz-pill-a']) : '')
                // Ota-onaga dars sahifasi havolasi chizilmaydi (darsim
                // o'quvchi akkauntiga mo'ljallangan — yozilish tekshiradi).
                . ($otami ? '' : html_writer::link($darsurl($d), $t('oq_view'),
                    ['class' => 'tzp-btn'])),
                'tzp-lesson' . ($hozir ? ' tzp-now' : ''),
                $oxir >= 0 ? ['data-oxir' => $oxir] : []);
        }
    }
    echo html_writer::end_div();   // card

    // --------- DETENTION — bugun va yaqin kunlardagi qoldirishlar.
    // Darslar ro'yxatidan KEYIN: kun rejasining davomi («darsdan keyin
    // qolasan»). Karta faqat qoldirilgan bo'lsa chiziladi — bo'sh karta
    // har kuni turmasin. try/catch: jadval hali yaratilmagan saytda portal
    // yiqilmasin (deploy cron'idan oldin).
    try {
        $detentionlar = detention::oquvchi($uid, date('Y-m-d'),
            date('Y-m-d', strtotime('+14 days')));
    } catch (\Throwable $e) {
        $detentionlar = [];
    }
    if ($detentionlar) {
        echo html_writer::start_div('tzp-card');
        echo html_writer::div($t('det_card') . ' '
            . html_writer::tag('span', count($detentionlar), ['class' => 'tzp-cnt']),
            'tzp-h3');
        echo html_writer::div($t('det_oq_izoh'), 'tzp-note');
        foreach ($detentionlar as $c) {
            $bugunmi = ((string) $c->sana === date('Y-m-d'));
            echo html_writer::div(
                html_writer::div(
                    html_writer::tag('b', s((string) $c->boshvaqt))
                    . html_writer::tag('small',
                        userdate(strtotime((string) $c->sana), '%d-%B')),
                    'tzp-time')
                . html_writer::div(
                    html_writer::tag('b', $t('det_label')
                        . ($c->clubname ? ' · ' . s((string) $c->clubname) : ''))
                    . ($c->xona ? ' · ' . html_writer::tag('span', s((string) $c->xona),
                        ['class' => 'tzp-sub']) : '')
                    . html_writer::div(
                        detention::sabab_label((string) $c->sabab)
                        . ($c->coursename ? ' · ' . format_string($c->coursename) : '')
                        . ($c->izoh ? ' — ' . s((string) $c->izoh) : ''),
                        'tz-dl-topic'),
                    'tzp-what')
                . html_writer::tag('span',
                    $bugunmi ? $t('det_bugun') : detention::holat_label((string) $c->holat),
                    ['class' => 'tz-det-chip']),
                'tzp-lesson tzp-det');
        }
        echo html_writer::end_div();
    }
    echo html_writer::end_div();   // left

    // =================== O'NG USTUN: turniket / vazifa / baho / e'lon / o'zlashtirish
    echo html_writer::start_div('tz-oqp-right');

    // --- Bugun maktabda (turniket) — ota-ona birinchi shuni qaraydi.
    // Karta faqat turniket yozuvi BOR odamga chiziladi: akkaunti Face ID
    // bilan bog'lanmagan o'quvchida har kuni bo'sh karta turmasin.
    if (turniket::has_any($uid)) {
        $tzobj = \core_date::get_user_timezone_object($USER);
        $hozirkc = new DateTime('now', $tzobj);
        $bugunkc = $hozirkc->format('Y-m-d');
        $kcrows = [];
        foreach (turniket::oy_rows($uid, (int) $hozirkc->format('Y'),
                (int) $hozirkc->format('n'), $USER) as $r) {
            $rsana = (new DateTime('@' . $r->vaqt))->setTimezone($tzobj)->format('Y-m-d');
            if ($rsana === $bugunkc) {
                $kcrows[] = $r;
            }
        }
        echo html_writer::start_div('tzp-card');
        echo html_writer::div($t('oq_kc_card'), 'tzp-h3');
        if (!$kcrows) {
            echo html_writer::div($t('oq_kc_none'), 'tzp-sub');
        } else {
            $oxirgi = end($kcrows);
            // Holat pilli faqat yo'nalish aniq bo'lsa ('otdi' = noma'lum).
            if ($oxirgi->yonalish === 'kirdi') {
                echo html_writer::div(html_writer::tag('span', $t('oq_kc_inside'),
                    ['class' => 'tz-pill tz-pill-g']), '', ['style' => 'margin-bottom:7px']);
            } else if ($oxirgi->yonalish === 'chiqdi') {
                echo html_writer::div(html_writer::tag('span',
                    $t('oq_kc_left') . ' · ' . userdate((int) $oxirgi->vaqt, '%H:%M'),
                    ['class' => 'tz-pill tz-pill-a']), '', ['style' => 'margin-bottom:7px']);
            }
            echo html_writer::start_div('tz-kcmini');
            foreach ($kcrows as $r) {
                $belgi = $r->yonalish === 'kirdi' ? '↓ ' : ($r->yonalish === 'chiqdi' ? '↑ ' : '· ');
                echo html_writer::tag('span',
                    $belgi . userdate((int) $r->vaqt, '%H:%M'),
                    ['class' => 'tz-kcmini-chip'
                        . ($r->yonalish === 'kirdi' ? ' tz-kirdi'
                            : ($r->yonalish === 'chiqdi' ? ' tz-chiqdi' : '')),
                     'title' => s((string) $r->terminal)]);
            }
            echo html_writer::end_div();
        }
        echo html_writer::div(html_writer::link(
            new moodle_url('/local/targetzenit/kirdi_chiqdi.php',
                $otami ? ['userid' => $uid] : []),
            $t('oq_kc_all') . ' →'), 'tzp-sub');
        echo html_writer::end_div();
    }

    // --- Uyga vazifalar
    echo html_writer::start_div('tzp-card');
    echo html_writer::div($t('oq_nav_vaz')
        . ' ' . html_writer::tag('span', count($vaznear), ['class' => 'tzp-cnt']), 'tzp-h3');
    if (!$vaznear) {
        echo html_writer::div($t('mg_nohomework'), 'tzp-sub');
    } else {
        $vazurl = new moodle_url('/local/targetzenit/oquvchi_portal.php', ['view' => 'vaz']);
        $bugun = date('Y-m-d');
        $erta = date('Y-m-d', strtotime('+1 day'));
        echo html_writer::start_tag('ul', ['class' => 'tzp-todo']);
        foreach (array_slice($vaznear, 0, 5) as $h) {
            // Rang va muddat matni — bugun=qizil, ertaga=sariq, keyin=ko'k.
            if ($h->lessondate === $bugun) {
                $rang = 'tzp-r'; $muddat = $t('oq_due_today');
            } else if ($h->lessondate === $erta) {
                $rang = 'tzp-a'; $muddat = $t('oq_due_tomorrow');
            } else {
                $rang = 'tzp-b';
                $muddat = $t('oq_due_on', userdate(strtotime($h->lessondate), '%d-%B'));
            }
            echo html_writer::tag('li',
                html_writer::tag('span', '!', ['class' => 'tzp-n ' . $rang])
                . html_writer::div(
                    html_writer::link($vazurl, html_writer::tag('b',
                        format_string($h->coursename) . ' — ' . $muddat))
                    . html_writer::tag('small', s(shorten_text((string) $h->homework, 90)))));
        }
        echo html_writer::end_tag('ul');
    }
    echo html_writer::end_div();

    // --- Bugungi baholarim
    $bugbaho = array_filter($darslar, fn($d) => $d->grade !== null && $d->grade !== '');
    echo html_writer::start_div('tzp-card');
    echo html_writer::div($t('oq_today_grades'), 'tzp-h3');
    if (!$bugbaho) {
        echo html_writer::div($t('oq_no_today_grades'), 'tzp-sub');
    } else {
        foreach ($bugbaho as $d) {
            echo html_writer::div(
                ($otami ? format_string($d->subjectname)
                    : html_writer::link($darsurl($d), format_string($d->subjectname)))
                . html_writer::tag('span', $katak($d)), 'tz-kv');
        }
    }
    echo html_writer::div(html_writer::link(
        new moodle_url('/local/targetzenit/oquvchi_portal.php', ['view' => 'baho']),
        $t('oq_all_grades') . ' →'), 'tzp-sub');
    echo html_writer::end_div();

    // --- Maktab e'lonlari
    echo html_writer::start_div('tzp-card');
    echo html_writer::div($t('oq_nav_elon'), 'tzp-h3');
    if (!$elonlar) {
        echo html_writer::div($t('elonim_none'), 'tzp-sub');
    } else {
        foreach (array_slice($elonlar, 0, 3) as $e) {
            $meta = userdate((int) $e->timecreated, '%d-%B')
                . ($e->turi === 'majlis' && $e->sana
                    ? ' · 📅 ' . userdate(strtotime($e->sana), '%d-%B')
                        . ($e->xona ? ' ' . s($e->xona) : '') : '');
            echo html_writer::div(
                html_writer::tag('b', s($e->sarlavha))
                . html_writer::tag('small', $meta, ['style' => 'display:block;color:var(--tzp-muted,#5f6b66)']),
                '', ['style' => 'padding:7px 0;border-bottom:1px dashed var(--tzp-line,#d6ddda)']);
        }
    }
    echo html_writer::div(html_writer::link(
        new moodle_url('/local/targetzenit/oquvchi_portal.php', ['view' => 'elon']),
        $t('oq_nav_elon') . ' →'), 'tzp-sub');
    echo html_writer::end_div();

    // --- Chorak o'zlashtirishim (faqat o'z natijang)
    echo html_writer::start_div('tzp-card');
    echo html_writer::div($t('oq_perf'), 'tzp-h3');
    echo html_writer::div($t('oq_privacy'), 'tzp-note');
    echo html_writer::div(html_writer::tag('span', $t('oq_st_avg'))
        . html_writer::tag('b', $umumiy !== null ? (string) $umumiy : '—',
            ['class' => 'tz-pill ' . ($umumiy !== null && $umumiy >= 4 ? 'tz-pill-g'
                : ($umumiy !== null && $umumiy < 3 ? 'tz-pill-r' : ''))]), 'tz-kv');
    echo html_writer::div(html_writer::tag('span', $t('oq_st_att'))
        . html_writer::tag('b', $davpct !== null ? $davpct . '%' : '—'), 'tz-kv');
    echo html_writer::div(html_writer::tag('span', $t('oq_graded_lessons'))
        . html_writer::tag('b', (string) $bahosoni), 'tz-kv');
    echo html_writer::end_div();

    echo html_writer::end_div();   // right
    echo html_writer::end_div();   // tzp-cols
    break;

// ================================================================= BAHOLARIM
case 'baho':
    echo html_writer::div($t('oq_nav_baho'), 'tzp-h1');
    $termidx = optional_param('term', $joriy_term(), PARAM_INT);
    if (!isset($terms[$termidx])) {
        $termidx = $joriy_term();
    }
    // Ikki rejim (2026-12-10, foydalanuvchi): «Fanlar» — chorak jadvali,
    // «Kunlar» — kundalik lenta («9-dekabrda nima oldi?» savoliga javob).
    $rejim = optional_param('rejim', 'fan', PARAM_ALPHA);
    if ($rejim !== 'kun') {
        $rejim = 'fan';
    }
    $rurl = fn(string $r, int $ti) => new moodle_url(
        '/local/targetzenit/oquvchi_portal.php',
        ['view' => 'baho', 'term' => $ti, 'rejim' => $r]);
    // YANGI DIZAYN: bitta qatorli panel va fan kartalari.
    $yangimi = \local_targetzenit\output\yangi::yoqilgan($view);
    if ($yangimi) {
        echo \local_targetzenit\output\yangi::baho_panel($terms, $termidx, $rejim);
        if ($rejim === 'fan') {
            echo \local_targetzenit\output\yangi::baholar($uid, $year, $terms[$termidx] ?? null);
            break;
        }
    }
    echo $yangimi ? '' : html_writer::div(
        html_writer::link($rurl('fan', $termidx), $t('oq_baho_fan_rejim'),
            ['class' => 'tz-vtab' . ($rejim === 'fan' ? ' tz-on' : '')])
        . html_writer::link($rurl('kun', $termidx), $t('oq_baho_kun_rejim'),
            ['class' => 'tz-vtab' . ($rejim === 'kun' ? ' tz-on' : '')]),
        'tz-vtabs', ['style' => 'margin-bottom:10px']);
    // Chorak tanlagich (chiplar).
    if ($terms && !$yangimi) {
        $chips = '';
        foreach ($terms as $i => $tm) {
            $chips .= html_writer::link(
                new moodle_url('/local/targetzenit/oquvchi_portal.php',
                    ['view' => 'baho', 'term' => $i, 'rejim' => $rejim]),
                s($tm->name), ['class' => 'tz-dir-chip' . ($i === $termidx ? ' tz-on' : '')]);
        }
        echo html_writer::div($t('oq_term') . ': ' . $chips, 'tz-mur-filtr');
    }

    // ---------------- KUNLAR REJIMI: kundalik lenta
    if ($rejim === 'kun') {
        echo html_writer::div($t('oq_baho_kun_sub'), 'tzp-sub');
        $term = $terms[$termidx] ?? null;
        $lenta = $term
            ? student_view::baholar_kunlik($uid, $term->startdate, $term->enddate) : [];

        // --- FILTRLAR (2026-12-11, foydalanuvchi): fan va aniq sana.
        // Chorak standart-joriy (joriy_term sanadan hisoblaydi — 3-chorak
        // boshlanishi bilan o'zi o'tadi), chiplardan boshqasi tanlanadi.
        $ffan = optional_param('fan', 0, PARAM_INT);
        $fsana = optional_param('sana', '', PARAM_TEXT);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fsana)) {
            $fsana = '';
        }
        // OY filtri (2026-12-11: «bir oylik baholarni ko'rmoqchiman») —
        // tanlangan chorak ichidagi oylar ro'yxati.
        $foy = optional_param('oy', '', PARAM_TEXT);
        if (!preg_match('/^\d{4}-\d{2}$/', $foy)) {
            $foy = '';
        }
        $oylarsel = [];
        if ($term) {
            $k = new DateTime(substr($term->startdate, 0, 7) . '-01');
            $oxir = substr($term->enddate, 0, 7);
            while ($k->format('Y-m') <= $oxir) {
                $oylarsel[$k->format('Y-m')] =
                    userdate($k->getTimestamp(), '%B %Y');
                $k->modify('first day of next month');
            }
        }
        if ($foy !== '' && !isset($oylarsel[$foy])) {
            $foy = '';
        }
        // Fan ro'yxati FILTRDAN OLDINGI lentadan — tanlov hech qachon
        // "yo'qolib" qolmasin (filtrlangan bo'sh natijada ham ro'yxat turadi).
        $fanlarsel = [];
        foreach ($lenta as $r) {
            $fanlarsel[(int) $r->courseid] = format_string($r->coursename);
        }
        asort($fanlarsel);

        echo html_writer::start_tag('form', ['method' => 'get',
            'class' => 'tz-mur-filtr', 'style' => 'margin-bottom:12px']);
        foreach (['view' => 'baho', 'rejim' => 'kun', 'term' => $termidx] as $k => $v) {
            echo html_writer::empty_tag('input',
                ['type' => 'hidden', 'name' => $k, 'value' => $v]);
        }
        echo html_writer::start_tag('select', ['name' => 'fan',
            'class' => 'tz-kurs-sel', 'onchange' => 'this.form.submit()',
            'title' => $t('subject')]);
        echo html_writer::tag('option', $t('oq_all_fan'), ['value' => '0']);
        foreach ($fanlarsel as $cid => $nom) {
            echo html_writer::tag('option', $nom, ['value' => $cid]
                + ($cid === $ffan ? ['selected' => 'selected'] : []));
        }
        echo html_writer::end_tag('select');
        // Oy tanlagich: oy tanlansa aniq-sana tozalanadi (ikkisi bir vaqtda
        // ma'nosiz), va aksincha.
        echo html_writer::start_tag('select', ['name' => 'oy',
            'class' => 'tz-kurs-sel',
            'onchange' => "this.form.sana.value='';this.form.submit()"]);
        echo html_writer::tag('option', $t('oq_all_oy'), ['value' => '']);
        foreach ($oylarsel as $ov => $onom) {
            echo html_writer::tag('option', $onom, ['value' => $ov]
                + ($ov === $foy ? ['selected' => 'selected'] : []));
        }
        echo html_writer::end_tag('select');
        echo html_writer::empty_tag('input', ['type' => 'date', 'name' => 'sana',
            'value' => $fsana,
            'onchange' => "this.form.oy.value='';this.form.submit()",
            'min' => $term->startdate ?? '', 'max' => $term->enddate ?? '']);
        if ($ffan || $fsana !== '' || $foy !== '') {
            echo html_writer::link($rurl('kun', $termidx), $t('oq_show_all'),
                ['class' => 'tzp-btn']);
        }
        echo html_writer::end_tag('form');

        if ($ffan) {
            $lenta = array_values(array_filter($lenta,
                fn($r) => (int) $r->courseid === $ffan));
        }
        if ($fsana !== '') {
            $lenta = array_values(array_filter($lenta,
                fn($r) => $r->lessondate === $fsana));
        } else if ($foy !== '') {
            $lenta = array_values(array_filter($lenta,
                fn($r) => strpos($r->lessondate, $foy) === 0));
        }
        if (!$lenta) {
            echo html_writer::div($t('mg_nogrades'), 'tz-dir-none');
            break;
        }
        $attinfo = [
            'absent' => [$t('att_absent'), 'tz-pill-r'],
            'late' => [$t('att_late'), 'tz-pill-a'],
            'excused' => [$t('att_excused'), ''],
        ];
        $kunlar = [];
        foreach ($lenta as $r) {
            $kunlar[$r->lessondate][] = $r;
        }
        foreach ($kunlar as $sana => $qatorlar) {
            echo html_writer::start_div('tzp-card');
            echo html_writer::div(
                userdate(strtotime($sana), '%d-%B, %A'), 'tzp-h3');
            foreach ($qatorlar as $r) {
                $ong = '';
                if ($r->grade !== null && $r->grade !== '') {
                    $g = (int) $r->grade;
                    $ong .= html_writer::tag('span', s($r->grade),
                        ['class' => 'tz-g tz-g-'
                            . ($g >= 4 ? 'ok' : ($g >= 3 ? 'mid' : 'low'))]);
                }
                if ($r->hwgrade !== null && (int) $r->hwgrade > 0) {
                    $hg = (int) $r->hwgrade;
                    $ong .= ' ' . html_writer::tag('span',
                        $t('oq_uv_qisqa') . ': ' . $hg,
                        ['class' => 'tz-pill '
                            . ($hg >= 4 ? 'tz-pill-g' : ($hg >= 3 ? 'tz-pill-a' : 'tz-pill-r'))]);
                }
                if (($r->attendance ?? 'present') !== 'present'
                        && isset($attinfo[$r->attendance])) {
                    [$lab, $cls] = $attinfo[$r->attendance];
                    $ong .= ' ' . html_writer::tag('span', $lab,
                        ['class' => 'tz-pill ' . $cls]);
                }
                $izoh = trim((string) $r->comment);
                echo html_writer::div(
                    html_writer::tag('span',
                        html_writer::tag('b', format_string($r->coursename))
                        . (trim((string) $r->topic) !== ''
                            ? html_writer::tag('small',
                                ' · ' . shorten_text(format_string($r->topic), 60),
                                ['class' => 'tzp-sub']) : '')
                        . ($izoh !== ''
                            ? html_writer::tag('small', ' · ' . s($izoh),
                                ['class' => 'tzp-sub']) : ''))
                    . html_writer::tag('b', $ong), 'tz-kv');
            }
            echo html_writer::end_div();
        }
        break;
    }

    echo html_writer::div($t('oq_baho_sub'), 'tzp-sub');
    echo html_writer::div($t('oq_baho_note'), 'tzp-note');
    $term = $terms[$termidx] ?? null;
    $fanlar = $term ? student_view::grades($uid, $term->startdate, $term->enddate) : [];
    if (!$fanlar) {
        echo html_writer::div($t('mg_nogrades'), 'tz-dir-none');
        break;
    }
    // Kurs idnumber xaritasi + summativ natijalar (idnumber bo'yicha guruhlab).
    $idnmap = $DB->get_records_list('course', 'id', array_keys($fanlar), '', 'id, idnumber');
    $summ = [];
    foreach (exam::for_student($uid, $year, (string) $term->name) as $r) {
        $summ[(string) $r->courseidnumber][] = $r;
    }
    $baho5 = fn($pct) => $pct >= 86 ? 5 : ($pct >= 66 ? 4 : ($pct >= 30 ? 3 : 2));
    $gcls = fn($b) => $b >= 4 ? 'ok' : ($b >= 3 ? 'mid' : 'low');
    $gbadge = fn($b) => html_writer::tag('span', (string) $b,
        ['class' => 'tz-g tz-g-' . $gcls((int) $b)]);

    $body = '';
    $i = 0;
    foreach ($fanlar as $cid => $v) {
        $i++;
        $ts = exam::term_score($uid, (int) $cid, $year, (string) $term->name);
        $idn = (string) ($idnmap[$cid]->idnumber ?? '');
        $d = $v['davomat'];
        $davpct = $d['jami']
            ? round(($d['jami'] - $d['absent'] - $d['excused']) / $d['jami'] * 100) : 100;

        // --- asosiy qator (bosiladi)
        $jami = $ts->total !== null ? (string) $ts->total
            : html_writer::tag('span', $t('oq_kutilmoqda'), ['class' => 'tzp-sub']);
        $chorak = $ts->baho !== null ? $gbadge($ts->baho)
            : html_writer::tag('span', '—', ['class' => 'tz-g tz-g-mid']);
        $body .= html_writer::tag('tr',
            html_writer::tag('td', html_writer::tag('b', format_string($v['course']->fullname ?? '')))
            . html_writer::tag('td', $ts->fb !== null ? (string) round($ts->fb) : '—')
            . html_writer::tag('td', $ts->bsb !== null ? (string) round($ts->bsb) : '—')
            . html_writer::tag('td', $ts->chsb !== null ? (string) round($ts->chsb) : '—')
            . html_writer::tag('td', $jami)
            . html_writer::tag('td', $chorak)
            . html_writer::tag('td', $davpct . '%')
            . html_writer::tag('td', $t('oq_tarix') . ' ▾', ['class' => 'tz-exp']),
            ['class' => 'tz-frow', 'data-fd' => $i, 'style' => 'cursor:pointer']);

        // --- tafsilot: baho tarixi (kundalik + summativ), sana bo'yicha
        $tarix = [];
        foreach ($v['items'] as $it) {
            if ($it->grade !== null && $it->grade !== '') {
                $tarix[] = ['t' => strtotime($it->lessondate), 'tur' => $t('oq_tur_fb'),
                    'mavzu' => (string) $it->topic, 'baho' => $gbadge((int) $it->grade)];
            }
            // Uy vazifa bahosi (alohida qator).
            if (isset($it->hwgrade) && $it->hwgrade !== null && (int) $it->hwgrade > 0) {
                $tarix[] = ['t' => strtotime($it->lessondate), 'tur' => $t('mg_homework'),
                    'mavzu' => (string) $it->topic, 'baho' => $gbadge((int) $it->hwgrade)];
            }
        }
        foreach ($summ[$idn] ?? [] as $r) {
            if ($r->score === null) {
                continue;
            }
            $pct = $r->maxscore > 0 ? round($r->score / $r->maxscore * 100) : 0;
            $tarix[] = ['t' => strtotime((string) $r->sana), 'tur' => (string) $r->turi,
                'mavzu' => (string) $r->name,
                'baho' => round($r->score) . '/' . round($r->maxscore) . ' · ' . $gbadge($baho5($pct))];
        }
        usort($tarix, fn($a, $b) => $b['t'] <=> $a['t']);

        if (!$tarix) {
            $det = html_writer::div($t('mg_nograde'), 'tzp-sub p-2');
        } else {
            $trs = '';
            foreach ($tarix as $x) {
                $trs .= html_writer::tag('tr',
                    html_writer::tag('td', s(userdate($x['t'], '%d-%b')))
                    . html_writer::tag('td', s($x['tur']))
                    . html_writer::tag('td', $x['mavzu'] !== '' ? format_string($x['mavzu']) : '—')
                    . html_writer::tag('td', $x['baho']));
            }
            $det = html_writer::div(html_writer::tag('table',
                html_writer::tag('thead', html_writer::tag('tr',
                    html_writer::tag('th', $t('mg_date')) . html_writer::tag('th', $t('oq_col_tur'))
                    . html_writer::tag('th', $t('oq_col_mavzu')) . html_writer::tag('th', $t('oq_col_baho'))))
                . html_writer::tag('tbody', $trs), ['class' => 'tz-dir-table']), 'tz-scroll');
        }
        $body .= html_writer::tag('tr',
            html_writer::tag('td', $det, ['colspan' => 8]),
            ['class' => 'tz-fdet', 'id' => 'tz-fd-' . $i, 'style' => 'display:none']);
    }

    echo html_writer::div(html_writer::tag('table',
        html_writer::tag('thead', html_writer::tag('tr',
            html_writer::tag('th', $t('subject'))
            . html_writer::tag('th', 'FB') . html_writer::tag('th', 'BSB+LI')
            . html_writer::tag('th', 'CHSB') . html_writer::tag('th', $t('oq_col_jami'))
            . html_writer::tag('th', $t('oq_col_chorak'))
            . html_writer::tag('th', $t('mg_attendance')) . html_writer::tag('th', '')))
        . html_writer::tag('tbody', $body),
        ['class' => 'tz-baholarim tz-dir-table']), 'tz-dir-tablewrap');
    echo html_writer::div($t('oq_chsb_note'), 'tzp-sub');

    // Fan qatorini bosganda tarix ochiladi/yopiladi.
    $PAGE->requires->js_amd_inline("require([], function() {
        document.querySelectorAll('.tz-frow').forEach(function(r) {
            r.addEventListener('click', function() {
                var d = document.getElementById('tz-fd-' + r.dataset.fd);
                if (d) { d.style.display = (d.style.display === 'none' ? 'table-row' : 'none'); }
            });
        });
    });");
    break;

// ================================================================== DAVOMAT
case 'davomat':
    $termidx = $joriy_term();
    $term = $terms[$termidx] ?? null;
    $all = optional_param('all', 0, PARAM_INT);
    echo html_writer::div($t('oq_nav_davomat') . ($term ? ' · ' . s($term->name) : ''), 'tzp-h1');
    echo html_writer::div($t('oq_att_sub'), 'tzp-sub');
    $fanlar = $term ? student_view::grades($uid, $term->startdate, $term->enddate) : [];

    $tot = ['jami' => 0, 'absent' => 0, 'excused' => 0, 'late' => 0];
    foreach ($fanlar as $v) {
        foreach ($tot as $k => $_) {
            $tot[$k] += (int) $v['davomat'][$k];
        }
    }
    $pct = $tot['jami']
        ? round(($tot['jami'] - $tot['absent'] - $tot['excused']) / $tot['jami'] * 100) : null;

    // 4 plita: umumiy % · kelmagan · kechikkan · sababli.
    $tile = fn($n, $lab, $cls = '') => html_writer::div(
        html_writer::tag('span', (string) $n, ['class' => 'tz-stat-num'])
        . html_writer::tag('span', $lab, ['class' => 'tz-stat-lab']), 'tz-stat ' . $cls);
    echo html_writer::div(
        $tile($pct !== null ? $pct . '%' : '—', $t('oq_att_overall'),
            $pct !== null && $pct >= 90 ? 'tz-stat-ok' : ($pct !== null && $pct < 80 ? 'tz-stat-warn' : ''))
        . $tile($tot['absent'], $t('oq_att_missed'), $tot['absent'] ? 'tz-stat-warn' : '')
        . $tile($tot['late'], $t('att_late'))
        . $tile($tot['excused'], $t('att_excused')),
        'tz-statgrid');

    // Holat pill ma'lumoti.
    $attinfo = [
        'present' => [$t('att_present'), 'tz-pill-g'],
        'absent' => [$t('att_absent'), 'tz-pill-r'],
        'late' => [$t('att_late'), 'tz-pill-a'],
        'excused' => [$t('att_excused'), 'tz-pill'],
    ];

    echo html_writer::start_div('tzp-cols');

    // CHAP: oxirgi yozuvlar.
    echo html_writer::start_div('tz-oqp-left');
    echo html_writer::start_div('tzp-card');
    echo html_writer::div($t('oq_att_recent'), 'tzp-h3');
    $recent = $term
        ? student_view::davomat_recent($uid, $term->startdate, $term->enddate, $all ? 500 : 15) : [];
    if (!$recent) {
        echo html_writer::div($t('mg_nogrades'), 'tzp-sub');
    } else {
        $rows = '';
        foreach ($recent as $r) {
            [$lab, $cls] = $attinfo[$r->attendance] ?? [$r->attendance, ''];
            $rows .= html_writer::tag('tr',
                html_writer::tag('td', s(userdate(strtotime($r->lessondate), '%d-%b, %a')))
                . html_writer::tag('td', (string) (int) $r->lessonno)
                . html_writer::tag('td', format_string($r->coursename))
                . html_writer::tag('td', html_writer::tag('span', $lab, ['class' => 'tz-pill ' . $cls])));
        }
        echo html_writer::div(html_writer::tag('table',
            html_writer::tag('thead', html_writer::tag('tr',
                html_writer::tag('th', $t('mg_date'))
                . html_writer::tag('th', $t('oq_para'))
                . html_writer::tag('th', $t('subject'))
                . html_writer::tag('th', $t('oq_att_holat'))))
            . html_writer::tag('tbody', $rows),
            ['class' => 'tz-dir-table']), 'tz-scroll');
        echo html_writer::div(html_writer::link(
            new moodle_url('/local/targetzenit/oquvchi_portal.php',
                ['view' => 'davomat'] + ($all ? [] : ['all' => 1])),
            ($all ? $t('oq_att_showless') : $t('oq_att_showall')) . ' →'), 'tzp-sub');
    }
    echo html_writer::end_div();
    echo html_writer::end_div();   // left

    // O'NG: oy bo'yicha + fan bo'yicha % + eslatma.
    echo html_writer::start_div('tz-oqp-right');

    // Oy bo'yicha davomat (progress-bar).
    $oylar = $term ? student_view::davomat_oylar($uid, $term->startdate, $term->enddate) : [];
    if ($oylar) {
        echo html_writer::start_div('tzp-card');
        echo html_writer::div($t('oq_att_bymonth'), 'tzp-h3');
        foreach ($oylar as $oy => $foiz) {
            echo html_writer::div(
                html_writer::tag('span', s(userdate(strtotime($oy . '-01'), '%B')))
                . html_writer::tag('b', $foiz . '%'), 'tz-kv');
            echo html_writer::div(html_writer::div('', 'tz-bar-ichi',
                ['style' => 'width:' . max(2, (int) $foiz) . '%']), 'tz-bar');
        }
        echo html_writer::end_div();
    }

    echo html_writer::start_div('tzp-card');
    echo html_writer::div($t('oq_att_bysubject'), 'tzp-h3');
    if (!$fanlar) {
        echo html_writer::div($t('mg_nogrades'), 'tzp-sub');
    } else {
        foreach ($fanlar as $v) {
            $d = $v['davomat'];
            $sp = $d['jami']
                ? round(($d['jami'] - $d['absent'] - $d['excused']) / $d['jami'] * 100) : 100;
            echo html_writer::div(
                html_writer::tag('span', format_string($v['course']->fullname ?? ''))
                . html_writer::tag('b', $sp < 90
                    ? html_writer::tag('span', $sp . '%', ['class' => 'tz-pill tz-pill-a'])
                    : $sp . '%'), 'tz-kv');
        }
    }
    echo html_writer::end_div();

    // --- TURNIKET KIRDI-CHIQDI — oxirgi 10 kun TO'LIQ (2026-12-10,
    // ota-ona talabi: «qachon kirdi, qachon chiqdi — hammasi ko'rinsin»).
    // Ota-ona davomatni ochganda turniketni ham shu yerda kutadi; to'liq
    // oylik tarix esa kirdi_chiqdi.php da (havola pastda).
    if (turniket::has_any($uid)) {
        $tzobj = \core_date::get_user_timezone_object($USER);
        $hoz = new DateTime('now', $tzobj);
        $kcrows = turniket::oy_rows($uid, (int) $hoz->format('Y'),
            (int) $hoz->format('n'), $USER);
        // Oy boshi bo'lsa 10 kun to'lmaydi — oldingi oy ham olinadi.
        $oldoy = (clone $hoz)->modify('first day of previous month');
        $kcrows = array_merge(turniket::oy_rows($uid, (int) $oldoy->format('Y'),
            (int) $oldoy->format('n'), $USER), $kcrows);
        $kckunlar = [];
        foreach ($kcrows as $r) {
            $k = (new DateTime('@' . $r->vaqt))->setTimezone($tzobj)->format('Y-m-d');
            $kckunlar[$k][] = $r;
        }
        krsort($kckunlar);
        $kckunlar = array_slice($kckunlar, 0, 10, true);

        echo html_writer::start_div('tzp-card');
        echo html_writer::div($t('oq_kc_card10'), 'tzp-h3');
        if (!$kckunlar) {
            echo html_writer::div($t('oq_kc_none'), 'tzp-sub');
        }
        foreach ($kckunlar as $sana => $evs) {
            $chips = '';
            foreach ($evs as $r) {
                $belgi = $r->yonalish === 'kirdi' ? '↓ '
                    : ($r->yonalish === 'chiqdi' ? '↑ ' : '· ');
                $chips .= html_writer::tag('span',
                    $belgi . userdate((int) $r->vaqt, '%H:%M'),
                    ['class' => 'tz-kcmini-chip'
                        . ($r->yonalish === 'kirdi' ? ' tz-kirdi'
                            : ($r->yonalish === 'chiqdi' ? ' tz-chiqdi' : '')),
                     'title' => s((string) $r->terminal)]);
            }
            echo html_writer::div(
                html_writer::div(userdate(strtotime($sana), '%d-%b, %a'), 'tz-kc10-sana')
                . html_writer::div($chips, 'tz-kcmini'), 'tz-kc10-kun');
        }
        echo html_writer::div(html_writer::link(
            new moodle_url('/local/targetzenit/kirdi_chiqdi.php',
                $otami ? ['userid' => $uid] : []),
            $t('oq_kc_all') . ' →'), 'tzp-sub');
        echo html_writer::end_div();
    }

    echo html_writer::div($t('oq_att_note'), 'tzp-note');
    echo html_writer::end_div();   // right

    echo html_writer::end_div();   // cols
    break;

// ================================================================= VAZIFALAR
case 'vaz':
    $sana = optional_param('sana', '', PARAM_TEXT);
    echo html_writer::div($t('oq_vaz_h1'), 'tzp-h1');
    echo html_writer::div($t('oq_vaz_sub'), 'tzp-sub');

    // Sana filtri (GET) — tanlangan kun uy vazifalari, yoki yaqin 2 hafta.
    echo html_writer::start_tag('form', ['method' => 'get', 'class' => 'tz-mur-filtr',
        'style' => 'margin-bottom:12px']);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'view', 'value' => 'vaz']);
    echo html_writer::tag('label', $t('oq_pick_date') . ': ');
    echo html_writer::empty_tag('input', ['type' => 'date', 'name' => 'sana', 'value' => $sana]);
    echo html_writer::tag('button', $t('mur_apply'), ['type' => 'submit', 'class' => 'tzp-btn']);
    if ($sana !== '') {
        echo html_writer::link(new moodle_url('/local/targetzenit/oquvchi_portal.php',
            ['view' => 'vaz']), $t('oq_show_all'), ['class' => 'tzp-btn']);
    }
    echo html_writer::end_tag('form');

    $vaz = ($sana !== '')
        ? student_view::homework_on($uid, $year, $sana)
        : student_view::homework($uid, $year, 14);
    if (!$vaz) {
        echo html_writer::div($t('mg_nohomework'), 'tz-dir-none');
        break;
    }
    $bugun = date('Y-m-d');
    $erta = date('Y-m-d', strtotime('+1 day'));
    foreach ($vaz as $h) {
        // Holat: baholangan (yashil) · bajardi (yashil) · qisman (sariq) ·
        // bajarmadi (qizil) · tekshirilmagan (sariq, muddat belgisi bilan).
        $meta = $t('oq_vaz_given') . ': ' . userdate(strtotime($h->lessondate), '%d-%B');
        if ($h->hwgrade !== null && (int) $h->hwgrade > 0) {
            $rang = '#15803d';
            $badge = html_writer::tag('span', $t('oq_vaz_grade') . ': ' . $h->hwgrade,
                ['class' => 'tz-pill tz-pill-g']);
            if (trim((string) $h->comment) !== '') {
                $meta .= ' · ' . s($h->comment);
            }
        } else if ($h->hwstatus === 'bajardi') {
            $rang = '#15803d';
            $badge = html_writer::tag('span', $t('hw_bajardi'), ['class' => 'tz-pill tz-pill-g']);
        } else if ($h->hwstatus === 'qisman') {
            $rang = '#b45309';
            $badge = html_writer::tag('span', $t('hw_qisman'), ['class' => 'tz-pill tz-pill-a']);
        } else if ($h->hwstatus === 'bajarmadi') {
            $rang = '#b91c1c';
            $badge = html_writer::tag('span', $t('hw_bajarmadi'), ['class' => 'tz-pill tz-pill-r']);
        } else {
            $rang = '#b45309';
            $due = $h->lessondate === $bugun ? $t('oq_due_today')
                : ($h->lessondate === $erta ? $t('oq_due_tomorrow') : '');
            $badge = $due !== ''
                ? html_writer::tag('span', \core_text::strtoupper($due),
                    ['class' => 'tz-pill tz-pill-a']) : '';
            $meta .= ' · ' . html_writer::tag('b', $t('oq_vaz_pending'),
                ['style' => 'color:#b45309']);
        }
        $card = html_writer::div(
            html_writer::tag('b', format_string($h->coursename)) . ' ' . $badge, 'tzp-h3')
            . html_writer::div(format_text((string) $h->homework, FORMAT_PLAIN), 'tz-dl-topic')
            . html_writer::div($meta, 'tzp-sub');
        if (!$otami && !empty($h->assigncmid) && $h->hwgrade === null) {
            // Topshirish endi PORTAL ICHIDA — darsim sahifasidagi yuklash
            // bloki (standart assign sahifasiga chiqib ketilmaydi).
            $card .= html_writer::link(new moodle_url('/local/targetzenit/darsim.php',
                ['course' => (int) $h->courseid, 'date' => $h->lessondate,
                 'lessonno' => (int) $h->lessonno]), $t('oq_vaz_submit'),
                ['class' => 'tzp-btn tzp-btn-pri', 'style' => 'margin-top:6px']);
        }
        echo html_writer::div($card, 'tzp-card', ['style' => 'border-left:4px solid ' . $rang]);
    }
    break;

// ============================================================ DARS JADVALI
case 'jadval':
    echo html_writer::div($t('oq_jadval_h1'), 'tzp-h1');
    $yangimi = \local_targetzenit\output\yangi::yoqilgan($view);
    echo html_writer::div($t($yangimi ? 'yd_j_izoh' : 'oq_jadval_sub2'), 'tzp-sub');
    // Joriy hafta (Du–Sh) — _slot dan. ISO kun (1=Du..7=Ya) bo'yicha aniq
    // hisoblanadi; «monday this week» matn tahlili ishonchsiz (GNU tuzog'i).
    // Yangi dizaynda hafta sana filtri bilan tanlanadi (?sana=).
    $tanlangan = $yangimi ? \local_targetzenit\output\yangi::tanlangan_kun($terms) : date('Y-m-d');
    $dow = (int) date('N', strtotime($tanlangan));
    $monday = date('Y-m-d', strtotime($tanlangan . ' -' . ($dow - 1) . ' days'));
    $saturday = date('Y-m-d', strtotime($monday . ' +5 days'));
    $hafta = student_view::hafta($uid, $year, $monday, $saturday);

    // DETENTION — jadvalning pastki satri. Kun bo'yicha guruhlanadi:
    // detention darsga bog'lanmagan (dars raqami yo'q), shuning uchun setkada
    // alohida «Detention» qatori bo'lib turadi. try/catch: jadval hali
    // yaratilmagan saytda sahifa yiqilmasin.
    try {
        $detentionlar = detention::oquvchi($uid, $monday, $saturday);
    } catch (\Throwable $e) {
        $detentionlar = [];
    }
    $detkun = [];
    foreach ($detentionlar as $c) {
        $detkun[(int) date('N', strtotime((string) $c->sana))][] = $c;
    }
    $detsatr = function (array $list): string {
        $out = '';
        foreach ($list as $c) {
            $out .= html_writer::div(
                html_writer::tag('span', s((string) $c->boshvaqt),
                    ['class' => 'tz-det-chip'])
                . ' ' . ($c->clubname ? s((string) $c->clubname)
                    : detention::sabab_label((string) $c->sabab))
                . ($c->xona ? ' · ' . s((string) $c->xona) : ''),
                'tz-dl-topic',
                ['title' => trim(detention::sabab_label((string) $c->sabab) . ' · '
                    . ($c->coursename ? format_string($c->coursename) : '')
                    . ' ' . (string) $c->izoh)]);
        }
        return $out;
    };

    // YANGI DIZAYN: hafta setkasi doim to'liq (Du–Ju), dam kunlarida sababi yoziladi.
    if ($yangimi) {
        echo \local_targetzenit\output\yangi::hafta_filtri($tanlangan, $monday, $terms);
        echo \local_targetzenit\output\yangi::jadval($uid, $year, $monday, $hafta, $detkun, $detsatr, $tanlangan);
        break;
    }

    if (!$hafta) {
        echo html_writer::div($t('oq_no_jadval'), 'tz-dir-none');
        if ($detentionlar) {
            echo html_writer::start_div('tzp-card');
            echo html_writer::div($t('det_card'), 'tzp-h3');
            foreach ($detentionlar as $c) {
                echo html_writer::div(
                    userdate(strtotime((string) $c->sana), '%d-%B') . ' · '
                    . s((string) $c->boshvaqt) . ' · '
                    . detention::sabab_label((string) $c->sabab), 'tz-kv');
            }
            echo html_writer::end_div();
        }
        break;
    }
    $bugundno = (int) date('N');
    $grid = []; $days = []; $times = [];
    foreach ($hafta as $sl) {
        $l = (int) $sl->lessonno; $d = (int) $sl->dayno;
        $grid[$l][$d][] = $sl;
        $days[$d] = timetable::kun_nomi($d);
        if (empty($times[$l]) && $sl->starttime) {
            $times[$l] = $sl->starttime;
        }
    }
    ksort($days); ksort($grid);

    // ----- DESKTOP: hafta setkasi (avvalgidek).
    echo html_writer::start_div('tz-oqp-deskjadval');
    $bug = fn($d) => $d === $bugundno ? ['style' => 'background:var(--tzp-brand-bg,#e6f2ef)'] : [];
    $head = html_writer::tag('th', $t('oq_time'));
    foreach ($days as $d => $dn) {
        $head .= html_writer::tag('th', s($dn), $bug($d));
    }
    $body = '';
    foreach ($grid as $l => $perday) {
        $tr = html_writer::tag('td',
            html_writer::tag('b', !empty($times[$l]) ? s($times[$l]) : (string) $l)
            . html_writer::tag('small', ' ' . $t('oq_para') . ' ' . $l));
        foreach ($days as $d => $dn) {
            $cell = '';
            foreach ($perday[$d] ?? [] as $sl) {
                $cell .= html_writer::div(
                    html_writer::link(new moodle_url('/local/targetzenit/darsim.php',
                        ['course' => (int) $sl->courseid, 'date' => $sl->lessondate,
                         'lessonno' => $l]), format_string($sl->subjectname))
                    . ($sl->room ? html_writer::tag('small', ' · ' . s($sl->room)) : ''),
                    'tz-dl-topic');
            }
            $tr .= html_writer::tag('td', $cell !== '' ? $cell : '·', $bug($d));
        }
        $body .= html_writer::tag('tr', $tr);
    }
    // --- «Detention» qatori (faqat shu haftada qoldirilgan bo'lsa).
    if ($detkun) {
        $tr = html_writer::tag('td',
            html_writer::tag('b', $t('det_label'))
            . html_writer::tag('small', ' ' . $t('det_kechki')));
        foreach ($days as $d => $dn) {
            $tr .= html_writer::tag('td',
                isset($detkun[$d]) ? $detsatr($detkun[$d]) : '·', $bug($d));
        }
        $body .= html_writer::tag('tr', $tr, ['class' => 'tz-det-row']);
    }
    echo html_writer::div(html_writer::tag('table',
        html_writer::tag('thead', html_writer::tag('tr', $head))
        . html_writer::tag('tbody', $body),
        ['class' => 'tz-dir-table']), 'tz-dir-tablewrap');
    echo html_writer::end_div();   // deskjadval

    // ----- TELEFON: kun-chiplari + bir kun lentasi (js/mobil.js almashtiradi).
    // Hafta setkasi telefonga sig'maydi; sahifa emas, KUN tanlanadi.
    // Standart kun = bugun; bugun jadvalda yo'q bo'lsa (yakshanba) — birinchi kun.
    $faolkun = isset($days[$bugundno]) ? $bugundno : (int) array_key_first($days);
    echo html_writer::start_div('tz-oqp-mobjadval');
    echo html_writer::start_div('tz-jkunlar');
    foreach ($days as $d => $dn) {
        $sana = date('d.m', strtotime($monday . ' +' . ($d - 1) . ' days'));
        echo html_writer::tag('button',
            s($dn) . html_writer::tag('small', $sana),
            ['type' => 'button', 'data-tzkun' => $d,
             'class' => 'tz-jkun-chip' . ($d === $faolkun ? ' tz-on' : '')]);
    }
    echo html_writer::end_div();
    foreach ($days as $d => $dn) {
        $panel = ['data-tzkunbody' => $d];
        if ($d !== $faolkun) {
            $panel['hidden'] = 'hidden';
        }
        echo html_writer::start_div('', $panel);
        $bormi = false;
        foreach ($grid as $l => $perday) {
            foreach ($perday[$d] ?? [] as $sl) {
                $bormi = true;
                echo html_writer::div(
                    html_writer::div(
                        html_writer::tag('b', !empty($times[$l]) ? s($times[$l]) : (string) $l)
                        . html_writer::tag('small', $t('oq_para') . ' ' . $l), 'tzp-time')
                    . html_writer::div(
                        html_writer::link(new moodle_url('/local/targetzenit/darsim.php',
                            ['course' => (int) $sl->courseid, 'date' => $sl->lessondate,
                             'lessonno' => $l]),
                            html_writer::tag('b', format_string($sl->subjectname)))
                        . ($sl->room ? ' · ' . html_writer::tag('span', s($sl->room),
                            ['class' => 'tzp-sub']) : ''), 'tzp-what'),
                    'tzp-lesson' . ($d === $bugundno ? '' : ' tzp-past'));
            }
        }
        foreach ($detkun[$d] ?? [] as $c) {
            $bormi = true;
            echo html_writer::div(
                html_writer::div(
                    html_writer::tag('b', s((string) $c->boshvaqt))
                    . html_writer::tag('small', $t('det_kechki')), 'tzp-time')
                . html_writer::div(
                    html_writer::tag('b', $t('det_label')
                        . ($c->clubname ? ' · ' . s((string) $c->clubname) : ''))
                    . ($c->xona ? ' · ' . html_writer::tag('span', s((string) $c->xona),
                        ['class' => 'tzp-sub']) : '')
                    . html_writer::div(detention::sabab_label((string) $c->sabab)
                        . ($c->izoh ? ' — ' . s((string) $c->izoh) : ''),
                        'tz-dl-topic'),
                    'tzp-what'),
                'tzp-lesson tzp-det');
        }
        if (!$bormi) {
            echo html_writer::div($t('oq_no_lessons'), 'tzp-sub');
        }
        echo html_writer::end_div();
    }
    echo html_writer::end_div();   // mobjadval
    break;

// ============================================================= IMTIHONLARIM
case 'imt':
    echo html_writer::div($t('oq_nav_imt'), 'tzp-h1');
    echo html_writer::div($t('oq_imt_sub2'), 'tzp-sub');

    // INGLIZ TILI (Excel) IMTIHONLARI — IELTS-uslub pleyer. Nizomga
    // bog'lanmagan bo'lsa ham ko'rinsin deb alohida blok: faol/yaqin oynali
    // imtihonlar «Imtihonga kirish» tugmasi bilan (faqat o'quvchining o'ziga).
    $enexamlar = \local_targetzenit\imtihon_en::oquvchi_royxat($uid);
    if ($enexamlar) {
        echo html_writer::start_div('tzp-card');
        echo html_writer::div('🇬🇧 English', 'tzp-h3');
        $now = time();
        foreach ($enexamlar as $ee) {
            $ochiqmi = (!$ee->timeopen || $now >= (int) $ee->timeopen)
                && (!$ee->timeclose || $now <= (int) $ee->timeclose);
            $btn = '';
            // Topshirgan bo'lsa — tugma o'rniga BALL (writing baholanmagan
            // bo'lsa «tekshirilmoqda»). To'g'ri javoblar ko'rsatilmaydi.
            $natija = \local_targetzenit\imtihon_en::oquvchi_ball((int) $ee->qid, $uid);
            if ($natija !== null) {
                // Ball SHKALADA (q.grade, masalan /30); foiz xom nisbatdan.
                $foiz = ($natija[0] !== null && (float) $ee->qmax > 0)
                    ? round($natija[0] / (float) $ee->qmax * 100) : null;
                $shkala = ((float) $ee->qmax > 0 && (float) $ee->qgrade > 0)
                    ? (float) $ee->qgrade / (float) $ee->qmax : 1.0;
                $btn = $natija[0] !== null
                    ? html_writer::tag('span',
                        $t('en_o_ball') . ': '
                        . format_float(round($natija[0] * $shkala, 1), 1, true, true)
                        . ' / ' . format_float((float) $ee->qgrade, 1, true, true)
                        . ($foiz !== null ? ' · ' . $foiz . '%' : ''),
                        ['class' => 'tz-pill tz-pill-a'])
                    : html_writer::tag('span', $t('en_o_tekshirilmoqda'),
                        ['class' => 'tz-pill']);
            } else if (!$otami && $ochiqmi) {
                $btn = html_writer::link(new moodle_url(
                    '/local/targetzenit/imtihon_en.php', ['cmid' => (int) $ee->cmid]),
                    $t('en_o_kirish'), ['class' => 'tzp-btn tzp-btn-pri']);
            }
            $vaqtlab = $ee->timeopen
                ? userdate((int) $ee->timeopen, '%d-%b · %H:%M') : '';
            echo html_writer::div(
                html_writer::div(html_writer::tag('b', $vaqtlab !== ''
                    ? userdate((int) $ee->timeopen, '%d-%b')
                    : '—'), 'tzp-time')
                . html_writer::div(
                    html_writer::tag('b', format_string($ee->qname))
                    . html_writer::div(format_string($ee->coursename)
                        . ($vaqtlab !== '' ? ' · ' . $vaqtlab : ''), 'tz-dl-topic'),
                    'tzp-what')
                . $btn,
                'tzp-lesson' . ($ochiqmi && !$otami ? ' tzp-now' : ''));
        }
        echo html_writer::end_div();
    }
    // Summativ imtihonlar (BSB/CHSB/LI — onlayn va qog'oz) — yil bo'yicha.
    $imtlar = exam::for_student($uid, $year, '');
    if (!$imtlar) {
        echo html_writer::div($t('oq_no_exams'), 'tz-dir-none');
        break;
    }
    $baho5 = fn($pct) => $pct >= 86 ? 5 : ($pct >= 66 ? 4 : ($pct >= 30 ? 3 : 2));
    $gcls = fn($b) => $b >= 4 ? 'ok' : ($b >= 3 ? 'mid' : 'low');
    $kelayotgan = []; $otgan = [];
    foreach ($imtlar as $e) {
        if ($e->score !== null) {
            $otgan[] = $e;
        } else {
            $kelayotgan[] = $e;
        }
    }
    usort($kelayotgan, fn($a, $b) => strcmp((string) $a->sana, (string) $b->sana));
    usort($otgan, fn($a, $b) => strcmp((string) $b->sana, (string) $a->sana));

    // ---- KELAYOTGAN
    echo html_writer::start_div('tzp-card');
    echo html_writer::div($t('oq_imt_upcoming'), 'tzp-h3');
    if (!$kelayotgan) {
        echo html_writer::div($t('oq_no_exams'), 'tzp-sub');
    }
    $today0 = strtotime('today');
    foreach ($kelayotgan as $e) {
        $kun = (int) floor((strtotime((string) $e->sana) - $today0) / 86400);
        if ($kun > 0) {
            $when = html_writer::tag('span', $t('oq_imt_left', $kun), ['class' => 'tz-pill tz-pill-a']);
        } else if ($kun === 0) {
            $when = html_writer::tag('span', \core_text::strtoupper($t('oq_imt_today2')),
                ['class' => 'tz-pill tz-pill-r']);
        } else {
            $when = html_writer::tag('span', $t('oq_imt_grading'), ['class' => 'tz-pill']);
        }
        $shakli = html_writer::tag('span',
            $e->shakli === 'qogoz' ? $t('oq_imt_paper') : $t('oq_imt_online'),
            ['class' => 'tz-pill']);

        // ONLAYN IMTIHON OCHIQ BO'LSA — «Topshirish» tugmasi (2026-12-10,
        // foydalanuvchi talabi). Sitting'ga quiz/assign biriktirilgan va u
        // o'quvchiga KO'RINADIGAN bo'lsagina (uservisible: o'qituvchi hali
        // yashirgan yoki muddati ochilmagan modulga tugma chiqmaydi).
        $ochiq = '';
        if (!$otami && $e->shakli !== 'qogoz' && !empty($e->quizcmid)) {
            try {
                $cmlar = get_fast_modinfo((int) $e->sittingcourseid, $uid)->cms;
                $cm = $cmlar[(int) $e->quizcmid] ?? null;
                if ($cm && $cm->uservisible) {
                    // Ingliz tili (Excel) imtihoni — IELTS pleyerga; yadro quiz
                    // sahifasi ichki parol bilan qulf, u yerdan kirib bo'lmaydi.
                    $enx = \local_targetzenit\imtihon_en::by_cmid((int) $e->quizcmid);
                    $url = ($enx && $enx->holat === 'tayyor')
                        ? new moodle_url('/local/targetzenit/imtihon_en.php',
                            ['cmid' => (int) $e->quizcmid])
                        : new moodle_url('/mod/' . $cm->modname . '/view.php',
                            ['id' => (int) $e->quizcmid]);
                    $ochiq = html_writer::link($url, $t('oq_imt_topshir'),
                        ['class' => 'tzp-btn tzp-btn-pri']);
                }
            } catch (\Throwable $ex) {
                $ochiq = '';   // kurs/modul o'chirilgan bo'lsa ro'yxat yiqilmasin
            }
        }

        echo html_writer::div(
            html_writer::div(
                html_writer::tag('b', userdate(strtotime((string) $e->sana), '%d-%b'))
                . html_writer::tag('small', $e->vaqt ? ' ' . s($e->vaqt) : ''), 'tzp-time')
            . html_writer::div(
                html_writer::tag('b', format_string($e->coursename) . ' · ' . s($e->turi))
                . ($e->name ? html_writer::div(format_string($e->name), 'tz-dl-topic') : ''), 'tzp-what')
            . html_writer::div($shakli . ' ' . $when, 'tzp-sub')
            . $ochiq,
            'tzp-lesson' . ($ochiq !== '' ? ' tzp-now' : ''));
    }
    echo html_writer::end_div();

    // ---- O'TGAN NATIJALAR
    if ($otgan) {
        $rows = '';
        foreach ($otgan as $e) {
            $max = max(1, (int) $e->maxscore);
            $pct = round($e->score / $max * 100);
            $b5 = $baho5($pct);
            $rows .= html_writer::tag('tr',
                html_writer::tag('td', html_writer::tag('b', s($e->turi))
                    . ($e->name ? ' ' . html_writer::tag('span', format_string($e->name), ['class' => 'tzp-sub']) : ''))
                . html_writer::tag('td', format_string($e->coursename))
                . html_writer::tag('td', s(userdate(strtotime((string) $e->sana), '%d-%b')))
                . html_writer::tag('td', round($e->score) . ' / ' . $max)
                . html_writer::tag('td', html_writer::tag('span', (string) $b5,
                    ['class' => 'tz-g tz-g-' . $gcls($b5)])));
        }
        echo html_writer::start_div('tzp-card');
        echo html_writer::div($t('oq_imt_past'), 'tzp-h3');
        echo html_writer::div(html_writer::tag('table',
            html_writer::tag('thead', html_writer::tag('tr',
                html_writer::tag('th', $t('oq_imt_col_exam'))
                . html_writer::tag('th', $t('subject'))
                . html_writer::tag('th', $t('mg_date'))
                . html_writer::tag('th', $t('oq_imt_ball'))
                . html_writer::tag('th', $t('oq_col_baho'))))
            . html_writer::tag('tbody', $rows),
            ['class' => 'tz-dir-table']), 'tz-scroll');
        echo html_writer::end_div();
    }
    break;

// ================================================================= E'LONLAR
case 'elon':
    echo html_writer::div($t('oq_nav_elon'), 'tzp-h1');
    $royxat = elon::for_student($uid);
    foreach ($royxat as $e) {        // ochilgani uchun — o'qildi
        elon::korildi((int) $e->id, $uid);
    }
    if (!$royxat) {
        echo html_writer::div($t('elonim_none'), 'tz-dir-none');
        break;
    }
    foreach ($royxat as $e) {
        if ($e->turi === 'majlis') {
            $teg = [$t('elon_turi_majlis'), 'tz-elon-tmajlis'];
        } else if ($e->scope === 'maktab') {
            $teg = [$t('elon_school_tag'), 'tz-elon-tmaktab'];
        } else {
            $teg = [$t('elon_group_tag'), 'tz-elon-tguruh'];
        }
        $muhim = ($e->turi === 'muhim')
            ? ' ' . html_writer::tag('span', $t('elon_turi_muhim'),
                ['class' => 'tz-elon-teg tz-elon-tmuhim']) : '';
        $majlis = ($e->turi === 'majlis' && $e->sana)
            ? html_writer::div('📅 ' . userdate(strtotime($e->sana), '%d-%B')
                . ($e->vaqt ? ' ' . s($e->vaqt) : '')
                . ($e->xona ? ' · ' . s($e->xona) : ''), 'tz-elon-majlis-info') : '';
        echo html_writer::div(
            html_writer::div(
                html_writer::tag('span', s($teg[0]), ['class' => 'tz-elon-teg ' . $teg[1]])
                . $muhim . ' ' . html_writer::tag('b', s($e->sarlavha))
                . html_writer::tag('span', '', ['style' => 'flex:1'])
                . html_writer::tag('span', userdate((int) $e->timecreated, '%d-%B %H:%M'),
                    ['class' => 'tzp-sub']), 'tz-elon-head')
            . ($e->matn ? html_writer::tag('p', s((string) $e->matn)) : '')
            . elon::biriktirmalar_html($e)
            . $majlis,
            'tz-elon-item tz-elon-item-student '
            . ($e->turi === 'majlis' ? 'tz-elon-majlis-card' : ''));
    }
    break;

// =============================== ICHKI TOPSHIRIQLAR (ishlarim — o'quvchi tomoni)
// Uy vazifasidan FARQLI: bu tashkiliy ish (hujjat, tadbir, ...) — tutor/
// o'qituvchi/rahbariyat yuklaydi, kartada "Bajardim" + fayl topshiriladi.
case 'ishlar':
    echo html_writer::div($t('ii_nav'), 'tzp-h1');
    $royxat = [];
    try {
        $royxat = \local_targetzenit\ish::menga($uid, '');
    } catch (\Throwable $e) {
        $royxat = [];   // jadval hali yaratilmagan bo'lsa (upgrade kutilmoqda)
    }
    if (!$royxat) {
        echo html_writer::div($t('ii_bosh'), 'tz-dir-none');
        break;
    }
    $ismlar = \local_targetzenit\ish::ismlar(
        array_map(fn($r) => (int) $r->beruvchiid, $royxat));
    foreach ($royxat as $ij) {
        $ochiqmi = in_array($ij->holat, ['yangi', 'korildi', 'jarayonda'], true);
        $kechikdi = $ochiqmi && (int) $ij->muddat < time();
        echo html_writer::link(
            new moodle_url('/local/targetzenit/ish.php',
                ['id' => $ij->ishid, 'ijro' => $ij->id]),
            html_writer::div(
                html_writer::tag('b', s($ij->sarlavha))
                . html_writer::tag('span', '', ['style' => 'flex:1'])
                . html_writer::tag('span',
                    $t(\local_targetzenit\ish::holat_kaliti($ij->holat)),
                    ['class' => 'tz-elon-teg '
                        . ($ij->holat === 'yopiq' ? 'tz-elon-tguruh'
                            : ($kechikdi ? 'tz-elon-tmuhim' : 'tz-elon-tmaktab'))]),
                'tz-elon-head')
            . html_writer::div($t('ii_kimdan') . ': '
                . s($ismlar[(int) $ij->beruvchiid] ?? '—') . ' · '
                . $t('ii_muddat') . ': '
                . \local_targetzenit\ish::sana((int) $ij->muddat), 'tzp-sub'),
            ['class' => 'tz-elon-item tz-elon-item-student',
             'style' => 'display:block;text-decoration:none;color:inherit']);
    }
    break;

// ================================================================= TO'LOVLAR
// Frappe qarzdorlik panelidagi RASMIY hisobotning o'zi (2026-12-10, talab):
// Frappe tayyor HTML + PDF yuboradi (push_tolov), bu yer faqat ko'rsatadi.
// Moodle'da hech narsa qayta hisoblanmaydi — manba bitta bo'lishi kerak.
case 'tolov':
    echo html_writer::div($t('oq_tolov_nav'), 'tzp-h1');
    $trow = \local_targetzenit\tolov::qator($uid);
    if (!$trow || trim((string) $trow->html) === '') {
        echo html_writer::div($t('oq_tolov_none'), 'tz-mur-ogoh');
        break;
    }
    $pdfbor = \local_targetzenit\tolov::pdf_fayl($uid) !== null;
    echo html_writer::start_div('tz-tolov-bar');
    if ($pdfbor) {
        echo html_writer::link(new moodle_url('/local/targetzenit/tolov_pdf.php',
            $otami ? ['userid' => $uid] : []),
            '⬇ ' . $t('oq_tolov_pdf'), ['class' => 'tzp-btn tzp-btn-pri']);
    }
    echo html_writer::tag('span',
        $t('oq_tolov_upd') . ': ' . userdate((int) $trow->timemodified, '%d-%B %H:%M'),
        ['class' => 'tzp-sub']);
    echo html_writer::end_div();
    // Mazmun ISHONCHLI manbadan: faqat Frappe Sync (push capability) yozadi,
    // ichidagi matnlar Frappe Jinja autoescape'idan o'tgan.
    echo html_writer::div($trow->html, 'tz-tolov-doc');
    break;

// ================================= OLIMPIADALAR (keyingi bosqich — alohida modul)
case 'olimp':
    echo html_writer::div($t('oq_nav_olimp'), 'tzp-h1');
    echo html_writer::div($t('oq_soon'), 'tz-mur-ogoh');
    break;
}

echo html_writer::end_div();   // .tz-oqp
maket::tugat();
