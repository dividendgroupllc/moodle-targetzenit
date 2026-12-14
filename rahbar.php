<?php
// RAHBAR ISH STOLI — CEO va viewteachers'siz rahbariyat uchun bosh sahifa.
//
// NEGA KERAK (2026-12-11 shikoyati): CEO'da dars yo'q, shuning uchun
// bosh.php uni /my ga haydardi va u bo'm-bo'sh Moodle dashboardini ko'rardi.
// Direktorda `direktor.php` bor, o'qituvchida `bosh.php`, tutorda `tutor.php`,
// psixologda `psixolog.php` — CEO'da esa hech narsa yo'q edi. Bu sahifa uning
// kundalik kirish nuqtasi: topshiriqlar, murojaatlar, xavotirlar,
// uchrashuvlar va e'lonlar BITTA ekranda + tezkor amallar.

require(__DIR__ . '/../../config.php');

use local_targetzenit\chat;
use local_targetzenit\elon;
use local_targetzenit\ish;
use local_targetzenit\murojaat;
use local_targetzenit\output\shell;
use local_targetzenit\xavotir;

require_login();
$context = context_system::instance();
$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/targetzenit/rahbar.php'));

$men = (int) $USER->id;
// Faqat rahbariyat (zavuch+). Direktor o'z panelida ishlaydi — lekin bu
// sahifa unga ham ochiq (aloqa yig'masi sifatida foydali).
if (!ish::hammasi_mumkin($men)) {
    redirect(new moodle_url('/my/'));
}

$t = fn(string $k, $a = null) => get_string($k, 'local_targetzenit', $a);
shell::setup($PAGE, $t('rah_panel'));
echo $OUTPUT->header();

$soat = (int) date('H');
$salom = $soat < 12 ? 'dir_morning' : ($soat < 18 ? 'dir_afternoon' : 'dir_evening');
$tezkor = html_writer::link(new moodle_url('/local/targetzenit/ish_yangi.php'),
        '＋ ' . $t('ii_yangi'), ['class' => 'tzc-cta', 'style' => 'margin-left:0'])
    . ' ' . html_writer::link(new moodle_url('/local/targetzenit/elon.php'),
        '📢 ' . $t('elon_new'), ['class' => 'tzc-chip'])
    . ' ' . html_writer::link(new moodle_url('/local/targetzenit/muloqot.php'),
        '💬 ' . $t('chat_nav'), ['class' => 'tzc-chip']);

shell::start_menu('bosh', $t($salom, $USER->firstname), $t('rah_sub'), $tezkor,
    has_capability('local/targetzenit:viewteachers', $context)
        ? shell::dir_menu() : shell::rahbar_lite_menu());

echo html_writer::empty_tag('link', ['rel' => 'stylesheet',
    'href' => 'https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700;800&display=swap']);
echo html_writer::start_div('tzc');

// ------------------------------------------------------------- KPI qatori
global $DB;
$menga = ish::menga($men, 'ochiq');
$kech = count(ish::menga($men, 'kechikkan'));
$tasdiq = $DB->count_records_sql("
    SELECT COUNT(1) FROM {local_targetzenit_ish_ijro} ij
      JOIN {local_targetzenit_ish} i ON i.id = ij.ishid
     WHERE ij.holat = 'bajarildi'
       AND (ij.tasdiqlovchiid = :u1 OR (ij.tasdiqlovchiid = 0 AND i.beruvchiid = :u2))",
    ['u1' => $men, 'u2' => $men]);
$mstat = murojaat::rahbarmi() ? murojaat::stats() : ['ochiq' => 0, 'korilmagan' => 0];
$xstat = xavotir::stats($men);

$kpi = fn(string $lab, $num, string $cls = '', string $url = '') => html_writer::link(
    new moodle_url($url ?: '/local/targetzenit/rahbar.php'),
    html_writer::div(s($lab), 'l') . html_writer::div((string) $num, 'n'),
    ['class' => 'tzc-kpi' . ($cls ? ' ' . $cls : ''),
     'style' => 'text-decoration:none;color:inherit;display:block']);
echo html_writer::div(
    $kpi($t('ii_k_menga'), count($menga), $kech ? 'bad' : '',
        '/local/targetzenit/ishlarim.php')
    . $kpi($t('ii_k_tasdiq'), $tasdiq, $tasdiq ? 'warn' : '',
        '/local/targetzenit/ishlarim.php?tab=bergan')
    . $kpi($t('mur_k_unseen'), (int) ($mstat['korilmagan'] ?? 0),
        !empty($mstat['korilmagan']) ? 'warn' : '', '/local/targetzenit/murojaat.php')
    . $kpi($t('xv_panel'), (int) $xstat['ochiq'], $xstat['kechikkan'] ? 'bad' : '',
        '/local/targetzenit/xavotirlar.php'),
    'tzc-kpis');

// Yordamchilar
$ava = fn(string $ism) => html_writer::tag('span',
    s(core_text::strtoupper(core_text::substr(trim($ism), 0, 1))), ['class' => 'tzc-ava s']);
$pill = fn(string $m, string $tur) => html_writer::tag('span', s($m),
    ['class' => 'tzc-pill tzc-p-' . $tur]);
$blok = fn(string $sarlavha, string $ichi, string $havola = '', string $hnom = '') =>
    html_writer::div(
        html_writer::div($sarlavha . ($havola !== ''
            ? html_writer::link(new moodle_url($havola), $hnom . ' →',
                ['style' => 'margin-left:auto;font-size:11px']) : ''), 'tzc-l')
        . ($ichi !== '' ? $ichi : html_writer::div(
            get_string('ii_bosh', 'local_targetzenit'), 'tzc-sub')),
        'tzc-blok');

echo html_writer::start_div('tzc-rec', ['style' => 'grid-template-columns:1fr 1fr']);

// =============================== CHAP: topshiriqlar + xavotirlar
echo html_writer::start_div('tzc-meta');

$ichi = '';
$ismlar = ish::ismlar(array_map(fn($r) => (int) $r->beruvchiid, $menga));
foreach (array_slice($menga, 0, 5) as $ij) {
    [$mb, $mcls] = ish::muddat_badge((int) $ij->muddat, true);
    $ichi .= html_writer::link(
        new moodle_url('/local/targetzenit/ish.php',
            ['id' => $ij->ishid, 'ijro' => $ij->id]),
        html_writer::tag('span', s($ij->sarlavha), ['class' => 't'])
        . html_writer::tag('span', $t('ii_kimdan') . ': '
            . s($ismlar[(int) $ij->beruvchiid] ?? '—'), ['class' => 'm'])
        . $pill($mb, $mcls ?: 'x'),
        ['class' => 'tzc-row', 'style' => 'display:block']);
}
echo $blok($t('ii_tab_menga'), $ichi, '/local/targetzenit/ishlarim.php', $t('ii_panel'));

$ichi = '';
$xrows = array_slice(xavotir::royxat($men, 'hammasi', 'ochiq'), 0, 5);
$xism = ish::ismlar(array_merge(
    array_map(fn($c) => (int) $c->studentuserid, $xrows),
    array_map(fn($c) => (int) $c->masuluserid, $xrows)));
foreach ($xrows as $c) {
    $kechikdi = (int) $c->muddat < time();
    $ichi .= html_writer::link(
        new moodle_url('/local/targetzenit/xcase.php', ['id' => $c->id]),
        html_writer::tag('span', s($xism[(int) $c->studentuserid] ?? $c->sarlavha)
            . ($c->sinf ? ' · ' . s($c->sinf) : ''), ['class' => 't'])
        . html_writer::tag('span', s($c->kategoriya) . ' · '
            . $t('mur_owner') . ': ' . s($xism[(int) $c->masuluserid] ?? '—'),
            ['class' => 'm'])
        . ($kechikdi ? $pill($t('ii_f_kechikkan'), 'bad') : ''),
        ['class' => 'tzc-row' . ($kechikdi ? ' s-bad' : ''), 'style' => 'display:block']);
}
echo $blok($t('xv_panel'), $ichi, '/local/targetzenit/xavotirlar.php', $t('ii_f_hammasi'));
echo html_writer::end_div();

// =============================== O'NG: murojaat + uchrashuv + e'lon
echo html_writer::start_div('tzc-main');

$ichi = '';
if (murojaat::rahbarmi()) {
    foreach (array_slice(murojaat::royxat('ochiq', '', 5), 0, 5) as $m) {
        [$mkod, $mkun] = murojaat::muddat($m);
        $ichi .= html_writer::link(
            new moodle_url('/local/targetzenit/murojaat.php', ['ochiq' => $m->id]),
            html_writer::tag('span', s($m->studentname ?: $m->payername ?: '—')
                . ($m->sinf ? ' · ' . s($m->sinf) : ''), ['class' => 't'])
            . html_writer::tag('span', s(shorten_text((string) $m->matn, 90)),
                ['class' => 'm'])
            . ($mkod === 'kechikdi' ? $pill($t('mur_overdue', $mkun), 'bad')
                : (!$m->korildivaqti ? $pill($t('mur_notseen'), 'warn') : '')),
            ['class' => 'tzc-row' . ($mkod === 'kechikdi' ? ' s-bad' : ''),
             'style' => 'display:block']);
    }
}
echo $blok($t('mur_nav'), $ichi, '/local/targetzenit/murojaat.php', $t('ii_f_hammasi'));

$ichi = '';
foreach (array_slice(chat::uchrashuvlar_hammasi('kelgusi', 50), 0, 4) as $r) {
    $kimlar = $r->chatnom !== '' ? $r->chatnom
        : implode(' ↔ ', array_slice(array_values($r->azolar), 0, 2));
    $ichi .= html_writer::link(
        new moodle_url('/local/targetzenit/muloqot.php',
            ['conv' => (int) $r->conversationid]),
        html_writer::tag('span', s($kimlar), ['class' => 't'])
        . html_writer::tag('span', userdate((int) $r->sana,
            get_string('strftimedaydatetime', 'langconfig'))
            . ((string) $r->joy !== '' ? ' · ' . s($r->joy) : ''), ['class' => 'm'])
        . $pill($t('uchr_' . ($r->holat === 'tasdiq' ? 'tasdiq'
            : ($r->holat === 'bekor' ? 'bekor' : 'kutilmoqda'))),
            $r->holat === 'tasdiq' ? 'ok' : ($r->holat === 'bekor' ? 'x' : 'warn')),
        ['class' => 'tzc-row', 'style' => 'display:block']);
}
echo $blok($t('uchr_panel'), $ichi, '/local/targetzenit/uchrashuvlar.php', $t('ii_f_hammasi'));

$ichi = '';
foreach (array_slice(elon::for_staff($men), 0, 3) as $e) {
    $ichi .= html_writer::div(
        html_writer::tag('span', s($e->sarlavha), ['class' => 't'])
        . html_writer::tag('span', s(shorten_text((string) $e->matn, 90)) . ' · '
            . userdate((int) $e->timecreated, '%d-%B %H:%M'), ['class' => 'm']),
        'tzc-row');
}
echo $blok($t('elon_tab_menga'), $ichi, '/local/targetzenit/elon.php?tab=menga',
    $t('elon_nav'));
echo html_writer::end_div();

echo html_writer::end_div();   // tzc-rec
echo html_writer::end_div();   // .tzc
shell::end();
echo $OUTPUT->footer();
