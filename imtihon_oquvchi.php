<?php
// O'QUVCHI KESIMI — koordinator (imtihonlarga mas'ul) ko'rinishi.
//
// Oqim (foydalanuvchi talabi, 2026-12-24): avval GURUH tanlanadi («English
// High»), keyin undagi O'QUVCHI — shunda uning BARCHA fanlardan olgan imtihon
// ballari bitta jadvalda chiqadi (ona tili 5 · english 4 · math 5...).
// Filtr: chorak (termname) va sana oralig'i (CHSB'lar dekabrda — dan/gacha).
// Jadval Excel'ga ham tushadi (imtihon_export::oquvchi_yukla).
//
// Manbalar: nizom natijalari (_exam_result — qog'oz + importlangan) VA Moodle
// moduli ballari (quiz/assign/ingliz tili) — dubl kesilgan holda
// (imtihon::oquvchi_natijalar).

require(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

use local_targetzenit\dashboard;
use local_targetzenit\exam;
use local_targetzenit\imtihon;
use local_targetzenit\imtihon_export;
use local_targetzenit\timetable;
use local_targetzenit\output\maket;

require_login();
$context = context_system::instance();
// Ko'rish ruxsati — butun maktab natijalari (koordinator; direktor/zamda ham bor).
require_capability('local/targetzenit:viewexamresults', $context);
$t = fn(string $k, $a = null) => get_string($k, 'local_targetzenit', $a);

$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/targetzenit/imtihon_oquvchi.php'));
$PAGE->set_pagelayout('embedded');
$PAGE->set_title($t('im_oq_nav'));
$PAGE->requires->css('/local/targetzenit/styles.css');

$yil = timetable::current_year();
$guruh = trim(optional_param('guruh', '', PARAM_RAW));
$oquvchiid = optional_param('oquvchi', 0, PARAM_INT);
$chorak = trim(optional_param('chorak', '', PARAM_RAW));
$dan = optional_param('dan', '', PARAM_RAW);
$gacha = optional_param('gacha', '', PARAM_RAW);
$sanami = fn(string $s) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $s) === 1;
$dan = $sanami($dan) ? $dan : '';
$gacha = $sanami($gacha) ? $gacha : '';

$guruhlar = $yil !== '' ? imtihon::guruhlar($yil) : [];
if ($guruh !== '' && !isset($guruhlar[$guruh])) {
    $guruh = '';
}
$oquvchilar = $guruh !== '' ? imtihon::guruh_oquvchilari($yil, $guruh) : [];
$oquvchi = ($oquvchiid && isset($oquvchilar[$oquvchiid]))
    ? $oquvchilar[$oquvchiid] : null;

// Chorak tanlovi — kalendar termlari (nomi exam.termname bilan bir xil).
$choraklar = [];
foreach ($yil !== '' ? timetable::terms($yil) : [] as $tr) {
    $choraklar[(string) $tr->name] = (string) $tr->name;
}
if ($chorak !== '' && !isset($choraklar[$chorak])) {
    $chorak = '';
}

$natijalar = [];
$fanlar = [];
if ($oquvchi) {
    $fanlar = exam::fanlar($yil);
    $natijalar = imtihon::oquvchi_natijalar((int) $oquvchi->id, $yil,
        ['chorak' => $chorak, 'dan' => $dan, 'gacha' => $gacha]);

    // EXCEL — sarlavhalardan oldin; ekrandagi jadvalning o'zi (filtr bilan).
    if (optional_param('export', 0, PARAM_INT) && confirm_sesskey()) {
        imtihon_export::oquvchi_yukla($oquvchi, $guruh, $natijalar, $fanlar);
    }
}

maket::boshla('imtoquvchi');
echo html_writer::start_div('tz-ishstoli-wrap');

echo html_writer::start_div('tz-im-head');
echo html_writer::div(
    html_writer::tag('div', '👤 ' . $t('im_oq_nav'), ['class' => 'tzp-h1'])
    . html_writer::tag('div', $t('im_oq_sub'), ['class' => 'tzp-sub']));
if ($oquvchi && $natijalar) {
    echo html_writer::div(html_writer::link(
        new moodle_url('/local/targetzenit/imtihon_oquvchi.php', array_filter([
            'guruh' => $guruh, 'oquvchi' => (int) $oquvchi->id,
            'chorak' => $chorak, 'dan' => $dan, 'gacha' => $gacha,
        ], fn($v) => $v !== '' && $v !== 0) + ['export' => 1, 'sesskey' => sesskey()]),
        '⬇ ' . $t('bh_excel'),
        ['class' => 'btn btn-outline-success btn-sm tz-nowrap']), 'tz-nowrap');
}
echo html_writer::end_div();

// --------------------------------------------------- TANLOV + FILTR FORMASI
$selattr = ['class' => 'form-control form-control-sm',
    'onchange' => 'this.form.submit()'];
$f = html_writer::start_tag('form', ['method' => 'get',
    'action' => $PAGE->url->out(false),
    'class' => 'tzp-card p-2 mb-3 d-flex flex-wrap align-items-center',
    'style' => 'gap:8px']);
// 1) Guruh — almashsa o'quvchi tanlovi tozalanadi (forma qayta yuboriladi).
$f .= html_writer::select(['' => $t('im_oq_guruhtanla')] + $guruhlar,
    'guruh', $guruh, false, $selattr);
// 2) O'quvchi.
$opts = ['' => $t('im_oq_tanla')];
foreach ($oquvchilar as $o) {
    $opts[(string) $o->id] = dashboard::ism($o->firstname, $o->lastname);
}
$f .= html_writer::select($opts, 'oquvchi', (string) ($oquvchi->id ?? ''),
    false, $selattr + ($guruh === '' ? ['disabled' => 'disabled'] : []));
// 3) Chorak.
$f .= html_writer::select(['' => $t('im_oq_chorak_all')] + $choraklar,
    'chorak', $chorak, false, $selattr);
// 4) Sana oralig'i (masalan CHSB — dekabr).
$f .= html_writer::empty_tag('input', ['type' => 'date', 'name' => 'dan',
    'value' => $dan, 'title' => $t('im_f_dan'),
    'class' => 'form-control form-control-sm', 'style' => 'max-width:160px']);
$f .= html_writer::tag('span', '—', ['class' => 'text-muted']);
$f .= html_writer::empty_tag('input', ['type' => 'date', 'name' => 'gacha',
    'value' => $gacha, 'title' => $t('im_f_gacha'),
    'class' => 'form-control form-control-sm', 'style' => 'max-width:160px']);
$f .= html_writer::tag('button', $t('im_f_show'),
    ['type' => 'submit', 'class' => 'btn btn-sm btn-primary']);
$f .= html_writer::end_tag('form');
echo $f;

// --------------------------------------------------- NATIJALAR
if (!$oquvchi) {
    echo html_writer::div($t('im_oq_boshla'), 'tzp-empty m-3');
} else {
    // O'quvchi kartochkasi.
    echo html_writer::div(
        html_writer::tag('b', s(dashboard::ism($oquvchi->firstname, $oquvchi->lastname)))
        . ' · ' . s($guruh)
        . ($oquvchi->idnumber !== '' ? ' · ' . s((string) $oquvchi->idnumber) : '')
        . ' · ' . $t('im_oq_soni', count($natijalar)),
        'tzp-card p-2 mb-2');

    if (!$natijalar) {
        echo html_writer::div($t('im_oq_empty'), 'tzp-empty m-3');
    } else {
        echo html_writer::start_div('tzp-card p-0 tz-scroll');
        echo html_writer::start_tag('table', ['class' => 'tz-im-table']);
        echo html_writer::start_tag('thead') . html_writer::start_tag('tr');
        foreach (['im_col_date', 'im_xls_fan', 'im_col_exam', 'im_xls_nizom',
                  'im_oq_chorak', 'im_xls_shakl', 'bh_score', 'im_col_max',
                  'bh_xls_percent', 'im_oq_baho5'] as $h) {
            echo html_writer::tag('th', $t($h));
        }
        echo html_writer::end_tag('tr') . html_writer::end_tag('thead');
        echo html_writer::start_tag('tbody');
        foreach ($natijalar as $r) {
            $hu = html_writer::tag('td',
                $r->sana ? userdate($r->sana, '%d.%m.%Y') : '—',
                ['class' => 'tz-nowrap']);
            $hu .= html_writer::tag('td',
                html_writer::tag('b', s((string) ($fanlar[$r->fankey] ?? $r->fankey))));
            $hu .= html_writer::tag('td', s($r->nom));
            $hu .= html_writer::tag('td', $r->turi !== ''
                ? html_writer::tag('span', s($r->turi),
                    ['class' => 'tz-extype tz-extype-nizom'])
                : '—');
            $hu .= html_writer::tag('td', s($r->chorak !== '' ? $r->chorak : '—'),
                ['class' => 'tz-nowrap']);
            $hu .= html_writer::tag('td', $t('im_shakl_' . $r->shakl),
                ['class' => 'tz-nowrap']);
            if ($r->ball !== null) {
                $hu .= html_writer::tag('td', html_writer::tag('b',
                    format_float($r->ball, 2, true, true)));
            } else {
                // Ball yo'q — sababi holatda (uzrli/ozod/uzrsiz...).
                $hu .= html_writer::tag('td', html_writer::tag('span',
                    $t('bh_holat_' . $r->holat), ['class' => 'text-muted']));
            }
            $hu .= html_writer::tag('td', format_float($r->max, 2, true, true));
            $hu .= html_writer::tag('td',
                $r->foiz !== null ? format_float($r->foiz, 1, true, true) . '%' : '—');
            $hu .= html_writer::tag('td', $r->baho5 !== null
                ? html_writer::tag('b', (string) $r->baho5) : '—');
            echo html_writer::tag('tr', $hu);
        }
        echo html_writer::end_tag('tbody') . html_writer::end_tag('table');
        echo html_writer::end_div();
    }
}

echo html_writer::end_div();   // tz-ishstoli-wrap
maket::tugat();
