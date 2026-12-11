<?php
// TURNIKET KUN PANELI — rahbariyat BIR KUNDA HAMMANING kirdi-chiqdisini ko'radi.
//
// Shaxsiy sahifa (kirdi_chiqdi.php) har kimga o'zinikini ko'rsatadi; bu sahifa
// esa `viewteachers` ruxsati borlarga (direktor/ma'mur) butun maktab manzarasi:
// kim kelgan, qachon kirgan-chiqqan, kim kechikkan, kim hali ichkarida.
//
// Ma'lumot `local_targetzenit_checkin` dan — Frappe'ga murojaat yo'q.

require(__DIR__ . '/../../config.php');

use local_targetzenit\output\shell;
use local_targetzenit\turniket;

require_login();
require_capability('local/targetzenit:viewteachers', context_system::instance());

/** Til satri — qisqartma. */
function tz_kk(string $kalit, $a = null): string {
    return get_string($kalit, 'local_targetzenit', $a);
}

/** Daqiqa -> «8 s 05 d». */
function tz_kk_soat(int $daqiqa): string {
    return tz_kk('kc_soatdaq',
        (object) ['s' => intdiv($daqiqa, 60), 'd' => sprintf('%02d', $daqiqa % 60)]);
}

$context = context_system::instance();
$tz = core_date::get_user_timezone_object($USER);
$hozir = new DateTime('now', $tz);

$sana_p = optional_param('sana', '', PARAM_RAW_TRIMMED);   // YYYY-MM-DD
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $sana_p)
        || !($sana_dt = DateTime::createFromFormat('Y-m-d', $sana_p, $tz))) {
    $sana_dt = clone $hozir;
}
$yil = (int) $sana_dt->format('Y');
$oy = (int) $sana_dt->format('n');
$kun = (int) $sana_dt->format('j');
$sana_iso = sprintf('%04d-%02d-%02d', $yil, $oy, $kun);
$bugunmi = ($sana_iso === $hozir->format('Y-m-d'));

$url = new moodle_url('/local/targetzenit/kirdi_chiqdi_kun.php');
$PAGE->set_url(new moodle_url($url, ['sana' => $sana_iso]));
$PAGE->set_context($context);
shell::setup($PAGE, tz_kk('kk_title'));

// ------------------------------------------------------------------ ma'lumot
$rows = turniket::kun_rows_all($yil, $oy, $kun, $USER);

// Odam bo'yicha guruhlash (userid>0 — akkaunt; 0 — idnumber bo'yicha)
$odamlar = [];
foreach ($rows as $r) {
    $kalit = $r->userid > 0 ? "u{$r->userid}" : "n{$r->useridnumber}";
    if (!isset($odamlar[$kalit])) {
        $odamlar[$kalit] = (object) [
            'userid' => (int) $r->userid,
            'idnumber' => $r->useridnumber,
            'ism' => $r->userid > 0
                ? trim($r->lastname . ' ' . $r->firstname)
                : $r->useridnumber,
            'xodim' => str_starts_with((string) $r->useridnumber, 'HR-EMP'),
            'evs' => [],
        ];
    }
    $odamlar[$kalit]->evs[] = $r;
}

$kech_daq = 9 * 60;
foreach ($odamlar as $o) {
    $o->birinchi = (int) $o->evs[0]->vaqt;
    $oxirgi = end($o->evs);
    $o->oxirgi = (int) $oxirgi->vaqt;
    $o->oxirgi_out = $oxirgi->yonalish === 'chiqdi' ? (int) $oxirgi->vaqt : null;
    $o->ichkarida_hozir = $bugunmi && $oxirgi->yonalish !== 'chiqdi';
    $o->birinchi_daq = (int) userdate($o->birinchi, '%H', $tz->getName()) * 60
        + (int) userdate($o->birinchi, '%M', $tz->getName());
    $o->kech = $o->xodim && $o->birinchi_daq > $kech_daq;
    if ($o->oxirgi_out !== null) {
        $o->daq = max(0, intdiv($o->oxirgi_out - $o->birinchi, 60));
    } else if ($o->ichkarida_hozir) {
        $o->daq = max(0, intdiv($hozir->getTimestamp() - $o->birinchi, 60));
    } else {
        $o->daq = null;
    }
}
// Ism bo'yicha tartib
uasort($odamlar, fn($a, $b) => strcoll($a->ism, $b->ism));

$jami = count($odamlar);
$xodim_soni = count(array_filter($odamlar, fn($o) => $o->xodim));
$kech_soni = count(array_filter($odamlar, fn($o) => $o->kech));
$ichkari_soni = count(array_filter($odamlar, fn($o) => $o->ichkarida_hozir));

// ------------------------------------------------------------------- sarlavha
$old_iso = (clone $sana_dt)->modify('-1 day')->format('Y-m-d');
$kel_iso = (clone $sana_dt)->modify('+1 day')->format('Y-m-d');
$sana_lbl = userdate($sana_dt->getTimestamp(), '%d %B, %A', $tz->getName());
$tools = html_writer::start_div('tz-kc-oynav')
    . html_writer::link(new moodle_url($url, ['sana' => $old_iso]), '‹',
        ['class' => 'tz-kc-nbtn'])
    . html_writer::span($sana_lbl . ($bugunmi ? ' · ' . tz_kk('kc_bugun_lbl') : ''),
        'tz-kc-noy')
    . ($bugunmi
        ? html_writer::span('›', 'tz-kc-nbtn tz-kc-noff')
        : html_writer::link(new moodle_url($url, ['sana' => $kel_iso]), '›',
            ['class' => 'tz-kc-nbtn']))
    . html_writer::empty_tag('input', ['type' => 'date', 'value' => $sana_iso,
        'class' => 'tz-kk-sana', 'max' => $hozir->format('Y-m-d')])
    . html_writer::end_div();

echo $OUTPUT->header();
// Rahbariyatga TO'LIQ qobiq (yon menyu = chiqish yo'li); plain faqat
// menyusiz rollarga (2026-12-11: direktor boshi berk qolardi).
if (has_capability('local/targetzenit:viewteachers', context_system::instance())) {
    shell::start_menu('tkun', tz_kk('kk_title'), tz_kk('kk_sub'), $tools,
        shell::dir_menu());
} else {
    shell::plain_start(tz_kk('kk_title'), tz_kk('kk_sub'), $tools, 'tkun');
}

// --------------------------------------------------------------------- pills
$pill = fn(string $matn, string $cls = '') =>
    html_writer::span($matn, trim('tz-kk-pill ' . $cls));
echo html_writer::div(
    $pill(tz_kk('kk_p_jami', $jami))
    . $pill(tz_kk('kk_p_xodim', $xodim_soni))
    . $pill(tz_kk('kk_p_oquvchi', $jami - $xodim_soni))
    . ($bugunmi ? $pill(tz_kk('kk_p_ichkari', $ichkari_soni), 'ok') : '')
    . $pill(tz_kk('kk_p_kech', $kech_soni), $kech_soni ? 'warn' : ''),
    'tz-kk-pills');

// filtr: qidiruv + turi
echo html_writer::div(
    html_writer::empty_tag('input', ['type' => 'text', 'class' => 'tz-kk-q',
        'placeholder' => tz_kk('kk_qidiruv')])
    . html_writer::span(
        html_writer::tag('button', tz_kk('kk_f_hamma'),
            ['class' => 'tz-kk-f on', 'data-f' => ''])
        . html_writer::tag('button', tz_kk('kk_f_xodim'),
            ['class' => 'tz-kk-f', 'data-f' => 'x'])
        . html_writer::tag('button', tz_kk('kk_f_oquvchi'),
            ['class' => 'tz-kk-f', 'data-f' => 'o'])
        . html_writer::tag('button', tz_kk('kk_f_kech'),
            ['class' => 'tz-kk-f', 'data-f' => 'k']),
        'tz-kk-fs'),
    'tz-kk-filtr');

// --------------------------------------------------------------------- jadval
if (!$odamlar) {
    echo $OUTPUT->notification(tz_kk('kk_nodata'), \core\output\notification::NOTIFY_INFO);
} else {
    echo html_writer::start_div('tz-kc-tblwrap');
    echo html_writer::start_tag('table', ['class' => 'tz-kc-tbl tz-kk-tbl']);
    echo html_writer::tag('thead', html_writer::tag('tr',
        html_writer::tag('th', tz_kk('kk_t_kim'))
        . html_writer::tag('th', tz_kk('kc_t_otishlar'))
        . html_writer::tag('th', tz_kk('kc_t_birinchi'))
        . html_writer::tag('th', tz_kk('kc_t_oxirgi'))
        . html_writer::tag('th', tz_kk('kc_t_ichkarida'))
        . html_writer::tag('th', tz_kk('kc_t_holat'))));
    echo html_writer::start_tag('tbody');

    foreach ($odamlar as $o) {
        $ism = $o->userid > 0
            ? html_writer::link(new moodle_url('/local/targetzenit/kirdi_chiqdi.php',
                ['userid' => $o->userid]), s($o->ism))
            : s($o->ism) . ' ' . html_writer::span(tz_kk('kk_akkauntsiz'),
                'tz-kc-badge yoq');
        $turi = html_writer::tag('span',
            $o->xodim ? tz_kk('kk_f_xodim') : tz_kk('kk_f_oquvchi'),
            ['class' => 'tz-kk-turi ' . ($o->xodim ? 'x' : 'o')]);

        $chips = '';
        foreach ($o->evs as $e) {
            $in = $e->yonalish !== 'chiqdi';
            $title = $e->terminal !== '' && $e->terminal !== null ? s($e->terminal) : '';
            $chips .= html_writer::span(
                ($in ? '↓ ' : '↑ ') . userdate((int) $e->vaqt, '%H:%M', $tz->getName()),
                'tz-kc-chip ' . ($in ? 'in' : 'out'), $title ? ['title' => $title] : []);
        }

        $soat = $o->daq === null ? '—'
            : html_writer::div(html_writer::tag('b', tz_kk_soat($o->daq))
                . html_writer::span(html_writer::tag('i', '', ['style' =>
                    'width:' . min(100, (int) round($o->daq / (9 * 60) * 100)) . '%']),
                    'tz-kc-bar'), 'tz-kc-soat');

        $badges = '';
        if ($o->ichkarida_hozir) {
            $badges .= html_writer::span(tz_kk('kc_b_ichkari'), 'tz-kc-badge ichkari');
        }
        if ($o->kech) {
            $badges .= ' ' . html_writer::span(
                tz_kk('kc_b_kech', userdate($o->birinchi, '%H:%M', $tz->getName())),
                'tz-kc-badge kech');
        }

        echo html_writer::tag('tr',
            html_writer::tag('td', $ism . ' ' . $turi, ['class' => 'kim'])
            . html_writer::tag('td', html_writer::div($chips, 'tz-kc-chips'))
            . html_writer::tag('td', userdate($o->birinchi, '%H:%M', $tz->getName()),
                ['class' => 'vaqt'])
            . html_writer::tag('td', $o->oxirgi_out !== null
                ? userdate($o->oxirgi_out, '%H:%M', $tz->getName())
                : ($o->ichkarida_hozir ? tz_kk('kc_hali') : '—'), ['class' => 'vaqt'])
            . html_writer::tag('td', $soat)
            . html_writer::tag('td', $badges),
            ['data-ism' => core_text::strtolower($o->ism),
             'data-turi' => $o->xodim ? 'x' : 'o',
             'data-kech' => $o->kech ? '1' : '0']);
    }

    echo html_writer::end_tag('tbody');
    echo html_writer::end_tag('table');
    echo html_writer::end_div();
}

echo html_writer::div(tz_kk('kk_izoh'), 'tz-kc-izoh');

// Filtr/qidiruv — sahifa ichida, serverga bormasdan
echo html_writer::script("
(function () {
    var q = document.querySelector('.tz-kk-q');
    var fs = document.querySelectorAll('.tz-kk-f');
    var sana = document.querySelector('.tz-kk-sana');
    var faol = '';
    function qolla() {
        var matn = (q && q.value || '').toLowerCase();
        document.querySelectorAll('.tz-kk-tbl tbody tr').forEach(function (tr) {
            var ok = (!matn || tr.dataset.ism.indexOf(matn) !== -1)
                && (faol === '' || (faol === 'k' ? tr.dataset.kech === '1'
                                                : tr.dataset.turi === faol));
            tr.style.display = ok ? '' : 'none';
        });
    }
    if (q) { q.addEventListener('input', qolla); }
    fs.forEach(function (b) {
        b.addEventListener('click', function () {
            fs.forEach(function (x) { x.classList.remove('on'); });
            b.classList.add('on');
            faol = b.dataset.f;
            qolla();
        });
    });
    if (sana) {
        sana.addEventListener('change', function () {
            if (sana.value) {
                window.location = M.cfg.wwwroot
                    + '/local/targetzenit/kirdi_chiqdi_kun.php?sana=' + sana.value;
            }
        });
    }
})();
");

if (has_capability('local/targetzenit:viewteachers', context_system::instance())) {
    shell::end();
} else {
    shell::plain_end();
}
echo $OUTPUT->footer();
