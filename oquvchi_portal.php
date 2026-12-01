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

require_login();
$ctx = context_system::instance();
// Bu portal o'quvchining O'Z ma'lumotini ($USER) ko'rsatadi — xodim bo'lsa
// o'z ish portaliga yo'naltiramiz (bu sahifada ko'radigan narsasi yo'q).
if (!\local_targetzenit\output\maket::oquvchimi()) {
    redirect(new moodle_url('/local/targetzenit/bosh.php'));
}

$view = optional_param('view', 'bugun', PARAM_ALPHA);
$t = fn(string $k, $a = null) => get_string($k, 'local_targetzenit', $a);

$PAGE->set_context($ctx);
$PAGE->set_url(new moodle_url('/local/targetzenit/oquvchi_portal.php', ['view' => $view]));
$PAGE->set_pagelayout('embedded');
$PAGE->set_title($t('oq_portal'));
$PAGE->requires->css('/local/targetzenit/styles.css');

$year = timetable::current_year();
$uid = (int) $USER->id;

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

switch ($view) {

// ==================================================================== BUGUN
case 'bugun':
default:
    echo html_writer::div($t('oq_hi', s($USER->firstname)), 'tzp-h1');
    echo html_writer::div($t('oq_bugun_sub'), 'tzp-sub');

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
            $mavzu = (trim((string) $d->topic) !== '')
                ? html_writer::div(format_string($d->topic), 'tz-dl-topic') : '';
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
                . html_writer::link($darsurl($d), $t('oq_view'), ['class' => 'tzp-btn']),
                'tzp-lesson' . ($hozir ? ' tzp-now' : ''));
        }
    }
    echo html_writer::end_div();   // card
    echo html_writer::end_div();   // left

    // =================== O'NG USTUN: vazifa / baho / e'lon / o'zlashtirish
    echo html_writer::start_div('tz-oqp-right');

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
                html_writer::link($darsurl($d), format_string($d->subjectname))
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
    // Chorak tanlagich (chiplar).
    if ($terms) {
        $chips = '';
        foreach ($terms as $i => $tm) {
            $chips .= html_writer::link(
                new moodle_url('/local/targetzenit/oquvchi_portal.php',
                    ['view' => 'baho', 'term' => $i]),
                s($tm->name), ['class' => 'tz-dir-chip' . ($i === $termidx ? ' tz-on' : '')]);
        }
        echo html_writer::div($t('oq_term') . ': ' . $chips, 'tz-mur-filtr');
    }
    $term = $terms[$termidx] ?? null;
    $fanlar = $term ? student_view::grades($uid, $term->startdate, $term->enddate) : [];
    if (!$fanlar) {
        echo html_writer::div($t('mg_nogrades'), 'tz-dir-none');
        break;
    }
    $rows = '';
    foreach ($fanlar as $v) {
        $kataklar = '';
        foreach ($v['items'] as $it) {
            $kataklar .= $katak($it);
        }
        if ($kataklar === '') {
            $kataklar = html_writer::tag('span', $t('mg_nograde'), ['class' => 'tzp-sub']);
        }
        $d = $v['davomat'];
        $dav = ($d['absent'] || $d['excused'] || $d['late'])
            ? trim(($d['absent'] ? $t('mg_absent', $d['absent']) . ' ' : '')
                . ($d['excused'] ? $t('mg_excused', $d['excused']) . ' ' : '')
                . ($d['late'] ? $t('mg_late', $d['late']) : ''))
            : html_writer::tag('span', $t('mg_full'), ['class' => 'tz-c-ok']);
        $rows .= html_writer::tag('tr',
            html_writer::tag('td', html_writer::tag('b', format_string($v['course']->fullname ?? '')))
            . html_writer::tag('td', html_writer::div($kataklar, 'tz-baho-qator'))
            . html_writer::tag('td', $v['ortacha'] !== null
                ? html_writer::tag('b', $v['ortacha'], ['class' => 'tz-ortacha']) : '—')
            . html_writer::tag('td', $dav));
    }
    echo html_writer::div(html_writer::tag('table',
        html_writer::tag('thead', html_writer::tag('tr',
            html_writer::tag('th', $t('subject'))
            . html_writer::tag('th', $t('mg_grades'))
            . html_writer::tag('th', $t('average'))
            . html_writer::tag('th', $t('mg_attendance'))))
        . html_writer::tag('tbody', $rows),
        ['class' => 'tz-baholarim tz-dir-table']), 'tz-dir-tablewrap');
    echo html_writer::div($t('mg_hint'), 'tzp-sub');
    break;

// ================================================================== DAVOMAT
case 'davomat':
    echo html_writer::div($t('oq_nav_davomat'), 'tzp-h1');
    echo html_writer::div($t('oq_privacy'), 'tzp-sub');
    $termidx = $joriy_term();
    $term = $terms[$termidx] ?? null;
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
    $recent = $term ? student_view::davomat_recent($uid, $term->startdate, $term->enddate, 15) : [];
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
    }
    echo html_writer::end_div();
    echo html_writer::end_div();   // left

    // O'NG: fan bo'yicha % + eslatma.
    echo html_writer::start_div('tz-oqp-right');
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
    echo html_writer::div($t('oq_att_note'), 'tzp-note');
    echo html_writer::end_div();   // right

    echo html_writer::end_div();   // cols
    break;

// ================================================================= VAZIFALAR
case 'vaz':
    $sana = optional_param('sana', '', PARAM_TEXT);
    echo html_writer::div($t('oq_nav_vaz'), 'tzp-h1');
    echo html_writer::div($t('mg_homeworkhint'), 'tzp-sub');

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
    echo html_writer::start_div('tzp-card');
    foreach ($vaz as $h) {
        echo html_writer::div(
            html_writer::tag('b', userdate(strtotime($h->lessondate), '%d-%B') . ' · '
                . format_string($h->coursename))
            . html_writer::div(format_text((string) $h->homework, FORMAT_PLAIN), 'tz-mur-qisqa'),
            'tz-dlrow');
    }
    echo html_writer::end_div();
    break;

// ============================================================ DARS JADVALI
case 'jadval':
    echo html_writer::div($t('oq_jadval_h1'), 'tzp-h1');
    echo html_writer::div($t('oq_jadval_sub2'), 'tzp-sub');
    // Joriy hafta (Du–Sh) — _slot dan (haqiqiy jadval, o'zgarishlar bilan).
    $monday = date('Y-m-d', strtotime('monday this week'));
    $saturday = date('Y-m-d', strtotime('monday this week +5 days'));
    $hafta = student_view::hafta($uid, $year, $monday, $saturday);
    if (!$hafta) {
        echo html_writer::div($t('oq_no_jadval'), 'tz-dir-none');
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
    echo html_writer::div(html_writer::tag('table',
        html_writer::tag('thead', html_writer::tag('tr', $head))
        . html_writer::tag('tbody', $body),
        ['class' => 'tz-dir-table']), 'tz-dir-tablewrap');
    break;

// ============================================================= IMTIHONLARIM
case 'imt':
    echo html_writer::div($t('oq_nav_imt'), 'tzp-h1');
    echo html_writer::div($t('oq_imt_sub'), 'tzp-sub');
    $imt = student_view::exams($uid, $year);
    if (!$imt) {
        echo html_writer::div($t('oq_no_exams'), 'tz-dir-none');
        break;
    }
    $stpill = ['open' => ['oq_ex_open', 'tz-pill-a'],
        'done' => ['oq_ex_done', ''], 'graded' => ['oq_ex_graded', 'tz-pill-g']];
    $rows = '';
    foreach ($imt as $e) {
        [$slab, $scls] = $stpill[$e->status];
        $period = $e->close ? userdate($e->close, get_string('strftimedatetimeshort')) : '—';
        $ball = $e->grade !== null ? $e->grade . ' / ' . round($e->max) : '—';
        $rows .= html_writer::tag('tr',
            html_writer::tag('td', html_writer::tag('b', s($e->name))
                . html_writer::div(format_string($e->coursename), 'tz-dl-topic'))
            . html_writer::tag('td', html_writer::tag('span',
                $e->mod === 'quiz' ? $t('oq_ex_quiz') : $t('oq_ex_assign'),
                ['class' => 'tz-pill ' . ($e->mod === 'quiz' ? 'tz-pill-g' : '')]))
            . html_writer::tag('td', $period)
            . html_writer::tag('td', html_writer::tag('span', $t($slab),
                ['class' => 'tz-pill ' . $scls]))
            . html_writer::tag('td', $ball)
            . html_writer::tag('td', html_writer::link(new moodle_url($e->url),
                $t('oq_ex_go') . ' →', ['class' => 'tz-dir-chip'])));
    }
    echo html_writer::div(html_writer::tag('table',
        html_writer::tag('thead', html_writer::tag('tr',
            html_writer::tag('th', $t('mg_grades'))
            . html_writer::tag('th', $t('subject'))
            . html_writer::tag('th', $t('oq_ex_period'))
            . html_writer::tag('th', $t('mg_attendance'))
            . html_writer::tag('th', $t('oq_ex_grade'))
            . html_writer::tag('th', '')))
        . html_writer::tag('tbody', $rows),
        ['class' => 'tz-dir-table']), 'tz-dir-tablewrap');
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
            . $majlis,
            'tz-elon-item tz-elon-item-student '
            . ($e->turi === 'majlis' ? 'tz-elon-majlis-card' : ''));
    }
    break;

// ================================= OLIMPIADALAR (keyingi bosqich — alohida modul)
case 'olimp':
    echo html_writer::div($t('oq_nav_olimp'), 'tzp-h1');
    echo html_writer::div($t('oq_soon'), 'tz-mur-ogoh');
    break;
}

echo html_writer::end_div();   // .tz-oqp
maket::tugat();
