<?php
// TUTORLAR NAZORATI — zavuch/direktor uchun yo'qlama va ota-ona ishi nazorati.
//
// Talab (2026-12-16): zavuch BARCHA sinflarni (1 A … 11 B — fan/daraja
// guruhlari emas) kunlik va OYLIK kesimda ko'rsin; kim keldi-kelmadi,
// yo'qlamani KIM to'ldirgani ism-familiyasi bilan chiqsin; ota-ona bilan
// qaysi tutor necha marta gaplashgani ko'rinsin. Zavuchning o'zi ham
// yo'qlama qila olishi kerak — buning uchun tutor.php zavuch rejimida
// ochiladi (har qatordagi «Yo'qlama qilish» tugmasi).
//
// Ikki ko'rinish:
//   kun — maktab manzarasi + sinflar jadvali + bugungi suhbatlar lentasi;
//   oy  — sinf × kun panjarasi (qamrov) va sinfni ochganda o'quvchi × kun
//         jurnali; yon tomonda oylik ota-ona suhbatlari tutorlar kesimida.
//
// Ma'lumot: tutorpanel::zavuch_kun / zavuch_oy / zavuch_oy_guruh.
// Bu sahifa faqat NAZORAT (o'qish); yozish — tutor.php da.

require(__DIR__ . '/../../config.php');

use local_targetzenit\ish;
use local_targetzenit\output\shell;
use local_targetzenit\tutorpanel;

require_login();
$context = context_system::instance();
$PAGE->set_context($context);

$men = (int) $USER->id;
$rahbar = has_capability('local/targetzenit:viewteachers', $context);
if (!$rahbar && !ish::hammasi_mumkin($men)) {
    throw new moodle_exception('nopermissions', 'error', '', 'tutor nazorati');
}

$view = optional_param('view', 'kun', PARAM_ALPHA);
if (!in_array($view, ['kun', 'oy'], true)) {
    $view = 'kun';
}
$sana = optional_param('sana', date('Y-m-d'), PARAM_RAW_TRIMMED);
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $sana)) {
    $sana = date('Y-m-d');
}
$oy = optional_param('oy', substr($sana, 0, 7), PARAM_RAW_TRIMMED);
if (!preg_match('/^\d{4}-\d{2}$/', $oy)) {
    $oy = date('Y-m');
}
$guruh = optional_param('guruh', '', PARAM_RAW_TRIMMED);
$f = optional_param('f', 'hammasi', PARAM_ALPHA);   // hammasi | muammo | toliq

$PAGE->set_url(new moodle_url('/local/targetzenit/tutor_nazorat.php',
    ['view' => $view, 'sana' => $sana, 'oy' => $oy]));

$t = fn(string $k, $a = null) => get_string($k, 'local_targetzenit', $a);
$u = fn(array $p = []) => new moodle_url('/local/targetzenit/tutor_nazorat.php',
    $p + ['view' => $view, 'sana' => $sana, 'oy' => $oy]);
$pill = fn(string $m, string $tur) => html_writer::tag('span', s($m),
    ['class' => 'tzc-pill tzc-p-' . $tur]);

// ---- sarlavha yonidagi vositalar: ko'rinish almashtirgich + sana/oy navigatsiyasi
$tools = html_writer::link(
    new moodle_url('/local/targetzenit/tutor_nazorat.php',
        ['view' => 'kun', 'sana' => $sana, 'oy' => $oy]),
    $t('tn_v_kun'), ['class' => 'tzc-chip' . ($view === 'kun' ? ' on' : '')])
    . html_writer::link(
    new moodle_url('/local/targetzenit/tutor_nazorat.php',
        ['view' => 'oy', 'sana' => $sana, 'oy' => $oy]),
    $t('tn_v_oy'), ['class' => 'tzc-chip' . ($view === 'oy' ? ' on' : '')])
    . html_writer::tag('span', '', ['style' => 'display:inline-block;width:14px']);

if ($view === 'kun') {
    $oldin = date('Y-m-d', strtotime('-1 day', strtotime($sana)));
    $keyin = date('Y-m-d', strtotime('+1 day', strtotime($sana)));
    $tools .= html_writer::link($u(['sana' => $oldin]), '‹', ['class' => 'tzc-chip'])
        . html_writer::tag('span', userdate(strtotime($sana), '%d %B, %A'),
            ['style' => 'font-weight:800;padding:0 10px'])
        . html_writer::link($u(['sana' => $keyin]), '›', ['class' => 'tzc-chip'])
        . ($sana !== date('Y-m-d') ? ' ' . html_writer::link(
            $u(['sana' => date('Y-m-d')]), $t('dir_today'), ['class' => 'tzc-chip on']) : '');
} else {
    $oldin = date('Y-m', strtotime($oy . '-01 -1 month'));
    $keyin = date('Y-m', strtotime($oy . '-01 +1 month'));
    $tools .= html_writer::link($u(['oy' => $oldin, 'guruh' => $guruh]), '‹',
            ['class' => 'tzc-chip'])
        . html_writer::tag('span', userdate(strtotime($oy . '-01'), '%B %Y'),
            ['style' => 'font-weight:800;padding:0 10px'])
        . html_writer::link($u(['oy' => $keyin, 'guruh' => $guruh]), '›',
            ['class' => 'tzc-chip']);
}

shell::setup($PAGE, $t('tn_panel'));
echo $OUTPUT->header();
shell::start_menu('tutornazorat', $t('tn_panel'), $t('tn_sub'), $tools,
    $rahbar ? shell::dir_menu() : shell::rahbar_lite_menu());

echo html_writer::empty_tag('link', ['rel' => 'stylesheet',
    'href' => 'https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700;800&display=swap']);
echo html_writer::start_div('tzc');

// Yo'qlama qilish/tuzatish havolasi — tutor.php zavuch rejimida.
$yoqurl = fn(string $gkalit, string $kun) => new moodle_url(
    '/local/targetzenit/tutor.php',
    ['view' => 'yoqlama', 'guruh' => $gkalit, 'sana' => $kun]);

// ======================================================================= KUN
if ($view === 'kun') {

$d = tutorpanel::zavuch_kun($sana);
$kpi = $d['kpi'];
if (!$d['guruhlar']) {
    echo html_writer::div($t('tn_sinf_yoq'), 'tzc-bosh');
    echo html_writer::end_div();
    shell::end();
    echo $OUTPUT->footer();
    exit;
}

echo html_writer::start_div('tn-wrap');
echo html_writer::start_div('');

// ---- MAKTAB MANZARASI
$jami = max(1, (int) $kpi['kutilgan']);
$seg = fn(string $kod, int $n) => $n
    ? html_writer::tag('i', '', ['class' => 'tn-s-' . $kod,
        'style' => 'width:' . round($n / $jami * 100, 2) . '%',
        'title' => get_string('tut_h_' . $kod, 'local_targetzenit') . ': ' . $n])
    : '';
$lg = fn(string $kod, int $n) => html_writer::tag('span',
    html_writer::tag('i', '', ['class' => 'tn-dot tn-s-' . $kod])
    . get_string('tut_h_' . $kod, 'local_targetzenit') . ' '
    . html_writer::tag('b', (string) $n));
$foiz = $kpi['kutilgan'] ? round($kpi['keldi'] / $kpi['kutilgan'] * 100) : 0;
$qolgan = max(0, (int) $kpi['darsli'] - (int) $kpi['toliq']);

echo html_writer::div(
    html_writer::div(
        html_writer::tag('span', (string) (int) $kpi['keldi']
            . html_writer::tag('small', ' ' . $t('tn_keldi_umum', (int) $kpi['kutilgan'])),
            ['class' => 'tn-big'])
        . html_writer::tag('span', $foiz . '%', ['class' => 'tn-foiz']),
        'tn-hero-top')
    . html_writer::div($seg('keldi', (int) $kpi['keldi']) . $seg('kechikdi', (int) $kpi['kechikdi'])
        . $seg('sababli', (int) $kpi['sababli']) . $seg('kelmadi', (int) $kpi['kelmadi']),
        'tn-bar')
    . html_writer::div($lg('keldi', (int) $kpi['keldi']) . $lg('kechikdi', (int) $kpi['kechikdi'])
        . $lg('sababli', (int) $kpi['sababli']) . $lg('kelmadi', (int) $kpi['kelmadi']),
        'tn-legend')
    . html_writer::div(
        html_writer::div($t('tn_k_sinf') . ': '
            . html_writer::tag('b', $kpi['toliq'] . ' / ' . $kpi['darsli'])
            . ($qolgan ? ' ' . $pill($t('tn_k_sinf_qolgan', $qolgan), 'bad') : ''))
        . html_writer::div($t('tn_sinf_hisobot') . ': '
            . html_writer::tag('b', $kpi['hisobot'] . ' / ' . $kpi['hisobot_kerak']))
        . html_writer::div($t('tn_k_suhbat') . ': '
            . html_writer::tag('b', (string) (int) $kpi['suhbat']))
        . ($kpi['tutorsiz'] ? html_writer::div(
            $pill($t('tn_k_tutorsiz', (int) $kpi['tutorsiz']), 'warn')) : ''),
        'tn-meta'),
    'tn-hero');

// ---- SINFLAR JADVALI
$muammoli = fn($g) => $g->darsbor && ($g->belgilangan < $g->jami || $g->hisobot === '');
$nmuammo = count(array_filter($d['guruhlar'], $muammoli));
$ntoliq = count($d['guruhlar']) - $nmuammo;
$royxat = $f === 'muammo' ? array_filter($d['guruhlar'], $muammoli)
    : ($f === 'toliq' ? array_filter($d['guruhlar'], fn($x) => !$muammoli($x))
        : $d['guruhlar']);

$chip = '';
foreach ([['hammasi', 'tn_f_hammasi', count($d['guruhlar'])],
          ['muammo', 'tn_f_muammo', $nmuammo],
          ['toliq', 'tn_f_toliq', $ntoliq]] as [$kod, $kalit, $n]) {
    $chip .= html_writer::link($u(['f' => $kod]), $t($kalit) . ' ' . $n,
        ['class' => 'tzc-chip' . ($f === $kod ? ' on' : '')]);
}

echo html_writer::start_div('tn-card');
echo html_writer::div(html_writer::tag('h3', $t('tn_panel'))
    . html_writer::div($chip, 'tn-filtr'), 'tn-head');
echo html_writer::div(
    html_writer::tag('span', $t('tn_th_sinf')) . html_writer::tag('span', $t('tn_th_yoqlama'))
    . html_writer::tag('span', $t('tn_th_kelmadi'))
    . html_writer::tag('span', $t('tn_th_toldirdi'))
    . html_writer::tag('span', $t('tn_th_hisobot')) . html_writer::tag('span', ''),
    'tn-thead tn-thead-g');

if (!$royxat) {
    echo html_writer::div($t('tn_bosh_filtr'), 'tzc-sub', ['style' => 'padding:16px']);
}

foreach ($royxat as $gr) {
    $darssiz = !$gr->darsbor;
    $toliq = !$darssiz && $gr->jami > 0 && $gr->belgilangan >= $gr->jami;
    $hech = !$darssiz && $gr->belgilangan === 0;
    $holatcls = $darssiz ? 'tn-r-off' : ($hech ? 'tn-r-bad' : ($toliq ? 'tn-r-ok' : 'tn-r-warn'));
    $pfoiz = $gr->jami ? round($gr->belgilangan / $gr->jami * 100) : 0;

    $kim = html_writer::tag('span',
        html_writer::tag('span', s(str_replace(' ', '', $gr->nom)),
            ['class' => 'tzc-ava tn-ava-s'])
        . html_writer::tag('span',
            html_writer::tag('b', s($gr->nom))
            . html_writer::tag('span', $gr->tutor !== ''
                ? s($t('tut_tutori', $gr->tutor)) : s($t('tut_tutorsiz'))),
            []),
        ['class' => 'tn-kim']);

    $c_yoq = $darssiz
        ? html_writer::tag('span', $t('tn_darsyoq'), ['class' => 'tn-col tn-off'])
        : html_writer::tag('span',
            html_writer::tag('span', $t('tn_th_yoqlama'), ['class' => 'l'])
            . html_writer::tag('span', $gr->belgilangan . ' / ' . $gr->jami,
                ['class' => $hech ? 'tn-num-bad' : ''])
            . html_writer::tag('span', html_writer::tag('i', '',
                ['style' => 'width:' . $pfoiz . '%']),
                ['class' => 'tn-mini' . ($toliq ? '' : ' part')]),
            ['class' => 'tn-col']);
    $c_kel = html_writer::tag('span',
        html_writer::tag('span', $t('tn_th_kelmadi'), ['class' => 'l'])
        . ($darssiz ? '—' : html_writer::tag('span', (string) $gr->kelmadi,
            ['class' => $gr->kelmadi ? 'tn-num-bad' : 'tn-num-ok'])),
        ['class' => 'tn-col']);
    $c_kim = html_writer::tag('span',
        html_writer::tag('span', $t('tn_th_toldirdi'), ['class' => 'l'])
        . ($gr->toldirgan
            ? s(implode(', ', $gr->toldirgan))
            : html_writer::tag('span', $t('tn_toldirmagan'), ['class' => 'tn-off'])),
        ['class' => 'tn-col tn-kimcol']);
    $c_his = html_writer::tag('span',
        html_writer::tag('span', $t('tn_th_hisobot'), ['class' => 'l'])
        . ($darssiz ? '—' : ($gr->hisobot !== ''
            ? html_writer::tag('span', '✓', ['class' => 'tn-num-ok'])
            : html_writer::tag('span', '—', ['class' => 'tn-num-bad']))),
        ['class' => 'tn-col tn-hide']);

    // ---- tafsilot: ism-ism holatlar + hisobot + amal tugmasi
    $guruhlangan = ['kelmadi' => [], 'kechikdi' => [], 'sababli' => []];
    foreach ($gr->yoq as $o) {
        if (isset($guruhlangan[$o->holat])) {
            $guruhlangan[$o->holat][] = html_writer::tag('span',
                s($o->ism) . ($o->izoh !== ''
                    ? html_writer::tag('span', ' · ' . s($o->izoh), ['class' => 'tn-izoh']) : ''),
                ['class' => 'tn-ism tn-i-' . $o->holat]);
        }
    }
    $qatorlar = '';
    foreach ($guruhlangan as $kod => $ismlar) {
        if ($ismlar) {
            $qatorlar .= html_writer::div(
                html_writer::tag('b', $t('tut_h_' . $kod))
                . html_writer::tag('span', implode('', $ismlar)), 'tn-qator tn-q-' . $kod);
        }
    }
    if ($gr->belgilanmagan) {
        $qatorlar .= html_writer::div(
            html_writer::tag('b', $t('tn_belgilanmagan'))
            . html_writer::tag('span', implode('', array_map(
                fn($i) => html_writer::tag('span', s($i), ['class' => 'tn-ism tn-i-yoq']),
                $gr->belgilanmagan))), 'tn-qator tn-q-yoq');
    }
    if ($qatorlar === '' && !$darssiz && $gr->belgilangan) {
        $qatorlar = html_writer::div('✓ ' . $t('tn_hammasi_keldi'), 'tn-hamma');
    }
    if (!$darssiz) {
        $qatorlar .= $gr->hisobot !== ''
            ? html_writer::div('📝 ' . s($gr->hisobot)
                . ($gr->hisobot_kim !== '' ? html_writer::tag('span',
                    ' — ' . s($t('tn_hisobot_kim', $gr->hisobot_kim)),
                    ['class' => 'tn-izoh']) : ''), 'tn-hisobot')
            : html_writer::div($t('tn_hisobot_yoq'), 'tn-hisobot yoq');
    }
    $qatorlar .= html_writer::div(
        html_writer::link($yoqurl($gr->kalit, $sana),
            ($gr->belgilangan ? $t('tn_tuzat') : $t('tn_yoqlama_qil')),
            ['class' => 'tzc-btn'])
        . html_writer::link($u(['view' => 'oy', 'guruh' => $gr->kalit]),
            $t('tn_oy_jurnal'), ['class' => 'tzc-chip']),
        'tn-amal');

    echo html_writer::tag('details',
        html_writer::tag('summary',
            $kim . $c_yoq . $c_kel . $c_kim . $c_his
            . html_writer::tag('span', '›', ['class' => 'tn-chev']),
            ['class' => 'tn-row tn-row-g ' . $holatcls])
        . html_writer::div(html_writer::div($qatorlar, 'tn-grp'), 'tn-panel'),
        ['class' => 'tn-det']);
}
echo html_writer::end_div();   // tn-card
echo html_writer::end_div();   // chap ustun

// ---- O'NG: bugungi ota-ona suhbatlari + tutorlar kesimi
$ismlar = $d['ismlar'];
$feed = '';
foreach ($d['suhbatlar'] as $sh) {
    $feed .= html_writer::div(
        html_writer::tag('span', userdate((int) $sh->sana,
            get_string('strftimetime24', 'langconfig')), ['class' => 'tn-vaqt'])
        . html_writer::tag('span',
            html_writer::tag('b', s($ismlar[(int) $sh->tutorid] ?? '—') . ' → '
                . s($ismlar[(int) $sh->studentuserid] ?? '—'))
            . html_writer::tag('p',
                html_writer::tag('span', in_array($sh->turi,
                    ['telefon', 'uchrashuv', 'xabar', 'boshqa'], true)
                    ? $t('tut_t_' . $sh->turi) : $t('tut_t_boshqa'), ['class' => 'kanal'])
                . ($sh->groupkey ? s(tutorpanel::sinf_nomi((string) $sh->groupkey)) . ' · ' : '')
                . s((string) $sh->xulosa)),
            ['class' => 'tn-fbody']),
        'tn-fitem');
}
echo html_writer::start_div('tn-feed');
echo html_writer::start_div('tn-card');
echo html_writer::div(html_writer::tag('h3', $t('tn_k_suhbat'))
    . html_writer::tag('span', (string) count($d['suhbatlar']),
        ['class' => 'tzc-pill tzc-p-info', 'style' => 'margin-left:auto']), 'tn-head');
echo $feed !== ''
    ? html_writer::div($feed, '', ['style' => 'padding:4px 16px 12px'])
    : html_writer::div($t('tn_suhbat_yoq'), 'tzc-sub', ['style' => 'padding:14px 16px']);
echo html_writer::end_div();

if ($d['tutorlar']) {
    echo html_writer::start_div('tn-card', ['style' => 'margin-top:14px']);
    echo html_writer::div(html_writer::tag('h3', $t('tn_tutor_bugun')), 'tn-head');
    $satr = '';
    foreach ($d['tutorlar'] as $tt) {
        $satr .= html_writer::div(
            html_writer::tag('span',
                html_writer::tag('b', s($tt->nom))
                . html_writer::tag('span', s(implode(' · ', $tt->guruhlar))), ['class' => 'tn-tnom'])
            . html_writer::tag('span', $tt->kutilgan
                ? $tt->belgilangan . ' / ' . $tt->kutilgan : '—', ['class' => 'tn-tnum'])
            . html_writer::tag('span', '👪 ' . $tt->suhbat, ['class' => 'tn-tnum']),
            'tn-trow');
    }
    echo html_writer::div($satr, '', ['style' => 'padding:4px 16px 12px']);
    echo html_writer::end_div();
}
echo html_writer::end_div();   // tn-feed
echo html_writer::end_div();   // tn-wrap

// ======================================================================== OY
} else if ($guruh === '') {

$d = tutorpanel::zavuch_oy($oy);
if (!$d['guruhlar']) {
    echo html_writer::div($t('tn_sinf_yoq'), 'tzc-bosh');
    echo html_writer::end_div();
    shell::end();
    echo $OUTPUT->footer();
    exit;
}
$kpi = $d['kpi'];

// Oy ko'rinishi BIR USTUNLI: 31 kunlik panjara yon ustun bilan sig'maydi.
echo html_writer::start_div('tn-oy-layout');

$jami = max(1, (int) $kpi['kutilgan']);
$seg = fn(string $kod, int $n) => $n
    ? html_writer::tag('i', '', ['class' => 'tn-s-' . $kod,
        'style' => 'width:' . round($n / $jami * 100, 2) . '%',
        'title' => get_string('tut_h_' . $kod, 'local_targetzenit') . ': ' . $n]) : '';
$lg = fn(string $kod, int $n) => html_writer::tag('span',
    html_writer::tag('i', '', ['class' => 'tn-dot tn-s-' . $kod])
    . get_string('tut_h_' . $kod, 'local_targetzenit') . ' ' . html_writer::tag('b', (string) $n));
$foiz = $kpi['kutilgan'] ? round($kpi['keldi'] / $kpi['kutilgan'] * 100) : 0;

echo html_writer::div(
    html_writer::div(
        html_writer::tag('span', (string) (int) $kpi['keldi']
            . html_writer::tag('small', ' ' . $t('tn_keldi_umum', (int) $kpi['kutilgan'])),
            ['class' => 'tn-big'])
        . html_writer::tag('span', $foiz . '%', ['class' => 'tn-foiz']), 'tn-hero-top')
    . html_writer::div($seg('keldi', (int) $kpi['keldi']) . $seg('kechikdi', (int) $kpi['kechikdi'])
        . $seg('sababli', (int) $kpi['sababli']) . $seg('kelmadi', (int) $kpi['kelmadi']), 'tn-bar')
    . html_writer::div($lg('keldi', (int) $kpi['keldi']) . $lg('kechikdi', (int) $kpi['kechikdi'])
        . $lg('sababli', (int) $kpi['sababli']) . $lg('kelmadi', (int) $kpi['kelmadi']), 'tn-legend')
    . html_writer::div(
        html_writer::div($t('tn_oy_qamrov') . ': '
            . html_writer::tag('b', ($kpi['kutilgan']
                ? round($kpi['belgilangan'] / $kpi['kutilgan'] * 100) : 0) . '%'))
        . html_writer::div($t('tn_sinf_soni') . ': ' . html_writer::tag('b', (string) $kpi['guruh']))
        . html_writer::div($t('tn_oy_oquvchi', (int) $kpi['oquvchi']))
        . html_writer::div($t('tn_k_suhbat') . ': '
            . html_writer::tag('b', (string) (int) $kpi['suhbat'])),
        'tn-meta'),
    'tn-hero');

// ---- PANJARA: sinf × kun
echo html_writer::start_div('tn-card');
echo html_writer::div(html_writer::tag('h3', $t('tn_oy_sarl'))
    . html_writer::div(
        html_writer::tag('span', html_writer::tag('i', '', ['class' => 'tn-dot tn-c-ok'])
            . $t('tn_leg_toliq'))
        . html_writer::tag('span', html_writer::tag('i', '', ['class' => 'tn-dot tn-c-part'])
            . $t('tn_leg_chala'))
        . html_writer::tag('span', html_writer::tag('i', '', ['class' => 'tn-dot tn-c-bad'])
            . $t('tn_leg_yoq'))
        . html_writer::tag('span', html_writer::tag('i', '', ['class' => 'tn-dot tn-c-off'])
            . $t('tn_leg_darssiz')),
        'tn-legend', ['style' => 'margin:0 0 0 auto']), 'tn-head');

$bosh = '<th class="tn-oy-nom">' . s($t('tn_th_sinf')) . '</th>';
foreach ($d['kunlar'] as $kn) {
    $hafta = (int) date('N', strtotime($oy . '-' . str_pad((string) $kn, 2, '0', STR_PAD_LEFT)));
    $bosh .= '<th class="' . ($hafta >= 6 ? 'tn-oy-dam' : '') . '">' . $kn . '</th>';
}
$bosh .= '<th class="tn-oy-jami">' . s($t('tn_oy_qamrov')) . '</th>'
    . '<th class="tn-oy-jami">' . s($t('tut_h_kelmadi')) . '</th>';

$tana = '';
foreach ($d['guruhlar'] as $gr) {
    $tana .= '<tr><td class="tn-oy-nom">'
        . html_writer::link($u(['view' => 'oy', 'guruh' => $gr->kalit]), s($gr->nom))
        . html_writer::tag('span', $gr->tutor !== '' ? s($gr->tutor) : s($t('tut_tutorsiz')),
            ['class' => 'tn-oy-tutor'])
        . '</td>';
    foreach ($d['kunlar'] as $kn) {
        $k = $gr->kun[$kn];
        if (!$k->darsbor) {
            $cls = 'tn-c-off';
            $sarlavha = $t('tn_leg_darssiz');
        } else if ($gr->jami > 0 && $k->belgilangan >= $gr->jami) {
            $cls = 'tn-c-ok';
            $sarlavha = $t('tn_leg_toliq') . ' · ' . $t('tut_h_kelmadi') . ': ' . $k->kelmadi;
        } else if ($k->belgilangan > 0) {
            $cls = 'tn-c-part';
            $sarlavha = $t('tn_leg_chala') . ': ' . $k->belgilangan . ' / ' . $gr->jami;
        } else {
            $cls = 'tn-c-bad';
            $sarlavha = $t('tn_leg_yoq');
        }
        $tana .= '<td class="tn-oy-k"><i class="' . $cls . '" title="'
            . s($gr->nom . ' · ' . $oy . '-' . $kn . ' — ' . $sarlavha) . '"></i></td>';
    }
    $qamrov = $gr->kutilgan ? round($gr->belgilangan / $gr->kutilgan * 100) : 0;
    $tana .= '<td class="tn-oy-jami"><b class="' . ($qamrov >= 90 ? 'tn-num-ok'
            : ($qamrov >= 50 ? '' : 'tn-num-bad')) . '">' . $qamrov . '%</b></td>'
        . '<td class="tn-oy-jami"><b class="' . ($gr->kelmadi ? 'tn-num-bad' : '') . '">'
        . (int) $gr->kelmadi . '</b></td></tr>';
}
echo '<div class="tn-oy-wrap"><table class="tn-oy"><thead><tr>' . $bosh
    . '</tr></thead><tbody>' . $tana . '</tbody></table></div>';
echo html_writer::end_div();   // tn-card

// ---- Pastda: oylik ota-ona suhbatlari (tutorlar kesimi)
echo html_writer::start_div('tn-card tn-oy-suhbat');
echo html_writer::div(html_writer::tag('h3', $t('tn_oy_suhbat'))
    . html_writer::tag('span', (string) (int) $kpi['suhbat'],
        ['class' => 'tzc-pill tzc-p-info', 'style' => 'margin-left:auto']), 'tn-head');
if ($d['tutor_suhbat']) {
    $satr = '';
    $eng = max(array_map(fn($x) => $x->soni, $d['tutor_suhbat']));
    foreach ($d['tutor_suhbat'] as $x) {
        $satr .= html_writer::div(
            html_writer::tag('span',
                html_writer::tag('b', s($x->nom))
                . html_writer::tag('span', $t('tn_oy_oquvchi', (int) $x->oquvchi)),
                ['class' => 'tn-tnom'])
            . html_writer::tag('span',
                html_writer::tag('i', '', ['style' => 'width:'
                    . round($x->soni / max(1, $eng) * 100) . '%']),
                ['class' => 'tn-mini', 'style' => 'width:70px'])
            . html_writer::tag('span', (string) $x->soni, ['class' => 'tn-tnum']),
            'tn-trow');
    }
    echo html_writer::div($satr, '', ['style' => 'padding:4px 16px 12px']);
} else {
    echo html_writer::div($t('tn_suhbat_yoq'), 'tzc-sub', ['style' => 'padding:14px 16px']);
}
echo html_writer::end_div();   // tn-card
echo html_writer::end_div();   // tn-oy-layout

// ============================================================ OY — BITTA SINF
} else {

$g = tutorpanel::zavuch_oy_guruh($guruh, $oy);
$nom = tutorpanel::sinf_nomi($guruh);
echo html_writer::start_div('tn-card');
echo html_writer::div(
    html_writer::tag('h3', s($nom) . ' — ' . $t('tn_oy_jurnal'))
    . html_writer::div(
        ($g['toldirgan'] ? html_writer::tag('span',
            $t('tn_th_toldirdi') . ': ' . s(implode(', ', $g['toldirgan'])),
            ['class' => 'tzc-sub']) : '')
        . html_writer::link($u(['view' => 'oy', 'guruh' => '']), $t('tn_orqaga'),
            ['class' => 'tzc-chip']), 'tn-filtr'), 'tn-head');

if (!$g['oquvchilar']) {
    echo html_writer::div($t('tn_oquvchi_yoq'), 'tzc-sub', ['style' => 'padding:16px']);
} else {
    $harf = ['keldi' => '•', 'kechikdi' => 'K', 'sababli' => 'S', 'kelmadi' => 'Y'];
    // Harflar izohi — panjara faqat bitta belgidan iborat, kalitsiz o'qilmaydi.
    $izoh = '';
    foreach ($harf as $kod => $h) {
        $izoh .= html_writer::tag('span', html_writer::tag('b', $h) . ' '
            . $t('tut_h_' . $kod), ['class' => 'tn-h-' . $kod]);
    }
    echo html_writer::div($izoh, 'tn-harf');
    $bosh = '<th class="tn-oy-nom">' . s($t('tut_oquvchi')) . '</th>';
    foreach ($g['kunlar'] as $kn) {
        $hafta = (int) date('N', strtotime($oy . '-' . str_pad((string) $kn, 2, '0', STR_PAD_LEFT)));
        $bosh .= '<th class="' . (empty($g['darsli'][$kn]) || $hafta >= 6 ? 'tn-oy-dam' : '')
            . '">' . $kn . '</th>';
    }
    $bosh .= '<th class="tn-oy-jami">' . s($t('tut_h_keldi')) . '</th>'
        . '<th class="tn-oy-jami">' . s($t('tut_h_kelmadi')) . '</th>';
    $tana = '';
    foreach ($g['oquvchilar'] as $o) {
        $tana .= '<tr><td class="tn-oy-nom">' . s($o->ism) . '</td>';
        foreach ($g['kunlar'] as $kn) {
            $h = $o->kun[$kn];
            $tana .= '<td class="tn-oy-k tn-h-' . ($h !== '' ? $h : 'yoq') . '" title="'
                . s($oy . '-' . $kn . ($h !== '' ? ' — ' . $t('tut_h_' . $h) : ''))
                . '">' . ($h !== '' ? $harf[$h] : '') . '</td>';
        }
        $tana .= '<td class="tn-oy-jami"><b>' . (int) $o->keldi . '</b></td>'
            . '<td class="tn-oy-jami"><b class="' . ($o->kelmadi ? 'tn-num-bad' : '') . '">'
            . (int) $o->kelmadi . '</b></td></tr>';
    }
    echo '<div class="tn-oy-wrap"><table class="tn-oy tn-oy-j"><thead><tr>' . $bosh
        . '</tr></thead><tbody>' . $tana . '</tbody></table></div>';
}
echo html_writer::end_div();

}

echo html_writer::end_div();   // .tzc
shell::end();
echo $OUTPUT->footer();
