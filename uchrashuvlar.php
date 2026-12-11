<?php
// UCHRASHUVLAR — rahbariyat ko'rinishi (zavuch/direktor/CEO).
//
// Chatlardagi barcha uchrashuv takliflari bir joyda: kim kim bilan, qachon,
// qayerda, holati. Ota-ona↔o'qituvchi kelishuvlari direktor nazorati ostida
// (MULOQOT_ELON_ARXITEKTURA.md 2). Satr suhbatga olib boradi.

require(__DIR__ . '/../../config.php');

use local_targetzenit\chat;
use local_targetzenit\ish;
use local_targetzenit\output\shell;

require_login();
$context = context_system::instance();
$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/targetzenit/uchrashuvlar.php'));

$men = (int) $USER->id;
if (!ish::hammasi_mumkin($men)) {
    throw new moodle_exception('nopermissions', 'error', '', 'uchrashuvlar');
}

$t = fn(string $k, $a = null) => get_string($k, 'local_targetzenit', $a);
$davr = optional_param('davr', 'kelgusi', PARAM_ALPHA);   // kelgusi | otgan
$holatf = optional_param('holat', '', PARAM_ALPHA);       // '' | kutilmoqda | tasdiq | bekor
$u = fn(array $p = []) => new moodle_url('/local/targetzenit/uchrashuvlar.php', $p);

shell::setup($PAGE, $t('uchr_panel'));
echo $OUTPUT->header();
shell::start_menu('ishlarim', $t('uchr_panel'), $t('uchr_panel_sub'), '',
    shell::ish_menu());

echo html_writer::empty_tag('link', ['rel' => 'stylesheet',
    'href' => 'https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700;800&display=swap']);
echo html_writer::start_div('tzc');

$rows = chat::uchrashuvlar_hammasi($davr);
if ($holatf !== '') {
    $rows = array_values(array_filter($rows, fn($r) => $r->holat === $holatf));
}

// Plitalar: kutilmoqda / tasdiqlangan (davr ichida)
$kut = count(array_filter($rows, fn($r) => $r->holat === 'kutilmoqda'));
$tas = count(array_filter($rows, fn($r) => $r->holat === 'tasdiq'));
$kpi = fn(string $lab, $num, string $cls = '') => html_writer::div(
    html_writer::div(s($lab), 'l') . html_writer::div((string) $num, 'n'),
    'tzc-kpi' . ($cls ? ' ' . $cls : ''));
echo html_writer::div(
    $kpi($t('uchr_k_jami'), count($rows))
    . $kpi($t('uchr_kutilmoqda'), $kut, $kut ? 'warn' : '')
    . $kpi($t('uchr_tasdiq'), $tas, 'ok'),
    'tzc-kpis', ['style' => 'grid-template-columns:repeat(3,1fr)']);

// Filtr chiplari
$chip = '';
foreach (['kelgusi' => 'uchr_f_kelgusi', 'otgan' => 'uchr_f_otgan'] as $kod => $kalit) {
    $chip .= html_writer::link($u(['davr' => $kod, 'holat' => $holatf]), $t($kalit),
        ['class' => 'tzc-chip' . ($davr === $kod ? ' on' : '')]);
}
$chip .= html_writer::tag('span', '', ['style' => 'flex:1']);
foreach (['' => 'ii_f_hammasi', 'kutilmoqda' => 'uchr_kutilmoqda',
          'tasdiq' => 'uchr_tasdiq', 'bekor' => 'uchr_bekor'] as $kod => $kalit) {
    $chip .= html_writer::link($u(['davr' => $davr, 'holat' => $kod]), $t($kalit),
        ['class' => 'tzc-chip' . ($holatf === $kod ? ' on' : '')]);
}
echo html_writer::div($chip, 'tzc-bar');

if (!$rows) {
    echo html_writer::div($t('ii_bosh'), 'tzc-bosh');
}
echo html_writer::start_div('tzc-list');
foreach ($rows as $r) {
    $vaqt = userdate((int) $r->sana, get_string('strftimedaydatetime', 'langconfig'));
    $taklifchi = $r->azolar[(int) $r->taklifuserid] ?? '—';
    // Qatnashchilar: guruh chatda nomi; DMda ikki a'zo ismi.
    if ($r->chatnom !== '') {
        $kimlar = $r->chatnom;
    } else {
        $kimlar = implode(' ↔ ', array_slice(array_values($r->azolar), 0, 2));
    }
    $pill = $r->holat === 'tasdiq'
        ? html_writer::tag('span', $t('uchr_tasdiq'), ['class' => 'tzc-pill tzc-p-ok'])
        : ($r->holat === 'bekor'
            ? html_writer::tag('span', $t('uchr_bekor'), ['class' => 'tzc-pill tzc-p-bad'])
            : html_writer::tag('span', $t('uchr_kutilmoqda'),
                ['class' => 'tzc-pill tzc-p-warn']));
    echo html_writer::link(
        new moodle_url('/local/targetzenit/muloqot.php',
            ['conv' => (int) $r->conversationid]),
        html_writer::tag('span', '📅', ['class' => 'tzc-ava',
            'style' => 'font-size:16px'])
        . html_writer::tag('span',
            html_writer::tag('span', s($kimlar), ['class' => 't'])
            . html_writer::tag('span', s($vaqt)
                . ((string) $r->joy !== '' ? ' · ' . s($r->joy) : '')
                . ' · ' . $t('uchr_taklifchi') . ': ' . s($taklifchi)
                . ((string) $r->izoh !== '' ? ' · ' . s(shorten_text((string) $r->izoh, 60)) : ''),
                ['class' => 'm']),
            ['class' => 'ichi'])
        . $pill
        . html_writer::tag('span', '›', ['class' => 'strelka']),
        ['class' => 'tzc-row'
            . ($r->holat === 'kutilmoqda' ? ' s-warn'
                : ($r->holat === 'tasdiq' ? ' s-ok' : ''))]);
}
echo html_writer::end_div();

echo html_writer::end_div();   // .tzc
shell::end();
echo $OUTPUT->footer();
