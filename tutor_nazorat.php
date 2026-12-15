<?php
// TUTORLAR NAZORATI — zavuch/direktor uchun kunlik umumiy hisobot.
//
// Talab (2026-12-15): "tutorlar yo'qlama qiladi, ota-ona bilan gaplashadi —
// zavuch buni tekshirsin: qaysi guruhda qaysi o'quvchi keldi/kelmadi,
// tutorlar bugun nechta ota-ona bilan gaplashgan".
//
// DIZAYN (skrinshot bilan tasdiqlangan, tn-* klasslari styles.css da):
//   [ maktab manzarasi: 248/271 + segmentli chiziq + legenda + 3 ko'rsatkich ]
//   [ tutorlar JADVALI: sarlavha qatori + har tutor bitta qator (chap chekkada
//     holat chizig'i), bosilganda sinf-sinf tafsilot ochiladi ]        [ o'ngda
//                                              ota-ona suhbatlari lentasi ]
// Ma'lumot: tutorpanel::zavuch_kun() — bitta kun, partiyalangan so'rovlar.
// Bu sahifa faqat NAZORAT (o'qish); tutorning o'z ish joyi — tutor.php.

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

$sana = optional_param('sana', date('Y-m-d'), PARAM_RAW_TRIMMED);
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $sana)) {
    $sana = date('Y-m-d');
}
$f = optional_param('f', 'hammasi', PARAM_ALPHA);   // hammasi | muammo | toliq
$PAGE->set_url(new moodle_url('/local/targetzenit/tutor_nazorat.php', ['sana' => $sana]));

$t = fn(string $k, $a = null) => get_string($k, 'local_targetzenit', $a);
$u = fn(array $p = []) => new moodle_url('/local/targetzenit/tutor_nazorat.php',
    $p + ['sana' => $sana]);

shell::setup($PAGE, $t('tn_panel'));
echo $OUTPUT->header();

// Sana navigatsiyasi — sarlavha yonidagi vositalar.
$oldin = date('Y-m-d', strtotime('-1 day', strtotime($sana)));
$keyin = date('Y-m-d', strtotime('+1 day', strtotime($sana)));
$tools = html_writer::link($u(['sana' => $oldin]), '‹', ['class' => 'tzc-chip'])
    . html_writer::tag('span', userdate(strtotime($sana), '%d %B, %A'),
        ['style' => 'font-weight:800;padding:0 10px'])
    . html_writer::link($u(['sana' => $keyin]), '›', ['class' => 'tzc-chip'])
    . ($sana !== date('Y-m-d') ? ' ' . html_writer::link(
        $u(['sana' => date('Y-m-d')]), $t('dir_today'), ['class' => 'tzc-chip on']) : '');

shell::start_menu('tutornazorat', $t('tn_panel'), $t('tn_sub'), $tools,
    $rahbar ? shell::dir_menu() : shell::rahbar_lite_menu());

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

$pill = fn(string $m, string $tur) => html_writer::tag('span', s($m),
    ['class' => 'tzc-pill tzc-p-' . $tur]);

echo html_writer::start_div('tn-wrap');

// ====================================================== CHAP: manzara + jadval
echo html_writer::start_div('');

// ---- MAKTAB MANZARASI: segmentli chiziq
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
$qolgan = max(0, (int) $kpi['tutor'] - (int) $kpi['toliq']);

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
        html_writer::div($t('tn_yoq_tutor') . ': '
            . html_writer::tag('b', $kpi['toliq'] . ' / ' . $kpi['tutor'])
            . ($qolgan ? ' ' . $pill($t('tn_k_qolgan', $qolgan), 'bad') : ''))
        . html_writer::div($t('tn_sinf_hisobot') . ': '
            . html_writer::tag('b', $kpi['hisobot'] . ' / ' . $kpi['hisobot_kerak']))
        . html_writer::div($t('tn_k_suhbat') . ': '
            . html_writer::tag('b', (string) (int) $kpi['suhbat'])),
        'tn-meta'),
    'tn-hero');

// ---- TUTORLAR JADVALI
$muammoli = fn($tt) => ($tt->kutilgan > 0 && $tt->belgilangan < $tt->kutilgan)
    || $tt->hisobot_bor < $tt->hisobot_kerak;
$nmuammo = count(array_filter($d['tutorlar'], $muammoli));
$ntoliq = count($d['tutorlar']) - $nmuammo;
$royxat = $f === 'muammo' ? array_filter($d['tutorlar'], $muammoli)
    : ($f === 'toliq' ? array_filter($d['tutorlar'], fn($x) => !$muammoli($x))
        : $d['tutorlar']);

$chip = '';
foreach ([['hammasi', 'tn_f_hammasi', count($d['tutorlar'])],
          ['muammo', 'tn_f_muammo', $nmuammo],
          ['toliq', 'tn_f_toliq', $ntoliq]] as [$kod, $kalit, $n]) {
    $chip .= html_writer::link($u(['f' => $kod]), $t($kalit) . ' ' . $n,
        ['class' => 'tzc-chip' . ($f === $kod ? ' on' : '')]);
}

echo html_writer::start_div('tn-card');
echo html_writer::div(html_writer::tag('h3', $t('tn_panel'))
    . html_writer::div($chip, 'tn-filtr'), 'tn-head');
echo html_writer::div(
    html_writer::tag('span', $t('tn_th_tutor')) . html_writer::tag('span', $t('tn_th_yoqlama'))
    . html_writer::tag('span', $t('tn_th_kelmadi')) . html_writer::tag('span', $t('tn_th_hisobot'))
    . html_writer::tag('span', $t('tn_th_otaona')) . html_writer::tag('span', ''),
    'tn-thead');

if (!$royxat) {
    echo html_writer::div($t('tn_bosh_filtr'), 'tzc-sub', ['style' => 'padding:16px']);
}

foreach ($royxat as $tt) {
    $darssiz = $tt->kutilgan === 0;
    $toliq = !$darssiz && $tt->belgilangan >= $tt->kutilgan;
    $hech = !$darssiz && $tt->belgilangan === 0;
    $holatcls = $darssiz ? 'tn-r-off' : ($hech ? 'tn-r-bad'
        : ($toliq ? 'tn-r-ok' : 'tn-r-warn'));
    $pfoiz = $tt->kutilgan ? round($tt->belgilangan / $tt->kutilgan * 100) : 0;

    // Ustunlar
    $c_yoq = $darssiz
        ? html_writer::tag('span', $t('tn_darsyoq'), ['class' => 'tn-col tn-off'])
        : html_writer::tag('span',
            html_writer::tag('span', $t('tn_th_yoqlama'), ['class' => 'l'])
            . html_writer::tag('span', $tt->belgilangan . ' / ' . $tt->kutilgan,
                ['class' => $hech ? 'tn-num-bad' : ''])
            . html_writer::tag('span', html_writer::tag('i', '',
                ['style' => 'width:' . $pfoiz . '%']),
                ['class' => 'tn-mini' . ($toliq ? '' : ' part')]),
            ['class' => 'tn-col']);
    $c_kel = html_writer::tag('span',
        html_writer::tag('span', $t('tn_th_kelmadi'), ['class' => 'l'])
        . ($darssiz ? '—' : html_writer::tag('span', (string) $tt->kelmadi,
            ['class' => $tt->kelmadi ? 'tn-num-bad' : 'tn-num-ok'])),
        ['class' => 'tn-col']);
    $c_his = html_writer::tag('span',
        html_writer::tag('span', $t('tn_th_hisobot'), ['class' => 'l'])
        . ($darssiz ? '—' : html_writer::tag('span',
            $tt->hisobot_bor . ' / ' . $tt->hisobot_kerak,
            ['class' => $tt->hisobot_bor >= $tt->hisobot_kerak ? '' : 'tn-num-bad'])),
        ['class' => 'tn-col tn-hide']);
    $c_ota = html_writer::tag('span',
        html_writer::tag('span', $t('tn_th_otaona'), ['class' => 'l'])
        . (string) $tt->suhbat, ['class' => 'tn-col tn-hide']);

    // Sinf-sinf tafsilot
    $panel = '';
    foreach ($tt->guruhlar as $gr) {
        $tepa = html_writer::tag('span', s($gr->nom), ['class' => 'tn-grp-nom']);
        $tepa .= !$gr->darsbor ? $pill($t('tn_darsyoq'), 'x')
            : $pill($t('tn_belgilangan_n',
                (object) ['a' => $gr->belgilangan, 'b' => $gr->jami]),
                $gr->belgilangan >= $gr->jami ? 'ok' : 'bad');

        // Holat bo'yicha guruhlangan ISMLAR
        $guruh = ['kelmadi' => [], 'kechikdi' => [], 'sababli' => []];
        foreach ($gr->yoq as $o) {
            if (isset($guruh[$o->holat])) {
                $guruh[$o->holat][] = html_writer::tag('span',
                    s($o->ism) . ($o->izoh !== ''
                        ? html_writer::tag('span', ' · ' . s($o->izoh), ['class' => 'tn-izoh'])
                        : ''),
                    ['class' => 'tn-ism tn-i-' . $o->holat]);
            }
        }
        $qatorlar = '';
        foreach ($guruh as $kod => $ismlar) {
            if ($ismlar) {
                $qatorlar .= html_writer::div(
                    html_writer::tag('b', $t('tut_h_' . $kod))
                    . html_writer::tag('span', implode('', $ismlar)),
                    'tn-qator tn-q-' . $kod);
            }
        }
        if ($gr->belgilanmagan) {
            $qatorlar .= html_writer::div(
                html_writer::tag('b', $t('tn_belgilanmagan'))
                . html_writer::tag('span', implode('', array_map(
                    fn($i) => html_writer::tag('span', s($i), ['class' => 'tn-ism tn-i-yoq']),
                    $gr->belgilanmagan))),
                'tn-qator tn-q-yoq');
        }
        if ($qatorlar === '' && $gr->darsbor && $gr->belgilangan) {
            $qatorlar = html_writer::div('✓ ' . $t('tn_hammasi_keldi'), 'tn-hamma');
        }
        if ($gr->darsbor) {
            $qatorlar .= $gr->hisobot !== ''
                ? html_writer::div('📝 ' . s($gr->hisobot), 'tn-hisobot')
                : html_writer::div($t('tn_hisobot_yoq'), 'tn-hisobot yoq');
        }
        $panel .= html_writer::div(
            html_writer::div($tepa, 'tn-grp-top') . $qatorlar, 'tn-grp');
    }

    $kim = html_writer::tag('span',
        html_writer::tag('span',
            s(core_text::strtoupper(core_text::substr(trim($tt->nom), 0, 1))),
            ['class' => 'tzc-ava'])
        . html_writer::tag('span',
            html_writer::tag('b', s($tt->nom))
            . html_writer::tag('span', implode(' · ',
                array_map(fn($x) => s($x->nom), $tt->guruhlar))),
            []),
        ['class' => 'tn-kim']);

    echo html_writer::tag('details',
        html_writer::tag('summary',
            $kim . $c_yoq . $c_kel . $c_his . $c_ota
            . html_writer::tag('span', '›', ['class' => 'tn-chev']),
            ['class' => 'tn-row ' . $holatcls])
        . html_writer::div($panel, 'tn-panel'),
        ['class' => 'tn-det']);
}
echo html_writer::end_div();   // tn-card
echo html_writer::end_div();   // chap ustun

// ====================================================== O'NG: suhbatlar lentasi
$ismlar = ish::ismlar(array_merge(
    array_map(fn($x) => (int) $x->tutorid, $d['suhbatlar']),
    array_map(fn($x) => (int) $x->studentuserid, $d['suhbatlar'])));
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
                . ($sh->groupkey ? s($sh->groupkey) . ' · ' : '')
                . s((string) $sh->xulosa)),
            ['class' => 'tn-fbody']),
        'tn-fitem');
}
echo html_writer::start_div('tn-feed');
echo html_writer::start_div('tn-card');
echo html_writer::div(html_writer::tag('h3', $t('tn_k_suhbat'))
    . html_writer::tag('span', (string) count($d['suhbatlar']),
        ['class' => 'tzc-pill tzc-p-info', 'style' => 'margin-left:auto']),
    'tn-head');
echo $feed !== ''
    ? html_writer::div($feed, '', ['style' => 'padding:4px 16px 12px'])
    : html_writer::div($t('tn_suhbat_yoq'), 'tzc-sub', ['style' => 'padding:14px 16px']);
echo html_writer::end_div();   // tn-card
echo html_writer::end_div();   // tn-feed

echo html_writer::end_div();   // tn-wrap

echo html_writer::end_div();   // .tzc
shell::end();
echo $OUTPUT->footer();
