<?php
// ISHLARIM — ichki CRM inbox'i (tzc dizayn-tizimi, 2026-12-10 3-to'lqin).
//
// Ko'rinish foydalanuvchi ma'qullagan namunaning (artifact 8e51c3e5) birebir
// ko'chirmasi: KPI plitalar -> tab-chiplar (sanagichli) + Ro'yxat/Kanban
// almashgich + CTA -> qatorlar (avatar, insonlashtirilgan muddat, holat
// chizig'i) yoki 4 ustunli kanban. O'quvchi bu sahifaga kirmaydi (portal).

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
$v = optional_param('v', 'list', PARAM_ALPHA);   // list | board

$nazorat_bor = ish::hammasi_mumkin($men) || ish::tutor_guruhlari($men);
if ($tab === 'nazorat' && !$nazorat_bor) {
    $tab = 'menga';
}

echo $OUTPUT->header();

$t = fn(string $k, $a = null) => get_string($k, 'local_targetzenit', $a);
$u = fn(array $p = []) => new moodle_url('/local/targetzenit/ishlarim.php', $p);

shell::start_menu('ishlarim', $t('ii_panel'), $t('ii_panel_sub'), '', shell::ish_menu());

// Manrope — tzc dizayn-tizimining shrifti (faqat .tzc ichida qo'llanadi).
echo html_writer::empty_tag('link', ['rel' => 'stylesheet',
    'href' => 'https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700;800&display=swap']);
echo html_writer::start_div('tzc');

// ---------------------------------------------------------- KPI PLITALAR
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
$oyyopildi = $DB->count_records_select('local_targetzenit_ish_ijro',
    "ijrochiid = :u AND holat = 'yopiq' AND yopilganvaqti > :o",
    ['u' => $men, 'o' => time() - 30 * DAYSECS]);

$kpi = fn(string $lab, $num, string $cls = '') => html_writer::div(
    html_writer::div(s($lab), 'l') . html_writer::div((string) $num, 'n'),
    'tzc-kpi' . ($cls ? ' ' . $cls : ''));
echo html_writer::div(
    $kpi($t('ii_k_menga'), $ochiqlar)
    . $kpi($t('ii_k_kechikkan'), $kech, $kech ? 'bad' : '')
    . $kpi($t('ii_k_tasdiq'), $tasdiq, $tasdiq ? 'warn' : '')
    . $kpi($t('mur_k_closedmonth'), $oyyopildi, 'ok'),
    'tzc-kpis');

// ------------------------------------------------- TABLAR + KO'RINISH + CTA
$bergan_soni = count(ish::bergan($men, 'ochiq'));
$tablar = ['menga' => ['ii_tab_menga', $ochiqlar],
           'bergan' => ['ii_tab_bergan', $bergan_soni]];
if ($nazorat_bor) {
    $tablar['nazorat'] = [ish::hammasi_mumkin($men) ? 'ii_tab_hammasi' : 'ii_tab_sinfim', -1];
}
$chip = '';
foreach ($tablar as $kod => [$kalit, $soni]) {
    $chip .= html_writer::link($u(['tab' => $kod, 'holat' => $holat, 'v' => $v]),
        $t($kalit) . ($soni > 0
            ? ' ' . html_writer::tag('span', $soni, ['class' => 'n']) : ''),
        ['class' => 'tzc-chip' . ($tab === $kod ? ' on' : '')]);
}
$chip .= html_writer::tag('span', '', ['style' => 'flex:1']);
if ($tab !== 'bergan') {
    $chip .= html_writer::tag('span',
        html_writer::link($u(['tab' => $tab, 'holat' => $holat, 'v' => 'list']),
            '☰ ' . $t('ii_v_royxat'), ['class' => $v !== 'board' ? 'on' : ''])
        . html_writer::link($u(['tab' => $tab, 'holat' => $holat, 'v' => 'board']),
            '▦ ' . $t('ii_v_kanban'), ['class' => $v === 'board' ? 'on' : '']),
        ['class' => 'tzc-seg']);
}
$chip .= html_writer::link(new moodle_url('/local/targetzenit/ish_yangi.php'),
    '＋ ' . $t('ii_yangi'), ['class' => 'tzc-cta', 'style' => 'margin-left:0']);
echo html_writer::div($chip, 'tzc-bar');

// ---- holat filtri (kanbanda ustunlar o'zi holat — filtr yashirin)
if ($v !== 'board' || $tab === 'bergan') {
    $filtrlar = ['ochiq' => 'ii_f_ochiq', 'kechikkan' => 'ii_f_kechikkan',
                 'bajarildi' => 'ii_f_bajarildi', 'yopiq' => 'ii_f_yopiq',
                 '' => 'ii_f_hammasi'];
    $chip = '';
    foreach ($filtrlar as $kod => $kalit) {
        $chip .= html_writer::link($u(['tab' => $tab, 'holat' => $kod, 'v' => $v]),
            $t($kalit), ['class' => 'tzc-chip' . ($holat === $kod ? ' on' : '')]);
    }
    echo html_writer::div($chip, 'tzc-bar');
}

// Yordamchilar.
$ava = fn(string $ism, bool $kichik = false) => html_writer::tag('span',
    s(core_text::strtoupper(core_text::substr(trim($ism), 0, 1))),
    ['class' => 'tzc-ava' . ($kichik ? ' s' : ''), 'title' => s($ism)]);
$pill = fn(string $matn, string $tur) => html_writer::tag('span', s($matn),
    ['class' => 'tzc-pill tzc-p-' . $tur]);

// ================================================================ RO'YXATLAR
if ($tab === 'bergan') {
    // ---- MEN BERGANLAR: ish darajasida, bajarilish chizig'i bilan
    $rows = ish::bergan($men, in_array($holat, ['', 'yopiq'], true) ? $holat : 'ochiq');
    echo html_writer::start_div('tzc-list');
    if (!$rows) {
        echo html_writer::div($t('ii_bosh'), 'tzc-bosh');
    }
    foreach ($rows as $i) {
        $ochiqmi = (int) $i->ochiqlar + (int) $i->kutayotgan > 0;
        [$mb, $mcls] = ish::muddat_badge((int) $i->muddat, $ochiqmi);
        $muddat_otdi = $ochiqmi && (int) $i->muddat < time();
        $foiz = (int) $i->jami ? round((int) $i->yopiqlar / (int) $i->jami * 100) : 0;
        $ong = (int) $i->kutayotgan
            ? $pill($t('ii_kutmoqda', (int) $i->kutayotgan), 'warn')
            : $pill((int) $i->yopiqlar . '/' . (int) $i->jami . ' '
                . $t('ii_yopildi_qisqa'), $foiz === 100 ? 'ok' : 'x');
        echo html_writer::link(
            new moodle_url('/local/targetzenit/ish.php', ['id' => $i->id]),
            html_writer::tag('span',
                html_writer::tag('span', s($i->sarlavha) . ' '
                    . $pill($mb, $mcls ?: 'x'), ['class' => 't'])
                . html_writer::tag('span',
                    html_writer::tag('i', '', ['style' => 'width:' . $foiz . '%']),
                    ['class' => 'tzc-prog'])
                . html_writer::tag('span', ((int) $i->ommaviy
                        ? $t('ii_ommaviy', (int) $i->jami) . ' · ' : '')
                    . (int) $i->yopiqlar . '/' . (int) $i->jami . ' '
                    . $t('ii_yopildi_qisqa'), ['class' => 'm']),
                ['class' => 'ichi'])
            . $ong
            . html_writer::tag('span', '›', ['class' => 'strelka']),
            ['class' => 'tzc-row'
                . ($muddat_otdi ? ' s-bad' : ($foiz === 100 ? ' s-ok' : ''))]);
    }
    echo html_writer::end_div();

} else if ($v === 'board') {
    // ---- KANBAN: ustun = holat (Salesforce list-view Kanban naqshi)
    $rows = $tab === 'nazorat' ? ish::nazorat($men, '') : ish::menga($men, '');
    $ustunlar = [
        'yangi' => ['ii_h_yangi', []],
        'jarayonda' => ['ii_h_jarayonda', []],
        'bajarildi' => ['ii_h_bajarildi', []],
        'yopiq' => ['ii_f_yopiq', []],
    ];
    $chegara = time() - 30 * DAYSECS;
    foreach ($rows as $ij) {
        $k = in_array($ij->holat, ['yangi', 'korildi'], true) ? 'yangi'
            : (in_array($ij->holat, ['yopiq', 'rad', 'bekor'], true) ? 'yopiq' : $ij->holat);
        if ($k === 'yopiq' && (int) $ij->timemodified < $chegara) {
            continue;   // eski arxiv taxtani to'ldirmasin
        }
        $ustunlar[$k][1][] = $ij;
    }
    $ismlar = ish::ismlar(array_merge(
        array_map(fn($r) => (int) $r->beruvchiid, $rows),
        array_map(fn($r) => (int) $r->ijrochiid, $rows)));
    echo html_writer::start_div('tzc-board');
    foreach ($ustunlar as $kod => [$kalit, $qatorlar]) {
        $ichi = html_writer::tag('h3', $t($kalit)
            . html_writer::tag('span', count($qatorlar), ['class' => 'n']));
        foreach ($qatorlar as $ij) {
            $ochiqmi = in_array($ij->holat, ['yangi', 'korildi', 'jarayonda'], true);
            [$mb, $mcls] = ish::muddat_badge((int) $ij->muddat, $ochiqmi);
            $kim = $ismlar[(int) ($tab === 'nazorat' ? $ij->ijrochiid : $ij->beruvchiid)] ?? '—';
            $ichi .= html_writer::link(
                new moodle_url('/local/targetzenit/ish.php',
                    ['id' => $ij->ishid, 'ijro' => $ij->id]),
                html_writer::tag('span', s($ij->sarlavha), ['class' => 't'])
                . html_writer::tag('span', $ava($kim, true) . $pill($mb, $mcls ?: 'x'),
                    ['class' => 'alt']),
                ['class' => 'tzc-kard' . ($kod === 'yopiq' ? ' x' : '')]);
        }
        if (!$qatorlar) {
            $ichi .= html_writer::div($t('ii_bosh'), 'tzc-sub');
        }
        echo html_writer::div($ichi, 'tzc-col');
    }
    echo html_writer::end_div();

} else {
    // ---- MENGA / NAZORAT ro'yxati
    $rows = $tab === 'nazorat' ? ish::nazorat($men, $holat) : ish::menga($men, $holat);
    echo html_writer::start_div('tzc-list');
    if (!$rows) {
        echo html_writer::div($t('ii_bosh'), 'tzc-bosh');
    }
    $ismlar = ish::ismlar(array_merge(
        array_map(fn($r) => (int) $r->beruvchiid, $rows),
        array_map(fn($r) => (int) $r->ijrochiid, $rows)));
    foreach ($rows as $ij) {
        $ochiqmi = in_array($ij->holat, ['yangi', 'korildi', 'jarayonda'], true);
        $kechikdi = $ochiqmi && (int) $ij->muddat < time();
        [$mb, $mcls] = ish::muddat_badge((int) $ij->muddat, $ochiqmi);
        $kim = $ismlar[(int) ($tab === 'nazorat' ? $ij->ijrochiid : $ij->beruvchiid)] ?? '—';
        $meta = ($tab === 'nazorat'
                ? $t('ii_kimga') . ': ' . $kim . ' · ' . $t('ii_kimdan') . ': '
                    . ($ismlar[(int) $ij->beruvchiid] ?? '—')
                : $t('ii_kimdan') . ': ' . $kim)
            . ' · ' . $t($ij->rejim === 'sorov' ? 'ii_sorov'
                : ($ij->rejim === 'ozim' ? 'ii_ozim' : 'ii_buyruq'));
        if ($ij->holat === 'yopiq') {
            $holatpill = $pill($t('ii_h_yopiq'), 'ok');
        } else if ($ij->holat === 'bajarildi') {
            $holatpill = $pill($t('ii_h_bajarildi'), 'warn');
        } else if ($ij->holat === 'jarayonda') {
            $holatpill = $pill($t('ii_h_jarayonda'), 'info');
        } else {
            $holatpill = $pill($t(ish::holat_kaliti($ij->holat)), 'x');
        }
        echo html_writer::link(
            new moodle_url('/local/targetzenit/ish.php',
                ['id' => $ij->ishid, 'ijro' => $ij->id]),
            $ava($kim)
            . html_writer::tag('span',
                html_writer::tag('span', s($ij->sarlavha) . ' '
                    . $pill($mb, $mcls ?: 'x'), ['class' => 't'])
                . html_writer::tag('span', s($meta), ['class' => 'm']),
                ['class' => 'ichi'])
            . $holatpill
            . html_writer::tag('span', '›', ['class' => 'strelka']),
            ['class' => 'tzc-row'
                . ($kechikdi ? ' s-bad' : ($ij->holat === 'yangi' ? ' s-warn' : ''))]);
    }
    echo html_writer::end_div();
}

echo html_writer::end_div();   // .tzc
shell::end();
echo $OUTPUT->footer();
