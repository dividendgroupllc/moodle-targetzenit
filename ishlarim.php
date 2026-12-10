<?php
// ISHLARIM — ichki CRM topshiriqlarining YAGONA INBOX'i (xodimlar uchun).
//
// Tablar: "Menga" (menga yuklanganlar, muddat bo'yicha, kechikkanlar tepada) /
// "Men berganlar" (ish darajasida, ijro xulosasi bilan) / "Nazorat"
// (zavuch+ — hammasi; tutor — o'z sinfi o'quvchilarining ishlari).
// O'quvchi bu sahifaga kirmaydi — uning ro'yxati portalda
// (oquvchi_portal.php?view=ishlar). ICHKI_CRM_TOPSHIRIQ_ARXITEKTURA.md.

require(__DIR__ . '/../../config.php');

use local_targetzenit\ish;
use local_targetzenit\output\shell;

require_login();
$context = context_system::instance();
$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/targetzenit/ishlarim.php'));

$men = (int) $USER->id;
if (ish::daraja($men) === ish::D_OQUVCHI) {
    redirect(new moodle_url('/local/targetzenit/oquvchi_portal.php', ['view' => 'ishlar']));
}

shell::setup($PAGE, get_string('ii_panel', 'local_targetzenit'));

$tab = optional_param('tab', 'menga', PARAM_ALPHA);
$holat = optional_param('holat', 'ochiq', PARAM_ALPHANUMEXT);

$nazorat_bor = ish::hammasi_mumkin($men) || ish::tutor_guruhlari($men);
if ($tab === 'nazorat' && !$nazorat_bor) {
    $tab = 'menga';
}

echo $OUTPUT->header();

$t = fn(string $k, $a = null) => get_string($k, 'local_targetzenit', $a);
$u = fn(array $p = []) => new moodle_url('/local/targetzenit/ishlarim.php', $p);

$yangi_tugma = html_writer::link(new moodle_url('/local/targetzenit/ish_yangi.php'),
    '+ ' . $t('ii_yangi'), ['class' => 'tz-mur-btn']);
shell::start_menu('ishlarim', $t('ii_panel'), $t('ii_panel_sub'), $yangi_tugma,
    shell::ish_menu());

echo html_writer::start_div('tz-mur tz-ish');

// ---- ko'rsatkich plitalari (murojaat plitalari naqshi)
global $DB;
$kech = count(ish::menga($men, 'kechikkan'));
$ochiqlar = $DB->count_records_select('local_targetzenit_ish_ijro',
    "ijrochiid = :u AND holat IN ('yangi','korildi','jarayonda')", ['u' => $men]);
$tasdiq = $DB->count_records_sql("
    SELECT COUNT(1) FROM {local_targetzenit_ish_ijro} ij
      JOIN {local_targetzenit_ish} i ON i.id = ij.ishid
     WHERE ij.holat = 'bajarildi'
       AND (ij.tasdiqlovchiid = :u1 OR (ij.tasdiqlovchiid = 0 AND i.beruvchiid = :u2))",
    ['u1' => $men, 'u2' => $men]);
$plita = fn(string $lab, $val, string $cls = '') => html_writer::div(
    html_writer::div($lab, 'tz-mur-lab') . html_writer::div($val, 'tz-mur-num'),
    'tz-mur-tile ' . $cls);
echo html_writer::div(
    $plita($t('ii_k_menga'), $ochiqlar)
    . $plita($t('ii_k_kechikkan'), $kech, $kech ? 'tz-mur-bad' : '')
    . $plita($t('ii_k_tasdiq'), $tasdiq, $tasdiq ? 'tz-mur-warn' : ''),
    'tz-mur-tiles');

// ---- tablar
$tablar = ['menga' => 'ii_tab_menga', 'bergan' => 'ii_tab_bergan'];
if ($nazorat_bor) {
    $tablar['nazorat'] = ish::hammasi_mumkin($men) ? 'ii_tab_hammasi' : 'ii_tab_sinfim';
}
$chip = '';
foreach ($tablar as $kod => $kalit) {
    $chip .= html_writer::link($u(['tab' => $kod, 'holat' => $holat]), $t($kalit),
        ['class' => 'tz-dir-tab' . ($tab === $kod ? ' tz-on' : '')]);
}
// Xavotir ishlari (early alert) — alohida sahifa, barcha xodimga ochiq.
$chip .= html_writer::link(new moodle_url('/local/targetzenit/xavotirlar.php'),
    $t('xv_panel'), ['class' => 'tz-dir-tab']);
if (ish::hammasi_mumkin($men)) {
    // Davriy majburiyatlar matritsasi — alohida rahbar sahifasi.
    $chip .= html_writer::link(new moodle_url('/local/targetzenit/majburiyatlar.php'),
        $t('maj_panel'), ['class' => 'tz-dir-tab']);
}
echo html_writer::div($chip, 'tz-dir-tabs');

// ---- holat filtri
$filtrlar = ['ochiq' => 'ii_f_ochiq', 'kechikkan' => 'ii_f_kechikkan',
             'bajarildi' => 'ii_f_bajarildi', 'yopiq' => 'ii_f_yopiq', '' => 'ii_f_hammasi'];
$chip = '';
foreach ($filtrlar as $kod => $kalit) {
    $chip .= html_writer::link($u(['tab' => $tab, 'holat' => $kod]), $t($kalit),
        ['class' => 'tz-dir-tab' . ($holat === $kod ? ' tz-on' : '')]);
}
echo html_writer::div($chip, 'tz-dir-tabs');

// ---- ro'yxat
if ($tab === 'bergan') {
    // Bergan tomonda holat ISH darajasida: ochiq (kamida bitta tugamagan
    // ijro bor) / yopiq / hammasi. Qolgan chiplar ochiq bilan teng.
    $rows = ish::bergan($men,
        in_array($holat, ['', 'yopiq'], true) ? $holat : 'ochiq');
    if (!$rows) {
        echo html_writer::div($t('ii_bosh'), 'tz-dir-none');
    }
    foreach ($rows as $i) {
        $muddat_otdi = (int) $i->ochiqlar > 0 && (int) $i->muddat < time();
        $pills = html_writer::tag('span',
            (int) $i->yopiqlar . '/' . (int) $i->jami . ' ' . $t('ii_yopildi_qisqa'),
            ['class' => 'tz-mur-pill' . ((int) $i->yopiqlar === (int) $i->jami ? ' tz-mur-p-ok' : '')]);
        if ((int) $i->kutayotgan) {
            $pills .= html_writer::tag('span', $t('ii_kutmoqda', (int) $i->kutayotgan),
                ['class' => 'tz-mur-pill tz-mur-p-warn']);
        }
        if ($muddat_otdi) {
            $pills .= html_writer::tag('span', $t('ii_f_kechikkan'),
                ['class' => 'tz-mur-pill tz-mur-p-bad']);
        }
        [$mb, $mcls] = ish::muddat_badge((int) $i->muddat, (int) $i->ochiqlar > 0);
        $foiz = (int) $i->jami ? round((int) $i->yopiqlar / (int) $i->jami * 100) : 0;
        echo html_writer::link(
            new moodle_url('/local/targetzenit/ish.php', ['id' => $i->id]),
            html_writer::div(
                html_writer::div(s($i->sarlavha), 'tz-mur-ism')
                . html_writer::tag('span', s($mb),
                    ['class' => 'tz-ish-muddat tz-ish-m-' . ($mcls ?: 'x')]),
                'tz-ish-qator-top')
            . html_writer::div(
                html_writer::tag('i', '', ['style' => 'width:' . $foiz . '%']),
                'tz-ish-progress')
            . html_writer::div(((int) $i->ommaviy
                    ? $t('ii_ommaviy', (int) $i->jami) . ' · ' : '')
                . (int) $i->yopiqlar . '/' . (int) $i->jami . ' '
                . $t('ii_yopildi_qisqa'), 'tz-dir-sub')
            . html_writer::div($pills, 'tz-mur-pills'),
            ['class' => 'tz-mur-blok tz-ish-qator'
                . ($muddat_otdi ? ' tz-mur-b-bad' : '')]);
    }
} else {
    $rows = $tab === 'nazorat' ? ish::nazorat($men, $holat) : ish::menga($men, $holat);
    if (!$rows) {
        echo html_writer::div($t('ii_bosh'), 'tz-dir-none');
    }
    $ismlar = ish::ismlar(array_merge(
        array_map(fn($r) => (int) $r->beruvchiid, $rows),
        array_map(fn($r) => (int) $r->ijrochiid, $rows)));
    foreach ($rows as $ij) {
        $ochiqmi = in_array($ij->holat, ['yangi', 'korildi', 'jarayonda'], true);
        $kechikdi = $ochiqmi && (int) $ij->muddat < time();
        $pills = html_writer::tag('span', $t(ish::holat_kaliti($ij->holat)),
            ['class' => 'tz-mur-pill'
                . ($ij->holat === 'yopiq' ? ' tz-mur-p-ok'
                    : ($ij->holat === 'bajarildi' ? ' tz-mur-p-warn' : ''))]);
        $pills .= html_writer::tag('span',
            $t($ij->rejim === 'sorov' ? 'ii_sorov' : ($ij->rejim === 'ozim' ? 'ii_ozim' : 'ii_buyruq')),
            ['class' => 'tz-mur-pill']);
        if ($kechikdi) {
            $pills .= html_writer::tag('span', $t('ii_f_kechikkan'),
                ['class' => 'tz-mur-pill tz-mur-p-bad']);
        }
        $kim = $tab === 'nazorat'
            ? $t('ii_kimga') . ': ' . s($ismlar[(int) $ij->ijrochiid] ?? '—')
                . ' · ' . $t('ii_kimdan') . ': ' . s($ismlar[(int) $ij->beruvchiid] ?? '—')
            : $t('ii_kimdan') . ': ' . s($ismlar[(int) $ij->beruvchiid] ?? '—');
        [$mb, $mcls] = ish::muddat_badge((int) $ij->muddat, $ochiqmi);
        $ism = $ismlar[(int) ($tab === 'nazorat' ? $ij->ijrochiid : $ij->beruvchiid)] ?? '—';
        $bosh = core_text::strtoupper(core_text::substr(trim($ism), 0, 1));
        echo html_writer::link(
            new moodle_url('/local/targetzenit/ish.php',
                ['id' => $ij->ishid, 'ijro' => $ij->id]),
            html_writer::tag('span', s($bosh), ['class' => 'tz-ish-ava'])
            . html_writer::div(
                html_writer::div(
                    html_writer::div(s($ij->sarlavha), 'tz-mur-ism')
                    . html_writer::tag('span', s($mb),
                        ['class' => 'tz-ish-muddat tz-ish-m-' . ($mcls ?: 'x')]),
                    'tz-ish-qator-top')
                . html_writer::div($kim, 'tz-dir-sub')
                . html_writer::div($pills, 'tz-mur-pills'),
                'tz-ish-qator-ichi')
            . html_writer::tag('span', '›', ['class' => 'tz-ish-strelka']),
            ['class' => 'tz-mur-blok tz-ish-qator tz-ish-qator-flex'
                . ($kechikdi ? ' tz-mur-b-bad'
                    : ($ij->holat === 'yangi' ? ' tz-mur-b-warn' : ''))]);
    }
}

echo html_writer::end_div();
shell::end();
echo $OUTPUT->footer();
