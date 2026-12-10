<?php
// XAVOTIRLAR — ishlar ro'yxati (early alert dashbordi).
//
// Tablar: "Mening ishlarim" (mas'ul=men YOKI men yozgan xavotir ishlari) /
// "Sinfim" (tutor) / "Hammasi" (zavuch+ — xavf xaritasining sodda MVP'si,
// F1). Maxfiylar faqat huquqi borlarga ko'rinadi (klass filtrlaydi).

require(__DIR__ . '/../../config.php');

use local_targetzenit\ish;
use local_targetzenit\output\shell;
use local_targetzenit\xavotir;

require_login();
$context = context_system::instance();
$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/targetzenit/xavotirlar.php'));

$men = (int) $USER->id;
if (ish::daraja($men) === ish::D_OQUVCHI) {
    redirect(new moodle_url('/local/targetzenit/oquvchi_portal.php'));
}

$t = fn(string $k, $a = null) => get_string($k, 'local_targetzenit', $a);
$u = fn(array $p = []) => new moodle_url('/local/targetzenit/xavotirlar.php', $p);

$rejim = optional_param('rejim', 'mening', PARAM_ALPHA);
$holat = optional_param('holat', 'ochiq', PARAM_ALPHANUMEXT);
$hammasi = ish::hammasi_mumkin($men);
$tutor = (bool) ish::tutor_guruhlari($men);
if (($rejim === 'hammasi' && !$hammasi) || ($rejim === 'sinfim' && !$tutor)) {
    $rejim = 'mening';
}
$maqtovmi = $rejim === 'maqtov';

shell::setup($PAGE, $t('xv_panel'));
echo $OUTPUT->header();
shell::start_menu('ishlarim', $t('xv_panel'), $t('xv_panel_sub'),
    html_writer::link(new moodle_url('/local/targetzenit/xavotir_yoz.php'),
        '⚑ ' . $t('xv_yoz'), ['class' => 'tz-mur-btn']),
    shell::ish_menu());

echo html_writer::start_div('tz-mur tz-ish');

// ---- plitalar (rahbariyatga umumiy, qolganlarga shaxsiy raqam baribir foydali)
$st = xavotir::stats($men);
$plita = fn(string $lab, $val, string $cls = '') => html_writer::div(
    html_writer::div($lab, 'tz-mur-lab') . html_writer::div($val, 'tz-mur-num'),
    'tz-mur-tile ' . $cls);
echo html_writer::div(
    ($hammasi ? $plita($t('mur_k_open'), $st['ochiq']) : '')
    . ($hammasi ? $plita($t('ii_k_kechikkan'), $st['kechikkan'],
        $st['kechikkan'] ? 'tz-mur-bad' : '') : '')
    . $plita($t('mur_k_mine'), $st['menda'])
    . ($hammasi ? $plita($t('mur_k_closedmonth'), $st['oyyopildi'], 'tz-mur-ok') : ''),
    'tz-mur-tiles');

// ---- tablar + holat filtri
$tablar = ['mening' => 'xv_tab_mening'];
if ($tutor) {
    $tablar['sinfim'] = 'ii_tab_sinfim';
}
if ($hammasi) {
    $tablar['hammasi'] = 'ii_tab_hammasi';
}
$tablar['maqtov'] = 'xv_tab_maqtov';
$chip = '';
foreach ($tablar as $kod => $kalit) {
    $chip .= html_writer::link($u(['rejim' => $kod, 'holat' => $holat]), $t($kalit),
        ['class' => 'tz-dir-tab' . ($rejim === $kod ? ' tz-on' : '')]);
}
echo html_writer::div($chip, 'tz-dir-tabs');
$filtrlar = ['ochiq' => 'ii_f_ochiq', 'kechikkan' => 'ii_f_kechikkan',
             'yopiq' => 'ii_f_yopiq', '' => 'ii_f_hammasi'];
$chip = '';
foreach ($filtrlar as $kod => $kalit) {
    $chip .= html_writer::link($u(['rejim' => $rejim, 'holat' => $kod]), $t($kalit),
        ['class' => 'tz-dir-tab' . ($holat === $kod ? ' tz-on' : '')]);
}
echo html_writer::div($chip, 'tz-dir-tabs');

// ---- MAQTOVLAR tabi: alohida lenta (ish emas — faqat ijobiy qaydlar)
if ($maqtovmi) {
    $mrows = xavotir::maqtov_royxat($men);
    if (!$mrows) {
        echo html_writer::div($t('ii_bosh'), 'tz-dir-none');
    }
    $mnomlar = ish::ismlar(array_merge(
        array_map(fn($m) => (int) $m->muallifid, $mrows),
        array_map(fn($m) => (int) $m->studentuserid, $mrows)));
    foreach ($mrows as $m) {
        echo html_writer::link(
            new moodle_url('/local/targetzenit/oquvchi360.php',
                ['userid' => (int) $m->studentuserid]),
            html_writer::div('🏅 ' . s($mnomlar[(int) $m->studentuserid] ?? '—'),
                'tz-mur-ism')
            . html_writer::div(s(shorten_text((string) $m->matn, 180)), 'tz-mur-qisqa')
            . html_writer::div(s($mnomlar[(int) $m->muallifid] ?? '—') . ' · '
                . ish::sana((int) $m->timecreated), 'tz-dir-sub'),
            ['class' => 'tz-mur-blok tz-ish-qator']);
    }
    echo html_writer::end_div();
    shell::end();
    echo $OUTPUT->footer();
    exit;
}

// ---- ro'yxat
$rows = xavotir::royxat($men, $rejim, $holat);
if (!$rows) {
    echo html_writer::div($t('ii_bosh'), 'tz-dir-none');
}
$ismlar = ish::ismlar(array_merge(
    array_map(fn($c) => (int) $c->masuluserid, $rows),
    array_map(fn($c) => (int) $c->studentuserid, $rows)));
foreach ($rows as $c) {
    $yopiq = $c->holat === 'yopiq';
    $kechikdi = !$yopiq && (int) $c->muddat < time();
    $pills = html_writer::tag('span', $t('xv_h_' . $c->holat),
        ['class' => 'tz-mur-pill' . ($yopiq ? ' tz-mur-p-ok' : '')]);
    $pills .= html_writer::tag('span', s($c->kategoriya), ['class' => 'tz-mur-pill']);
    if ((int) $c->maxfiy) {
        $pills .= html_writer::tag('span', '🔒', ['class' => 'tz-mur-pill tz-mur-p-warn']);
    }
    if ($c->daraja === 'yuqori' && !$yopiq) {
        $pills .= html_writer::tag('span', $t('xv_d_yuqori'),
            ['class' => 'tz-mur-pill tz-mur-p-bad']);
    }
    if ($kechikdi) {
        $pills .= html_writer::tag('span', $t('ii_f_kechikkan'),
            ['class' => 'tz-mur-pill tz-mur-p-bad']);
    }
    $pills .= html_writer::tag('span',
        s($ismlar[(int) $c->masuluserid] ?? '—'), ['class' => 'tz-mur-pill']);
    echo html_writer::link(
        new moodle_url('/local/targetzenit/xcase.php', ['id' => $c->id]),
        html_writer::div(s($ismlar[(int) $c->studentuserid] ?? $c->sarlavha)
            . ($c->sinf ? html_writer::tag('span', ' · ' . s($c->sinf),
                ['class' => 'tz-dir-sub']) : ''), 'tz-mur-ism')
        . html_writer::div($t('ii_muddat') . ': ' . ish::sana((int) $c->muddat),
            'tz-dir-sub')
        . html_writer::div($pills, 'tz-mur-pills'),
        ['class' => 'tz-mur-blok tz-ish-qator'
            . ($kechikdi ? ' tz-mur-b-bad' : '')]);
}

echo html_writer::end_div();
shell::end();
echo $OUTPUT->footer();
