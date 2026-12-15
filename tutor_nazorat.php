<?php
// TUTORLAR NAZORATI — zavuch/direktor uchun kunlik umumiy hisobot.
//
// Foydalanuvchi talabi (2026-12-15): "tutorlar yo'qlama qiladi, ota-ona
// bilan gaplashadi — zavuch buni tekshirishi kerak: qaysi guruhda qaysi
// o'quvchi keldi/kelmadi, tutorlar bugun nechta ota-ona bilan gaplashgan".
//
// Ma'lumot: tutorpanel::zavuch_kun() (bitta kun, partiyalangan so'rovlar).
// Tutorning O'Z ish joyi — tutor.php; bu sahifa faqat NAZORAT (o'qish).

require(__DIR__ . '/../../config.php');

use local_targetzenit\ish;
use local_targetzenit\output\shell;
use local_targetzenit\timetable;
use local_targetzenit\tutorpanel;

require_login();
$context = context_system::instance();
$PAGE->set_context($context);

$men = (int) $USER->id;
if (!ish::hammasi_mumkin($men)
        && !has_capability('local/targetzenit:viewteachers', $context)) {
    throw new moodle_exception('nopermissions', 'error', '', 'tutor nazorati');
}

$sana = optional_param('sana', date('Y-m-d'), PARAM_RAW_TRIMMED);
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $sana)) {
    $sana = date('Y-m-d');
}
$PAGE->set_url(new moodle_url('/local/targetzenit/tutor_nazorat.php', ['sana' => $sana]));

$t = fn(string $k, $a = null) => get_string($k, 'local_targetzenit', $a);
$u = fn(array $p = []) => new moodle_url('/local/targetzenit/tutor_nazorat.php', $p);

shell::setup($PAGE, $t('tn_panel'));
echo $OUTPUT->header();

// Sana navigatsiyasi — vositalar panelida (direktor sahifalari naqshi).
$oldin = date('Y-m-d', strtotime('-1 day', strtotime($sana)));
$keyin = date('Y-m-d', strtotime('+1 day', strtotime($sana)));
$tools = html_writer::link($u(['sana' => $oldin]), '‹', ['class' => 'tzc-chip'])
    . ' ' . html_writer::tag('span', userdate(strtotime($sana), '%d %B, %A'),
        ['style' => 'font-weight:800'])
    . ' ' . html_writer::link($u(['sana' => $keyin]), '›', ['class' => 'tzc-chip'])
    . ($sana !== date('Y-m-d')
        ? ' ' . html_writer::link($u(), $t('dir_today'), ['class' => 'tzc-chip on']) : '');

shell::start_menu('tutornazorat', $t('tn_panel'), $t('tn_sub'), $tools,
    has_capability('local/targetzenit:viewteachers', $context)
        ? shell::dir_menu() : shell::rahbar_lite_menu());

echo html_writer::empty_tag('link', ['rel' => 'stylesheet',
    'href' => 'https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700;800&display=swap']);
echo html_writer::start_div('tzc');

$d = tutorpanel::zavuch_kun($sana);
$kpi = $d['kpi'];

if (!$d['tutorlar']) {
    echo html_writer::div($t('tn_tutoryoq'), 'tzc-bosh');
    echo html_writer::end_div();
    shell::end();
    echo $OUTPUT->footer();
    exit;
}

// ------------------------------------------------------------------ KPI
$kart = fn(string $lab, $num, string $sub = '', string $cls = '') => html_writer::div(
    html_writer::div(s($lab), 'l') . html_writer::div((string) $num, 'n')
    . ($sub !== '' ? html_writer::div(s($sub), 's') : ''),
    'tzc-kpi' . ($cls ? ' ' . $cls : ''));
$qolgan = max(0, (int) $kpi['tutor'] - (int) $kpi['toliq']);
echo html_writer::div(
    $kart($t('tn_k_yoqlama'), $kpi['toliq'] . '/' . $kpi['tutor'],
        $qolgan ? $t('tn_k_qolgan', $qolgan) : $t('tn_k_hammasi'),
        $qolgan ? 'warn' : 'ok')
    . $kart($t('tut_h_keldi'), $kpi['keldi'],
        $t('tn_k_jami', (int) $kpi['kutilgan']), 'ok')
    . $kart($t('tut_h_kelmadi'), $kpi['kelmadi'],
        $t('tn_k_kech_sab', (object) ['k' => $kpi['kechikdi'], 's' => $kpi['sababli']]),
        $kpi['kelmadi'] ? 'bad' : '')
    . $kart($t('tn_k_suhbat'), $kpi['suhbat'],
        $t('tn_k_hisobot', (object) ['a' => $kpi['hisobot'], 'b' => $kpi['hisobot_kerak']])),
    'tzc-kpis');

// ------------------------------------------------------- TUTORLAR RO'YXATI
$pill = fn(string $m, string $tur) => html_writer::tag('span', s($m),
    ['class' => 'tzc-pill tzc-p-' . $tur]);

echo html_writer::start_div('tzc-list');
foreach ($d['tutorlar'] as $tt) {
    $foiz = $tt->kutilgan ? round($tt->belgilangan / $tt->kutilgan * 100) : 0;
    $toliq = $tt->kutilgan > 0 && $tt->belgilangan >= $tt->kutilgan;
    $darssiz = $tt->kutilgan === 0;

    // Sarlavha qatori: avatar + ism + holat pilllari
    $pills = $darssiz
        ? $pill($t('tn_darsyoq'), 'x')
        : ($toliq ? $pill($t('tn_toliq'), 'ok')
            : $pill($t('tn_chala', (object) ['a' => $tt->belgilangan, 'b' => $tt->kutilgan]), 'bad'));
    if (!$darssiz) {
        $pills .= $pill($t('tut_h_keldi') . ': ' . $tt->keldi, 'ok');
        if ($tt->kelmadi) {
            $pills .= $pill($t('tut_h_kelmadi') . ': ' . $tt->kelmadi, 'bad');
        }
        if ($tt->kechikdi) {
            $pills .= $pill($t('tut_h_kechikdi') . ': ' . $tt->kechikdi, 'warn');
        }
        if ($tt->sababli) {
            $pills .= $pill($t('tut_h_sababli') . ': ' . $tt->sababli, 'info');
        }
        $pills .= $pill($t('tn_hisobot') . ': ' . $tt->hisobot_bor . '/' . $tt->hisobot_kerak,
            $tt->hisobot_bor >= $tt->hisobot_kerak ? 'ok' : 'warn');
    }
    $pills .= $pill('👪 ' . $tt->suhbat, $tt->suhbat ? 'info' : 'x');

    // Guruhlar tafsiloti
    $ichi = '';
    foreach ($tt->guruhlar as $g => $gr) {
        $qator = html_writer::tag('b', s($gr->nom)) . ' ';
        if (!$gr->darsbor) {
            $qator .= $pill($t('tn_darsyoq'), 'x');
        } else {
            $qator .= $pill($gr->belgilangan . '/' . $gr->jami,
                $gr->belgilangan >= $gr->jami ? 'ok' : 'bad');
            if ($gr->hisobot !== '') {
                $qator .= ' ' . $pill('📝', 'ok');
            }
        }
        $ro = '';
        foreach ($gr->yoq as $o) {
            $tur = ['kelmadi' => 'bad', 'kechikdi' => 'warn', 'sababli' => 'info'][$o->holat] ?? 'x';
            $ro .= $pill($o->ism . ' — ' . $t('tut_h_' . $o->holat)
                . ($o->izoh !== '' ? ' (' . $o->izoh . ')' : ''), $tur) . ' ';
        }
        if ($gr->belgilanmagan) {
            $ro .= $pill($t('tn_belgilanmagan') . ': ' . implode(', ', $gr->belgilanmagan), 'x');
        }
        if ($ro === '' && $gr->darsbor && $gr->belgilangan) {
            $ro = html_writer::tag('span', $t('tn_hammasi_keldi'), ['class' => 'tzc-sub']);
        }
        if ($gr->hisobot !== '') {
            $ro .= html_writer::div('📝 ' . s(shorten_text($gr->hisobot, 220)), 'tzc-sub');
        }
        $ichi .= html_writer::div($qator . html_writer::div($ro, 'tzc-pills'), 'tzc-blok');
    }

    echo html_writer::tag('details',
        html_writer::tag('summary',
            html_writer::tag('span',
                s(core_text::strtoupper(core_text::substr(trim($tt->nom), 0, 1))),
                ['class' => 'tzc-ava'])
            . html_writer::tag('span',
                html_writer::tag('span', s($tt->nom), ['class' => 't'])
                . html_writer::tag('span', implode(' · ',
                    array_map(fn($x) => $x->nom, $tt->guruhlar)), ['class' => 'm'])
                . html_writer::tag('span', $pills, ['class' => 'tzc-pills']),
                ['class' => 'ichi'])
            . html_writer::tag('span',
                html_writer::tag('i', '', ['style' => 'width:' . $foiz . '%']),
                ['class' => 'tzc-prog', 'style' => 'width:90px;flex:0 0 90px']),
            ['class' => 'tzc-row', 'style' => 'cursor:pointer'])
        . html_writer::div($ichi, '', ['style' => 'padding:4px 0 10px 14px']),
        ['class' => 'tzc-dets', 'style' => 'display:block']);
}
echo html_writer::end_div();

// ------------------------------------------------- OTA-ONA SUHBATLARI (kun)
$ism = ish::ismlar(array_merge(
    array_map(fn($x) => (int) $x->tutorid, $d['suhbatlar']),
    array_map(fn($x) => (int) $x->studentuserid, $d['suhbatlar'])));
$ichi = '';
foreach ($d['suhbatlar'] as $sh) {
    $ichi .= html_writer::div(
        html_writer::tag('span', s($ism[(int) $sh->tutorid] ?? '—') . ' → '
            . s($ism[(int) $sh->studentuserid] ?? '—')
            . ($sh->groupkey ? ' · ' . s($sh->groupkey) : ''), ['class' => 't'])
        . html_writer::tag('span', $t('tut_t_' . $sh->turi) . ' · '
            . userdate((int) $sh->sana, get_string('strftimetime24', 'langconfig'))
            . ' · ' . s(shorten_text((string) $sh->xulosa, 140)), ['class' => 'm']),
        'tzc-row');
}
echo html_writer::div(
    html_writer::div($t('tn_suhbatlar') . ' (' . count($d['suhbatlar']) . ')', 'tzc-l')
    . ($ichi !== '' ? $ichi : html_writer::div($t('tn_suhbatyoq'), 'tzc-sub')),
    'tzc-blok', ['style' => 'margin-top:14px']);

echo html_writer::end_div();   // .tzc
shell::end();
echo $OUTPUT->footer();
