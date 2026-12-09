<?php
// TURNIKET TAHLILI — direktor uchun OYLIK intizom manzarasi (kunlik emas).
//
// Kim kech keladi, kim erta ketadi, kim javob so'ragan, kim sababsiz
// kelmagan (tushuntirish yozgan/yozmagan) — va rag'bat uchun: doim o'z
// vaqtida kelganlar, oyni qoldirmasdan ishlaganlar.
//
// Manbalar: local_targetzenit_checkin (turniket) + local_targetzenit_sabab
// (Frappe «Davomat Sabab» nusxasi, push_sabab orqali). FAQAT XODIMLAR.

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

$yil = optional_param('yil', (int) $hozir->format('Y'), PARAM_INT);
$oy = optional_param('oy', (int) $hozir->format('n'), PARAM_INT);
$yil = max(2026, min($yil, (int) $hozir->format('Y')));
$oy = max(1, min(12, $oy));
$joriy_oymi = ($yil == (int) $hozir->format('Y') && $oy == (int) $hozir->format('n'));

$url = new moodle_url('/local/targetzenit/turniket_tahlil.php');
$PAGE->set_url(new moodle_url($url, ['yil' => $yil, 'oy' => $oy]));
$PAGE->set_context($context);
shell::setup($PAGE, tz_kt('kt_title'));

$t = turniket::oy_tahlil($yil, $oy, $USER);
$xodimlar = $t['xodimlar'];
$ish_kunlari = $t['ish_kunlari'];

// ------------------------------------------------------------------ sarlavha
$oy_nomi = userdate((new DateTime(sprintf('%04d-%02d-15', $yil, $oy), $tz))->getTimestamp(),
    '%B %Y', $tz->getName());
$old = $oy == 1 ? [$yil - 1, 12] : [$yil, $oy - 1];
$kel = $oy == 12 ? [$yil + 1, 1] : [$yil, $oy + 1];
$navurl = fn(array $yo) => (new moodle_url($url, ['yil' => $yo[0], 'oy' => $yo[1]]))->out(false);
$tools = html_writer::start_div('tz-kc-oynav')
    . html_writer::link($navurl($old), '‹', ['class' => 'tz-kc-nbtn'])
    . html_writer::span($oy_nomi, 'tz-kc-noy')
    . ($joriy_oymi
        ? html_writer::span('›', 'tz-kc-nbtn tz-kc-noff')
        : html_writer::link($navurl($kel), '›', ['class' => 'tz-kc-nbtn']))
    . html_writer::link(new moodle_url('/local/targetzenit/kirdi_chiqdi_kun.php'),
        tz_kt('kk_title'), ['class' => 'tz-kc-nbtn'])
    . html_writer::end_div();

echo $OUTPUT->header();
shell::plain_start(tz_kt('kt_title'), tz_kt('kt_sub'), $tools);

// ------------------------------------------------------------ yig'ish
$ism_link = function ($x) {
    $ism = s($x->ism);
    return $x->userid > 0
        ? html_writer::link(new moodle_url('/local/targetzenit/kirdi_chiqdi.php',
            ['userid' => $x->userid, 'yil' => $GLOBALS['yil'], 'oy' => $GLOBALS['oy']]), $ism)
        : $ism;
};
$kun_chip = function (string $sana, string $qoshimcha = '', string $cls = '') {
    $kun = (int) substr($sana, 8, 2);
    $oy_q = (int) substr($sana, 5, 2);
    return html_writer::span($kun . '/' . $oy_q . ($qoshimcha !== '' ? ' ' . $qoshimcha : ''),
        trim('tz-kt-chip ' . $cls));
};

$kech_jami = 0; $erta_jami = 0; $ruxsat_jami = 0; $kasal_jami = 0;
$xizmat_jami = 0; $sbz_yozgan = 0; $sbz_yozmagan = 0;
foreach ($xodimlar as $x) {
    $kech_jami += count($x->kech);
    $erta_jami += count($x->erta);
    $ruxsat_jami += count($x->ruxsat);
    $kasal_jami += count($x->kasal);
    $xizmat_jami += count($x->xizmat);
    foreach ($x->sababsiz as $q) {
        if ($q->tushuntirish === 'Yozgan') {
            $sbz_yozgan++;
        } else {
            $sbz_yozmagan++;
        }
    }
}

// Rag'bat ro'yxatlari. Chegara oyning O'TGAN qismiga nisbatan — aks holda
// oy boshida (masalan 9-sanada) hech kim mezondan o'tmay, ro'yxat doim
// bo'sh turardi.
$vaqtida_chegara = max(3, (int) floor($ish_kunlari * 0.8));
$vaqtida = array_filter($xodimlar,
    fn($x) => $x->kelgan >= $vaqtida_chegara && !count($x->kech));
uasort($vaqtida, fn($a, $b) => $b->kelgan <=> $a->kelgan);
$toliq_chegara = max(1, (int) floor($ish_kunlari * 0.9));
$toliq = array_filter($xodimlar, fn($x) => $x->kelgan >= $toliq_chegara
    && !count($x->sababsiz) && !count($x->ruxsat) && !count($x->kasal) && !count($x->xizmat));
uasort($toliq, fn($a, $b) => $b->kelgan <=> $a->kelgan);

// --------------------------------------------------------------------- pills
$pill = fn(string $matn, string $cls = '') =>
    html_writer::span($matn, trim('tz-kk-pill ' . $cls));
echo html_writer::div(
    $pill(tz_kt('kt_p_ish', $ish_kunlari))
    . $pill(tz_kt('kt_p_kech', $kech_jami), $kech_jami ? 'warn' : '')
    . $pill(tz_kt('kt_p_erta', $erta_jami), $erta_jami ? 'warn' : '')
    . $pill(tz_kt('kt_p_ruxsat', $ruxsat_jami), 'ok')
    . $pill(tz_kt('kt_p_kasal', $kasal_jami))
    . $pill(tz_kt('kt_p_xizmat', $xizmat_jami))
    . $pill(tz_kt('kt_p_sbz', (object) ['yozgan' => $sbz_yozgan, 'yozmagan' => $sbz_yozmagan]),
        $sbz_yozmagan ? 'bad' : ''),
    'tz-kk-pills');

/**
 * Bitta bo'lim kartasi: sarlavha + (xodim, soni, kun chiplari) jadvali.
 *
 * @param array $items [{x, soni, chips(html)}] — soni bo'yicha kamayib
 */
function tz_kt_bolim(string $sarlavha, string $cls, array $items, string $bosh): void {
    echo html_writer::start_div("tz-kt-card $cls");
    echo html_writer::tag('h2', $sarlavha
        . html_writer::span((string) count($items), 'tz-kt-soni'), ['class' => 'tz-kt-h2']);
    if (!$items) {
        echo html_writer::div($bosh, 'tz-kt-bosh');
    } else {
        echo html_writer::start_tag('table', ['class' => 'tz-kt-tbl']);
        foreach ($items as $it) {
            echo html_writer::tag('tr',
                html_writer::tag('td', $it['ism'], ['class' => 'ism'])
                . html_writer::tag('td', html_writer::tag('b', (string) $it['soni']),
                    ['class' => 'soni'])
                . html_writer::tag('td', $it['chips'], ['class' => 'chips']));
        }
        echo html_writer::end_tag('table');
    }
    echo html_writer::end_div();
}

/** Ro'yxat tuzish yordamchisi: filtr+sort+chips. */
function tz_kt_royxat(array $xodimlar, callable $olish, callable $chips,
                      callable $ismlink): array {
    $items = [];
    foreach ($xodimlar as $x) {
        $qatorlar = $olish($x);
        if (!$qatorlar) {
            continue;
        }
        $items[] = ['ism' => $ismlink($x), 'soni' => count($qatorlar),
            'chips' => $chips($qatorlar)];
    }
    usort($items, fn($a, $b) => $b['soni'] <=> $a['soni']);
    return $items;
}

$vaqt_chips = fn(array $qs, string $cls) => implode(' ',
    array_map(fn($q) => $kun_chip($q->sana, $q->vaqt ?? '', $cls), $qs));
$sana_chips = fn(array $qs, string $cls) => implode(' ',
    array_map(fn($q) => $kun_chip($q->sana, '', $cls), $qs));

echo html_writer::start_div('tz-kt-grid');

// Intizomiy bo'limlar
tz_kt_bolim(tz_kt('kt_b_kech'), 'warn', tz_kt_royxat($xodimlar,
    fn($x) => $x->kech, fn($qs) => $vaqt_chips($qs, 'kech'), $ism_link),
    tz_kt('kt_hech_kim'));
tz_kt_bolim(tz_kt('kt_b_erta'), 'warn', tz_kt_royxat($xodimlar,
    fn($x) => $x->erta, fn($qs) => $vaqt_chips($qs, 'erta'), $ism_link),
    tz_kt('kt_hech_kim'));
tz_kt_bolim(tz_kt('kt_b_sbz'), 'bad', tz_kt_royxat($xodimlar,
    fn($x) => $x->sababsiz,
    fn($qs) => implode(' ', array_map(fn($q) => $kun_chip($q->sana,
        $q->tushuntirish === 'Yozgan' ? tz_kt('kt_yozgan') : tz_kt('kt_yozmagan'),
        $q->tushuntirish === 'Yozgan' ? 'yozgan' : 'yozmagan'), $qs)), $ism_link),
    tz_kt('kt_hech_kim'));
tz_kt_bolim(tz_kt('kt_b_ruxsat'), 'ok', tz_kt_royxat($xodimlar,
    fn($x) => $x->ruxsat, fn($qs) => $sana_chips($qs, 'ruxsat'), $ism_link),
    tz_kt('kt_hech_kim'));
tz_kt_bolim(tz_kt('kt_b_kasal'), '', tz_kt_royxat($xodimlar,
    fn($x) => $x->kasal, fn($qs) => $sana_chips($qs, 'kasal'), $ism_link),
    tz_kt('kt_hech_kim'));
tz_kt_bolim(tz_kt('kt_b_xizmat'), '', tz_kt_royxat($xodimlar,
    fn($x) => $x->xizmat, fn($qs) => $sana_chips($qs, 'xizmat'), $ism_link),
    tz_kt('kt_hech_kim'));
tz_kt_bolim(tz_kt('kt_b_kelmay_yozgan'), '', tz_kt_royxat($xodimlar,
    fn($x) => $x->kelmasdan_yozgan, fn($qs) => $sana_chips($qs, 'yozgan'), $ism_link),
    tz_kt('kt_hech_kim'));
tz_kt_bolim(tz_kt('kt_b_erta_yozgan'), '', tz_kt_royxat($xodimlar,
    fn($x) => $x->erta_yozgan, fn($qs) => $sana_chips($qs, 'yozgan'), $ism_link),
    tz_kt('kt_hech_kim'));

// Rag'bat bo'limlari
$vaqtida_items = array_map(fn($x) => ['ism' => $ism_link($x), 'soni' => $x->kelgan,
    'chips' => html_writer::span(tz_kt('kt_kun_soni', $x->kelgan), 'tz-kt-chip ruxsat')],
    array_values($vaqtida));
tz_kt_bolim(tz_kt('kt_b_vaqtida', $vaqtida_chegara), 'ragbat', $vaqtida_items,
    tz_kt('kt_hech_kim_hali'));

$toliq_items = array_map(fn($x) => ['ism' => $ism_link($x), 'soni' => $x->kelgan,
    'chips' => html_writer::span(tz_kt('kt_kun_soni', $x->kelgan), 'tz-kt-chip ruxsat')],
    array_values($toliq));
tz_kt_bolim(tz_kt('kt_b_toliq', $toliq_chegara), 'ragbat', $toliq_items,
    tz_kt('kt_hech_kim_hali'));

echo html_writer::end_div();

echo html_writer::div(tz_kt('kt_izoh'), 'tz-kc-izoh');

shell::plain_end();
echo $OUTPUT->footer();
