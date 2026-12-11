<?php
// TURNIKET TAHLILI — direktor dashbordi (dizayn: artifact b01542c3, tasdiqlangan).
//
// KARTA = FILTR: yuqoridagi KPI kartalardan biri bosilsa pastdagi yagona
// ro'yxat o'sha kesimga almashadi (sahifa qayta yuklanmaydi — hamma ro'yxat
// server tomonда chizilib, JS faqat ko'rsatadi). DAVR ikki rejim: KUN
// (istalgan sana — kecha, bugun, kalendar) va OY (o'tgan oylar ham).
//
// Manbalar: local_targetzenit_checkin (turniket) + local_targetzenit_sabab
// (Frappe «Davomat Sabab» nusxasi). FAQAT XODIMLAR (idnumber HR-EMP).

require(__DIR__ . '/../../config.php');

use local_targetzenit\output\shell;
use local_targetzenit\turniket;

require_login();
require_capability('local/targetzenit:viewteachers', context_system::instance());

/** Til satri — qisqartma. */
function tz_kt(string $kalit, $a = null): string {
    return get_string($kalit, 'local_targetzenit', $a);
}

$context = context_system::instance();
$tz = core_date::get_user_timezone_object($USER);
$hozir = new DateTime('now', $tz);
$bugun_iso = $hozir->format('Y-m-d');

$rejim = optional_param('rejim', 'oy', PARAM_ALPHA) === 'kun' ? 'kun' : 'oy';
$yil = optional_param('yil', (int) $hozir->format('Y'), PARAM_INT);
$oy = optional_param('oy', (int) $hozir->format('n'), PARAM_INT);
$yil = max(2026, min($yil, (int) $hozir->format('Y')));
$oy = max(1, min(12, $oy));
$sana_p = optional_param('sana', '', PARAM_RAW_TRIMMED);
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $sana_p)
        || !($sana_dt = DateTime::createFromFormat('Y-m-d', $sana_p, $tz))
        || $sana_p > $bugun_iso) {
    $sana_dt = clone $hozir;
}
$sana_iso = $sana_dt->format('Y-m-d');

$url = new moodle_url('/local/targetzenit/turniket_tahlil.php');
$PAGE->set_url(new moodle_url($url, $rejim === 'kun'
    ? ['rejim' => 'kun', 'sana' => $sana_iso] : ['yil' => $yil, 'oy' => $oy]));
$PAGE->set_context($context);
shell::setup($PAGE, tz_kt('kt_title'));

// =========================================================== MA'LUMOT YIG'ISH
// Har filtr uchun bir xil qator shakli:
//   {userid, ism, chips: [[matn, cls], ...], marta: int|null, bar: [k, m]|null}
$royxat = ['kech' => [], 'erta' => [], 'sababsiz' => [], 'ruxsat' => [],
           'kasal' => [], 'vaqtida' => [], 'hammasi' => []];
$kpi_qiymat = [];   // [kalit => [katta son, izoh]]
$dist = null;       // oy rejimida sabablar taqsimoti

$hm = fn(int $ts) => userdate($ts, '%H:%M', $tz->getName());
$kun_lbl = function (string $iso) {
    return (int) substr($iso, 8, 2) . '/' . (int) substr($iso, 5, 2);
};

if ($rejim === 'oy') {
    $t = turniket::oy_tahlil($yil, $oy, $USER);
    $xodimlar = $t['xodimlar'];
    $ish_kunlari = $t['ish_kunlari'];

    $kech_marta = 0; $erta_marta = 0; $ruxsat_k = 0; $kasal_k = 0;
    $xizmat_k = 0; $sbz_yozgan = 0; $sbz_yozmagan = 0;

    foreach ($xodimlar as $x) {
        $qator = fn(array $chips, $marta = null, $bar = null) => [
            'userid' => $x->userid, 'ism' => $x->ism,
            'chips' => $chips, 'marta' => $marta, 'bar' => $bar];

        // kun -> sabab xaritalari (erta qatoriga sabab chipi qo'shish uchun)
        $ruxsat_kunlar = array_column($x->ruxsat, 'sana');
        $sbz = [];
        foreach ($x->sababsiz as $q) {
            $sbz[$q->sana] = $q->tushuntirish;
        }

        if ($x->kech) {
            $chips = array_map(fn($q) => [$kun_lbl($q->sana) . ' ' . $q->vaqt, 'kech'], $x->kech);
            $royxat['kech'][] = $qator($chips, count($x->kech));
            $kech_marta += count($x->kech);
        }
        if ($x->erta) {
            $chips = array_map(fn($q) => [$kun_lbl($q->sana) . ' ' . $q->vaqt, 'erta'], $x->erta);
            // yonida sababi (bo'lsa): ruxsat / tushuntirish / tushuntirishsiz
            foreach ($x->erta as $q) {
                if (in_array($q->sana, $ruxsat_kunlar, true)) {
                    $chips[] = [tz_kt('kt_c_ruxsat'), 'ok'];
                } else if (($sbz[$q->sana] ?? null) === 'Yozgan') {
                    $chips[] = [tz_kt('kt_c_tyozgan'), 'ok'];
                } else if (isset($sbz[$q->sana])) {
                    $chips[] = [tz_kt('kt_c_tushsiz'), 'erta'];
                } else {
                    $chips[] = [tz_kt('kt_c_syoq'), 'neyt'];
                }
            }
            $royxat['erta'][] = $qator($chips, count($x->erta));
            $erta_marta += count($x->erta);
        }
        if ($x->sababsiz) {
            $chips = array_map(fn($q) => [
                $kun_lbl($q->sana) . ' · ' . ($q->tushuntirish === 'Yozgan'
                    ? tz_kt('kt_c_tushli') : tz_kt('kt_c_tushsiz')),
                $q->tushuntirish === 'Yozgan' ? 'kech' : 'erta'], $x->sababsiz);
            $royxat['sababsiz'][] = $qator($chips, count($x->sababsiz));
            foreach ($x->sababsiz as $q) {
                $q->tushuntirish === 'Yozgan' ? $sbz_yozgan++ : $sbz_yozmagan++;
            }
        }
        if ($x->ruxsat) {
            $chips = array_map(fn($q) => [$kun_lbl($q->sana), 'ok'], $x->ruxsat);
            $royxat['ruxsat'][] = $qator($chips, count($x->ruxsat));
            $ruxsat_k += count($x->ruxsat);
        }
        if ($x->kasal || $x->xizmat) {
            $chips = array_merge(
                array_map(fn($q) => [tz_kt('kt_c_kasal') . ' · ' . $kun_lbl($q->sana), 'info'], $x->kasal),
                array_map(fn($q) => [tz_kt('kt_c_xizmat') . ' · ' . $kun_lbl($q->sana), 'neyt'], $x->xizmat));
            $royxat['kasal'][] = $qator($chips, count($x->kasal) + count($x->xizmat));
            $kasal_k += count($x->kasal);
            $xizmat_k += count($x->xizmat);
        }
        if ($x->kelgan) {
            $royxat['hammasi'][] = $qator([], null, [$x->kelgan, $ish_kunlari]);
        }
    }

    // RAG'BAT REYTINGI — tushunarli ball (0..100):
    //   ball = davomat% − 4×kechikish − 4×sababsiz erta − 12×sababsiz kun
    // Davomat% maxrajidan ruxsat/kasal/xizmat kunlari CHIQARILADI — qonuniy
    // sababli yo'q bo'lgan odam jarima olmasin. Erta ketish jarimasi faqat
    // sababi yozilmagan yoki tushuntirishsiz kunlar uchun.
    foreach ($xodimlar as $x) {
        $qonuniy = count($x->ruxsat) + count($x->kasal) + count($x->xizmat);
        $eff = max(0, $ish_kunlari - $qonuniy);
        if (!$x->kelgan || $eff <= 0) {
            continue;
        }
        $ruxsat_kunlar = array_column($x->ruxsat, 'sana');
        $sbz = [];
        foreach ($x->sababsiz as $q) {
            $sbz[$q->sana] = $q->tushuntirish;
        }
        $erta_j = 0;
        foreach ($x->erta as $q) {
            if (!in_array($q->sana, $ruxsat_kunlar, true)
                    && ($sbz[$q->sana] ?? null) !== 'Yozgan') {
                $erta_j++;
            }
        }
        $ball = (int) round(100 * min(1, $x->kelgan / $eff))
            - 4 * count($x->kech) - 4 * $erta_j - 12 * count($x->sababsiz);
        $royxat['vaqtida'][] = ['userid' => $x->userid, 'ism' => $x->ism,
            'chips' => [], 'marta' => null, 'bar' => null,
            'ball' => max(0, min(100, $ball)),
            'kelgan' => $x->kelgan, 'eff' => $eff,
            'kech' => count($x->kech), 'erta_j' => $erta_j,
            'sbz' => count($x->sababsiz)];
    }
    usort($royxat['vaqtida'], fn($a, $b) => [$b['ball'], $b['kelgan']]
        <=> [$a['ball'], $a['kelgan']]);
    usort($royxat['hammasi'], fn($a, $b) => $b['bar'][0] <=> $a['bar'][0]);

    $kpi_qiymat = [
        'kech' => [$kech_marta, tz_kt('kt_s_xodim', count($royxat['kech']))],
        'erta' => [$erta_marta, tz_kt('kt_s_xodim', count($royxat['erta']))],
        'sababsiz' => [$sbz_yozgan + $sbz_yozmagan, tz_kt('kt_s_tsiz', $sbz_yozmagan)],
        'ruxsat' => [$ruxsat_k, tz_kt('kt_s_kun')],
        'kasal' => [$kasal_k + $xizmat_k, tz_kt('kt_s_kun')],
        'vaqtida' => [$royxat['vaqtida'] ? $royxat['vaqtida'][0]['ball'] : 0,
            $royxat['vaqtida']
                ? tz_kt('kt_s_lider', explode(' ', $royxat['vaqtida'][0]['ism'])[0])
                : tz_kt('kt_s_kun')],
        'hammasi' => [count($royxat['hammasi']), tz_kt('kt_s_ish', $ish_kunlari)],
    ];
    $dist = ['ruxsat' => $ruxsat_k, 'kasal' => $kasal_k, 'xizmat' => $xizmat_k,
             'tyozgan' => $sbz_yozgan, 'tyozmagan' => $sbz_yozmagan];
} else {
    // ------------------------------------------------------------- KUN rejimi
    [$ky, $km, $kk] = array_map('intval', explode('-', $sana_iso));
    $rows = turniket::kun_rows_all($ky, $km, $kk, $USER);
    $sabablar = turniket::kun_sabablar($sana_iso);
    $kun_yakun = $sana_iso < $bugun_iso || (int) $hozir->format('H') >= 18;
    $yakshanba = (int) $sana_dt->format('w') === 0;

    $odam = [];   // idnumber => {userid, ism, birinchi, oxirgi(ev)}
    foreach ($rows as $r) {
        if (!str_starts_with((string) $r->useridnumber, 'HR-EMP')) {
            continue;
        }
        if (!isset($odam[$r->useridnumber])) {
            $odam[$r->useridnumber] = (object) ['userid' => (int) $r->userid,
                'ism' => trim(($r->lastname ?? '') . ' ' . ($r->firstname ?? ''))
                    ?: $r->useridnumber,
                'birinchi' => (int) $r->vaqt];
        }
        $odam[$r->useridnumber]->oxirgi = $r;
    }

    foreach ($odam as $idn => $o) {
        $qator = fn(array $chips, $marta = null) => ['userid' => $o->userid,
            'ism' => $o->ism, 'chips' => $chips, 'marta' => $marta, 'bar' => null];
        $b_hm = $hm($o->birinchi);
        $b_daq = (int) substr($b_hm, 0, 2) * 60 + (int) substr($b_hm, 3, 2);
        $o_hm = $hm((int) $o->oxirgi->vaqt);

        $royxat['hammasi'][] = $qator([['↓ ' . $b_hm, 'ok'],
            [($o->oxirgi->yonalish === 'chiqdi' ? '↑ ' : '↓ ') . $o_hm,
             $o->oxirgi->yonalish === 'chiqdi' ? 'info' : 'ok']]);
        if ($b_daq > 9 * 60) {
            $royxat['kech'][] = $qator([[$b_hm, 'kech']], 1);
        } else {
            $royxat['vaqtida'][] = $qator([[$b_hm, 'ok']]);
        }
        if ($kun_yakun && !$yakshanba && $o->oxirgi->yonalish === 'chiqdi') {
            $o_daq = (int) substr($o_hm, 0, 2) * 60 + (int) substr($o_hm, 3, 2);
            if ($o_daq < 18 * 60) {
                $chips = [[$o_hm, 'erta']];
                $sb = $sabablar[$idn] ?? null;
                if ($sb && $sb->sabab === 'Ruxsat olgan') {
                    $chips[] = [tz_kt('kt_c_ruxsat'), 'ok'];
                } else if ($sb && $sb->sabab === 'Sababsiz') {
                    $chips[] = [$sb->tushuntirish === 'Yozgan'
                        ? tz_kt('kt_c_tyozgan') : tz_kt('kt_c_tushsiz'),
                        $sb->tushuntirish === 'Yozgan' ? 'ok' : 'erta'];
                } else if (!$sb) {
                    $chips[] = [tz_kt('kt_c_syoq'), 'neyt'];
                }
                $royxat['erta'][] = $qator($chips, 1);
            }
        }
    }

    // Sabab qaydlari (shu kun): kelgan-kelmaganidan qat'i nazar ko'rsatiladi
    $sbz_yozmagan = 0;
    foreach ($sabablar as $idn => $sb) {
        $u = $odam[$idn] ?? null;
        $uid = $u->userid ?? (int) ($GLOBALS['DB']->get_field('user', 'id',
            ['idnumber' => $idn, 'deleted' => 0]) ?: 0);
        $ism = $u->ism ?? trim((string) $GLOBALS['DB']->get_field_sql(
            "SELECT " . $GLOBALS['DB']->sql_concat('lastname', "' '", 'firstname')
            . " FROM {user} WHERE idnumber = ? AND deleted = 0", [$idn]) ?: $idn);
        $qator = fn(array $chips) => ['userid' => $uid, 'ism' => $ism,
            'chips' => $chips, 'marta' => null, 'bar' => null];
        switch ($sb->sabab) {
            case 'Ruxsat olgan':
                $royxat['ruxsat'][] = $qator([[tz_kt('kt_c_ruxsat'), 'ok']]);
                break;
            case 'Kasal':
                $royxat['kasal'][] = $qator([[tz_kt('kt_c_kasal'), 'info']]);
                break;
            case 'Xizmatda':
                $royxat['kasal'][] = $qator([[tz_kt('kt_c_xizmat'), 'neyt']]);
                break;
            case 'Sababsiz':
                $yozgan = $sb->tushuntirish === 'Yozgan';
                if (!$yozgan) {
                    $sbz_yozmagan++;
                }
                $royxat['sababsiz'][] = $qator([[
                    $yozgan ? tz_kt('kt_c_tushli') : tz_kt('kt_c_tushsiz'),
                    $yozgan ? 'kech' : 'erta']]);
                break;
        }
    }
    usort($royxat['kech'], fn($a, $b) => strcmp($b['chips'][0][0], $a['chips'][0][0]));

    $kpi_qiymat = [
        'kech' => [count($royxat['kech']), tz_kt('kt_s_kunda')],
        'erta' => [count($royxat['erta']), $kun_yakun ? tz_kt('kt_s_kunda') : tz_kt('kt_s_tugamagan')],
        'sababsiz' => [count($royxat['sababsiz']), tz_kt('kt_s_tsiz', $sbz_yozmagan)],
        'ruxsat' => [count($royxat['ruxsat']), tz_kt('kt_s_kunda')],
        'kasal' => [count($royxat['kasal']), tz_kt('kt_s_kunda')],
        'vaqtida' => [count($royxat['vaqtida']), tz_kt('kt_s_0900')],
        'hammasi' => [count($royxat['hammasi']), tz_kt('kt_s_kunda')],
    ];
}

// har ro'yxat ichi: ism bo'yicha tartib faqat teng bo'lganda — asosiysi soni
foreach (['kech', 'erta', 'sababsiz', 'ruxsat', 'kasal'] as $k) {
    if ($rejim === 'oy') {
        usort($royxat[$k], fn($a, $b) => ($b['marta'] ?? 0) <=> ($a['marta'] ?? 0));
    }
}

// ================================================================== CHIZISH
$oy_nomi = userdate((new DateTime(sprintf('%04d-%02d-15', $yil, $oy), $tz))->getTimestamp(),
    '%B %Y', $tz->getName());
$old_oy = $oy == 1 ? [$yil - 1, 12] : [$yil, $oy - 1];
$kel_oy = $oy == 12 ? [$yil + 1, 1] : [$yil, $oy + 1];
$joriy_oymi = ($yil == (int) $hozir->format('Y') && $oy == (int) $hozir->format('n'));
$old_kun = (clone $sana_dt)->modify('-1 day')->format('Y-m-d');
$kel_kun = (clone $sana_dt)->modify('+1 day')->format('Y-m-d');
$kecha_iso = (clone $hozir)->modify('-1 day')->format('Y-m-d');
$bugunmi_kun = $sana_iso === $bugun_iso;

$seg = html_writer::start_div('tz-ta-seg')
    . html_writer::link(new moodle_url($url, ['rejim' => 'kun', 'sana' => $sana_iso]),
        tz_kt('kt_seg_kun'), ['class' => $rejim === 'kun' ? 'on' : ''])
    . html_writer::link(new moodle_url($url, ['yil' => $yil, 'oy' => $oy]),
        tz_kt('kt_seg_oy'), ['class' => $rejim === 'oy' ? 'on' : ''])
    . html_writer::end_div();

if ($rejim === 'kun') {
    $davr = html_writer::start_div('tz-kc-oynav')
        . html_writer::link(new moodle_url($url, ['rejim' => 'kun', 'sana' => $old_kun]),
            '‹', ['class' => 'tz-kc-nbtn'])
        . html_writer::span(userdate($sana_dt->getTimestamp(), '%d %B, %A', $tz->getName())
            . ($bugunmi_kun ? ' · ' . tz_kt('kc_bugun_lbl') : ''), 'tz-kc-noy')
        . ($bugunmi_kun ? html_writer::span('›', 'tz-kc-nbtn tz-kc-noff')
            : html_writer::link(new moodle_url($url, ['rejim' => 'kun', 'sana' => $kel_kun]),
                '›', ['class' => 'tz-kc-nbtn']))
        . html_writer::empty_tag('input', ['type' => 'date', 'value' => $sana_iso,
            'class' => 'tz-ta-sana', 'max' => $bugun_iso])
        . html_writer::link(new moodle_url($url, ['rejim' => 'kun', 'sana' => $bugun_iso]),
            tz_kt('kt_bugun'), ['class' => 'tz-kc-nbtn' . ($bugunmi_kun ? ' tz-ta-on' : '')])
        . html_writer::link(new moodle_url($url, ['rejim' => 'kun', 'sana' => $kecha_iso]),
            tz_kt('kt_kecha'), ['class' => 'tz-kc-nbtn' . ($sana_iso === $kecha_iso ? ' tz-ta-on' : '')])
        . html_writer::end_div();
} else {
    $davr = html_writer::start_div('tz-kc-oynav')
        . html_writer::link(new moodle_url($url, ['yil' => $old_oy[0], 'oy' => $old_oy[1]]),
            '‹', ['class' => 'tz-kc-nbtn'])
        . html_writer::span($oy_nomi, 'tz-kc-noy')
        . ($joriy_oymi ? html_writer::span('›', 'tz-kc-nbtn tz-kc-noff')
            : html_writer::link(new moodle_url($url, ['yil' => $kel_oy[0], 'oy' => $kel_oy[1]]),
                '›', ['class' => 'tz-kc-nbtn']))
        . html_writer::end_div();
}

echo $OUTPUT->header();
// Rahbariyatga TO'LIQ qobiq (yon menyu = chiqish yo'li) — 2026-12-11.
// Vositalar paneli (segment + davr + kun sahifasiga o'tish) ikkalasida ham.
$kt_tools = $seg . $davr . html_writer::link(
    new moodle_url('/local/targetzenit/kirdi_chiqdi_kun.php',
        $rejim === 'kun' ? ['sana' => $sana_iso] : []),
    tz_kt('kk_title') . ' →', ['class' => 'tz-kc-nbtn']);
if (has_capability('local/targetzenit:viewteachers', context_system::instance())) {
    shell::start_menu('ttahlil', tz_kt('kt_title'), tz_kt('kt_sub'), $kt_tools,
        shell::dir_menu());
} else {
    shell::plain_start(tz_kt('kt_title'), tz_kt('kt_sub'), $kt_tools, 'ttahlil');
}

// ---- KPI (filtr) kartalari
$kpi_meta = [
    'kech' => ['warn', 'kt_k_kech'], 'erta' => ['warn', 'kt_k_erta'],
    'sababsiz' => ['bad', 'kt_k_sbz'], 'ruxsat' => ['ok', 'kt_k_ruxsat'],
    'kasal' => ['info', 'kt_k_kasal'],
    'vaqtida' => ['ok', $rejim === 'oy' ? 'kt_k_reyting' : 'kt_k_vaqtida'],
    'hammasi' => ['', 'kt_k_hammasi'],
];
echo html_writer::start_div('tz-ta-kpis');
foreach ($kpi_meta as $k => [$cls, $satr]) {
    [$v, $sub] = $kpi_qiymat[$k];
    echo html_writer::tag('button',
        html_writer::div(tz_kt($satr), 'l')
        . html_writer::div((string) $v, 'v')
        . html_writer::div($sub, 's'),
        ['class' => trim("tz-ta-kpi $cls") . ($k === 'kech' ? ' on' : ''),
         'data-k' => $k, 'type' => 'button']);
}
echo html_writer::end_div();

// ---- sabablar taqsimoti (faqat oy rejimida, ma'lumot bo'lsa)
if ($dist !== null && array_sum($dist) > 0) {
    $jami = array_sum($dist);
    $ranglar = ['ruxsat' => '#4d9e6c', 'kasal' => '#5b8fc9', 'xizmat' => '#41536e',
                'tyozgan' => '#d9a94e', 'tyozmagan' => '#cf6f6a'];
    $bar = ''; $leg = '';
    foreach ($ranglar as $k => $rang) {
        if (!$dist[$k]) {
            continue;
        }
        $bar .= html_writer::tag('i', '', ['style' => sprintf('width:%.1f%%;background:%s',
            $dist[$k] / $jami * 100, $rang)]);
        $leg .= html_writer::span(html_writer::tag('i', '', ['style' => "background:$rang"])
            . tz_kt('kt_d_' . $k) . ' ' . html_writer::tag('b', (string) $dist[$k]));
    }
    echo html_writer::div(
        html_writer::tag('h2', tz_kt('kt_dist', $oy_nomi))
        . html_writer::div($bar, 'tz-ta-bar')
        . html_writer::div($leg, 'tz-ta-leg'), 'tz-ta-dist');
}

// ---- filtrlangan ro'yxatlar (hammasi chiziladi, JS bittasini ko'rsatadi)
$list_titles = ['kech' => 'kt_b_kech',
    'erta' => $rejim === 'oy' ? 'kt_b_erta_j' : 'kt_b_erta',
    'sababsiz' => $rejim === 'oy' ? 'kt_b_sbz_j' : 'kt_b_sbz',
    'ruxsat' => 'kt_b_ruxsat', 'kasal' => 'kt_b_kasal2',
    'vaqtida' => $rejim === 'oy' ? 'kt_b_reyting' : 'kt_b_vaqtida2',
    'hammasi' => 'kt_b_hammasi'];

echo html_writer::start_div('tz-ta-list');
echo html_writer::start_div('tz-ta-lhead');
echo html_writer::tag('h2', '', ['id' => 'tz-ta-title']);
echo html_writer::span('', 'tz-ta-lsoni');
echo html_writer::tag('span', '', ['class' => 'tz-ta-sp']);
echo html_writer::empty_tag('input', ['type' => 'text', 'class' => 'tz-ta-q',
    'placeholder' => tz_kt('kk_qidiruv')]);
echo html_writer::end_div();

// Umumiy qator chizg'ichi (reyting bo'lmagan ro'yxatlar uchun pastda ishlatiladi)
foreach ($royxat as $k => $items) {
    echo html_writer::start_div('tz-ta-body', ['data-l' => $k,
        'data-title' => tz_kt($list_titles[$k]), 'data-soni' => count($items), 'hidden' => 'hidden']);
    if (!$items) {
        echo html_writer::div(tz_kt('kt_hech_kim'), 'tz-ta-bosh');
    }

    // ---- REYTING ko'rinishi (oy rejimida 'vaqtida' kartasi): podium + o'rinlar
    if ($items && isset($items[0]['ball'])) {
        echo html_writer::div(tz_kt('kt_r_formula'), 'tz-ta-formula');
        $bosh_harf_ol = function (string $ism): string {
            $h = '';
            foreach (array_slice(preg_split('/\s+/', trim($ism)), 0, 2) as $soz) {
                $h .= core_text::strtoupper(core_text::substr($soz, 0, 1));
            }
            return $h;
        };
        $link_ol = fn($it, $matn) => $it['userid'] > 0
            ? html_writer::link(new moodle_url('/local/targetzenit/kirdi_chiqdi.php',
                ['userid' => $it['userid'], 'yil' => $yil, 'oy' => $oy]), $matn)
            : $matn;
        $chip_ol = function ($it) {
            $c = html_writer::span(tz_kt('kt_dav', (object) ['k' => $it['kelgan'],
                'm' => $it['eff']]), 'tz-ta-chip ok');
            if ($it['kech']) {
                $c .= html_writer::span($it['kech'] . '× ' . tz_kt('kt_r_kech'), 'tz-ta-chip kech');
            }
            if ($it['erta_j']) {
                $c .= html_writer::span($it['erta_j'] . '× ' . tz_kt('kt_r_erta'), 'tz-ta-chip erta');
            }
            if ($it['sbz']) {
                $c .= html_writer::span($it['sbz'] . '× ' . tz_kt('kt_k_sbz'), 'tz-ta-chip erta');
            }
            if (!$it['kech'] && !$it['erta_j'] && !$it['sbz']) {
                $c .= html_writer::span(tz_kt('kt_r_toza'), 'tz-ta-chip ok');
            }
            return $c;
        };

        // Podium: 2-1-3 tartibida (g'olib o'rtada, balandroq)
        $top = array_slice($items, 0, 3);
        $tartib = count($top) === 3 ? [1, 0, 2] : (count($top) === 2 ? [1, 0] : [0]);
        echo html_writer::start_div('tz-ta-podium');
        foreach ($tartib as $idx) {
            $it = $top[$idx];
            $orn = $idx + 1;
            echo html_writer::div(
                html_writer::div(['🥇', '🥈', '🥉'][$idx], 'medal')
                . html_writer::div($bosh_harf_ol($it['ism']), 'av')
                . html_writer::div($link_ol($it, s($it['ism'])), 'ism')
                . html_writer::div((string) $it['ball'], 'ball')
                . html_writer::div($chip_ol($it), 'chips'),
                'tz-ta-pod p' . $orn);
        }
        echo html_writer::end_div();

        // 4-o'rindan boshlab qatorlar
        $orn = 3;
        foreach (array_slice($items, 3) as $it) {
            $orn++;
            echo html_writer::div(
                html_writer::div((string) $orn, 'tz-ta-orn')
                . html_writer::div($bosh_harf_ol($it['ism']), 'tz-ta-av')
                . html_writer::div(html_writer::div($link_ol($it, s($it['ism'])), 'tz-ta-ism')
                    . html_writer::div($chip_ol($it), 'tz-ta-rchips'), 'tz-ta-kim')
                . html_writer::div(
                    html_writer::span(html_writer::tag('i', '', ['data-w' => $it['ball'] . '%']), 't')
                    . html_writer::span((string) $it['ball'], 'b'), 'tz-ta-ballbar'),
                'tz-ta-row', ['data-ism' => core_text::strtolower($it['ism'])]);
        }
        echo html_writer::end_div();
        continue;
    }

    // ---- JAZO reytingi (oy rejimida erta/sababsiz): o'rin + qizil jarima chizig'i.
    // Medal/podium YO'Q — bu rag'bat emas; ro'yxat jiddiy, eng ko'pi tepada.
    $jazomi = $rejim === 'oy' && in_array($k, ['erta', 'sababsiz'], true) && $items;
    if ($jazomi) {
        echo html_writer::div(tz_kt($k === 'erta' ? 'kt_j_erta_izoh' : 'kt_j_sbz_izoh'),
            'tz-ta-formula jazo');
        $jmax = max(1, $items[0]['marta'] ?? 1);
        $orn = 0;
        foreach ($items as $it) {
            $orn++;
            $ism = s($it['ism']);
            $link = $it['userid'] > 0
                ? html_writer::link(new moodle_url('/local/targetzenit/kirdi_chiqdi.php',
                    ['userid' => $it['userid'], 'yil' => $yil, 'oy' => $oy]), $ism)
                : $ism;
            $bosh_harf = '';
            foreach (array_slice(preg_split('/\s+/', trim($it['ism'])), 0, 2) as $soz) {
                $bosh_harf .= core_text::strtoupper(core_text::substr($soz, 0, 1));
            }
            $chips = implode('', array_map(
                fn($c) => html_writer::span(s($c[0]), 'tz-ta-chip ' . $c[1]), $it['chips']));
            echo html_writer::div(
                html_writer::div((string) $orn, 'tz-ta-orn jazo' . ($orn <= 3 ? ' top' : ''))
                . html_writer::div($bosh_harf, 'tz-ta-av')
                . html_writer::div(html_writer::div($link, 'tz-ta-ism')
                    . html_writer::div($chips, 'tz-ta-rchips'), 'tz-ta-kim')
                . html_writer::div(
                    html_writer::span(html_writer::tag('i', '', ['data-w' =>
                        (int) round(($it['marta'] ?? 0) / $jmax * 100) . '%']), 't')
                    . html_writer::span((string) ($it['marta'] ?? 0), 'b'),
                    'tz-ta-ballbar jazo'),
                'tz-ta-row', ['data-ism' => core_text::strtolower($it['ism'])]);
        }
        echo html_writer::end_div();
        continue;
    }

    foreach ($items as $it) {
        $ism = s($it['ism']);
        $link = $it['userid'] > 0
            ? html_writer::link(new moodle_url('/local/targetzenit/kirdi_chiqdi.php',
                ['userid' => $it['userid'], 'yil' => $yil, 'oy' => $oy]), $ism)
            : $ism;
        $bosh_harf = '';
        foreach (array_slice(preg_split('/\s+/', trim($it['ism'])), 0, 2) as $soz) {
            $bosh_harf .= core_text::strtoupper(core_text::substr($soz, 0, 1));
        }
        $chips = implode('', array_map(
            fn($c) => html_writer::span(s($c[0]), 'tz-ta-chip ' . $c[1]), $it['chips']));
        $ong = '';
        if ($it['bar']) {
            [$kk2, $mm] = $it['bar'];
            $ong = html_writer::div(
                html_writer::span(html_writer::tag('i', '', ['data-w' =>
                    min(100, (int) round($kk2 / max(1, $mm) * 100)) . '%']), 't')
                . html_writer::span(tz_kt('kt_dav', (object) ['k' => $kk2, 'm' => $mm])),
                'tz-ta-davbar');
        } else if ($it['marta'] !== null) {
            $ong = html_writer::div((string) $it['marta'], 'tz-ta-marta');
        }
        echo html_writer::div(
            html_writer::div($bosh_harf, 'tz-ta-av')
            . html_writer::div(html_writer::div($link, 'tz-ta-ism'), 'tz-ta-kim')
            . html_writer::div($chips, 'tz-ta-chips')
            . $ong,
            'tz-ta-row', ['data-ism' => core_text::strtolower($it['ism'])]);
    }
    echo html_writer::end_div();
}
echo html_writer::end_div();

echo html_writer::div(tz_kt('kt_izoh'), 'tz-kc-izoh');

echo html_writer::script("
(function () {
    var faol = 'kech';
    var q = document.querySelector('.tz-ta-q');
    function chiz() {
        document.querySelectorAll('.tz-ta-kpi').forEach(function (b) {
            b.classList.toggle('on', b.dataset.k === faol);
        });
        document.querySelectorAll('.tz-ta-body').forEach(function (d) {
            var on = d.dataset.l === faol;
            d.hidden = !on;
            if (on) {
                document.getElementById('tz-ta-title').textContent = d.dataset.title;
                document.querySelector('.tz-ta-lsoni').textContent = d.dataset.soni;
                // chiziqlar 0 dan jonli o'sadi
                d.querySelectorAll('i[data-w]').forEach(function (i) {
                    i.style.width = '0';
                    requestAnimationFrame(function () {
                        requestAnimationFrame(function () { i.style.width = i.dataset.w; });
                    });
                });
            }
        });
        qidir();
    }
    function qidir() {
        var m = (q && q.value || '').toLowerCase();
        document.querySelectorAll('.tz-ta-body:not([hidden]) .tz-ta-row').forEach(function (r) {
            r.style.display = !m || r.dataset.ism.indexOf(m) !== -1 ? '' : 'none';
        });
    }
    document.querySelectorAll('.tz-ta-kpi').forEach(function (b) {
        b.addEventListener('click', function () { faol = b.dataset.k; chiz(); });
    });
    if (q) { q.addEventListener('input', qidir); }
    var sana = document.querySelector('.tz-ta-sana');
    if (sana) {
        sana.addEventListener('change', function () {
            if (sana.value) {
                window.location = M.cfg.wwwroot
                    + '/local/targetzenit/turniket_tahlil.php?rejim=kun&sana=' + sana.value;
            }
        });
    }
    chiz();
})();
");

if (has_capability('local/targetzenit:viewteachers', context_system::instance())) {
    shell::end();
} else {
    shell::plain_end();
}
echo $OUTPUT->footer();
