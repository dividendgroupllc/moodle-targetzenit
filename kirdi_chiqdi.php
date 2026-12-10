<?php
// "Kirdi-chiqdilarim" — har kim O'ZINING turniket tarixini ko'radi.
//
// Ma'lumot `local_targetzenit_checkin` da (Frappe webhook'i push_checkin
// orqali real vaqtda to'ldiradi) — sahifa Frappe'ga MUROJAAT QILMAYDI,
// hamma narsa Moodle ichida lokal o'qiladi.
//
// MAXFIYLIK: o'z qatorlari tizimga kirgan odamning `user.id` si bo'yicha;
// boshqa odamniki faqat `viewteachers` ruxsati bilan (direktor/ma'mur).
//
// VAQT: epoch'lar bazada UTC, ko'rsatish va kun chegaralari OLUVCHINING
// vaqt mintaqasida (O'zbekiston qoidasi — akkauntlar Asia/Tashkent).

require(__DIR__ . '/../../config.php');

use local_targetzenit\output\shell;
use local_targetzenit\turniket;

require_login();

/** Til satri — qisqartma (oylik.php dagi bilan bir xil uslub). */
function tz_kc(string $kalit, $a = null): string {
    return get_string($kalit, 'local_targetzenit', $a);
}

/** Daqiqani «8 s 05 d» ko'rinishiga keltiradi. */
function tz_kc_soat(int $daqiqa): string {
    return tz_kc('kc_soatdaq',
        (object) ['s' => intdiv($daqiqa, 60), 'd' => sprintf('%02d', $daqiqa % 60)]);
}

$context = context_system::instance();
$tz = core_date::get_user_timezone_object($USER);
$hozir = new DateTime('now', $tz);

$yil = optional_param('yil', (int) $hozir->format('Y'), PARAM_INT);
$oy = optional_param('oy', (int) $hozir->format('n'), PARAM_INT);
$kimuserid = optional_param('userid', 0, PARAM_INT);   // faqat viewteachers uchun
$yil = max(2026, min($yil, (int) $hozir->format('Y')));
$oy = max(1, min(12, $oy));

$otaruxsat = $kimuserid && $kimuserid != $USER->id
    && \local_targetzenit\ota::ruxsat((int) $USER->id, (int) $kimuserid);
if ($kimuserid && $kimuserid != $USER->id) {
    if (!$otaruxsat) {
        require_capability('local/targetzenit:viewteachers', $context);
    }
    $kim = core_user::get_user($kimuserid, '*', MUST_EXIST);
} else {
    $kim = $USER;
}
$ozi = ($kim->id == $USER->id);

// Kech/erta belgilari FAQAT XODIMGA: o'quvchi darsi tugagach chiqadi — unga
// «erta chiqish» qizil belgisi har kuni chiqib, noto'g'ri taassurot berardi.
// Xodim idnumber'i Frappe Employee docname'i (HR-EMP-...) — shu ajratadi.
$xodimmi = str_starts_with((string) ($kim->idnumber ?? ''), 'HR-EMP');

$url = new moodle_url('/local/targetzenit/kirdi_chiqdi.php',
    $ozi ? [] : ['userid' => $kim->id]);
$PAGE->set_url($url);
$PAGE->set_context($context);

// O'quvchi/ota-ona o'z tarixini ochsa — portal (maket) qobig'i: telefonda
// pastki navigatsiya saqlanadi. Xodim/direktor — avvalgidek shell.
$portalmi = ($ozi && \local_targetzenit\output\maket::oquvchimi()) || $otaruxsat;
if ($portalmi) {
    $PAGE->set_pagelayout('embedded');
    $PAGE->set_title(tz_kc('kc_title'));
    $PAGE->requires->css('/local/targetzenit/styles.css');
} else {
    shell::setup($PAGE, tz_kc('kc_title'));
}

$sarlavha = $ozi ? tz_kc('kc_title') : fullname($kim) . ' — ' . tz_kc('kc_title');

// ------------------------------------------------------------------ ma'lumot
$rows = turniket::oy_rows((int) $kim->id, $yil, $oy, $kim);

// Kun bo'yicha guruhlash: kalit — oy kuni (1..31), foydalanuvchi mintaqasida.
$kunlar = [];
foreach ($rows as $r) {
    $k = (int) userdate($r->vaqt, '%d', $tz->getName());
    $kunlar[$k][] = $r;
}

$bugunmi = ($yil == (int) $hozir->format('Y') && $oy == (int) $hozir->format('n'));
$bugun_kun = (int) $hozir->format('j');
$kun_soni = (int) (new DateTime(sprintf('%04d-%02d-01', $yil, $oy), $tz))->format('t');
$oxirgi_kun = $bugunmi ? $bugun_kun : $kun_soni;

// Chegaralar (kech/erta) — yo'qlama arxitekturasidagi bilan bir xil: 09:00/18:00.
$kech_daq = 9 * 60;
$erta_daq = 18 * 60;

/** Bitta kunning yig'indisi. */
function tz_kc_kun(array $evs, string $tzname): stdClass {
    $d = new stdClass();
    $d->evs = $evs;
    $d->birinchi = null;      // birinchi hodisa epoch
    $d->oxirgi_out = null;    // oxirgi CHIQISH epoch (oxirgi hodisa OUT bo'lsa)
    $d->oxirgi = null;        // oxirgi hodisa
    foreach ($evs as $e) {
        if ($d->birinchi === null) {
            $d->birinchi = (int) $e->vaqt;
        }
        $d->oxirgi = $e;
    }
    if ($d->oxirgi && $d->oxirgi->yonalish === 'chiqdi') {
        $d->oxirgi_out = (int) $d->oxirgi->vaqt;
    }
    $d->birinchi_daq = $d->birinchi === null ? null
        : (int) userdate($d->birinchi, '%H', $tzname) * 60
            + (int) userdate($d->birinchi, '%M', $tzname);
    return $d;
}

// ------------------------------------------------------------- oy statistikasi
$keldi_kun = 0;
$kirish_daqlar = [];
$chiqish_daqlar = [];
$ich_daqlar = [];
$kech_soni = 0;
$agg = [];
foreach ($kunlar as $k => $evs) {
    $agg[$k] = tz_kc_kun($evs, $tz->getName());
    $keldi_kun++;
    $kirish_daqlar[] = $agg[$k]->birinchi_daq;
    if ($agg[$k]->birinchi_daq > $kech_daq) {
        $kech_soni++;
    }
    if ($agg[$k]->oxirgi_out !== null) {
        $chiqish_daqlar[] = (int) userdate($agg[$k]->oxirgi_out, '%H', $tz->getName()) * 60
            + (int) userdate($agg[$k]->oxirgi_out, '%M', $tz->getName());
        $ich_daqlar[] = max(0, intdiv($agg[$k]->oxirgi_out - $agg[$k]->birinchi, 60));
    }
}
$ort = static function (array $d): string {
    if (!$d) {
        return '—';
    }
    $m = (int) round(array_sum($d) / count($d));
    return sprintf('%02d:%02d', intdiv($m, 60), $m % 60);
};

// ----------------------------------------------------------------- oy tanlash
$oy_nomi = userdate((new DateTime(sprintf('%04d-%02d-15', $yil, $oy), $tz))->getTimestamp(),
    '%B %Y', $tz->getName());
$old = $oy == 1 ? [$yil - 1, 12] : [$yil, $oy - 1];
$kel = $oy == 12 ? [$yil + 1, 1] : [$yil, $oy + 1];
$navurl = function (array $yo) use ($url): string {
    return (new moodle_url($url, ['yil' => $yo[0], 'oy' => $yo[1]]))->out(false);
};
$tools = html_writer::start_div('tz-kc-oynav')
    . html_writer::link($navurl($old), '‹', ['class' => 'tz-kc-nbtn'])
    . html_writer::span($oy_nomi, 'tz-kc-noy')
    . ($bugunmi
        ? html_writer::span('›', 'tz-kc-nbtn tz-kc-noff')
        : html_writer::link($navurl($kel), '›', ['class' => 'tz-kc-nbtn']))
    . html_writer::end_div();

if ($portalmi) {
    \local_targetzenit\output\maket::boshla('kirdichiqdi');
    echo html_writer::start_div('tz-oqp', ['style' => 'max-width:1180px;margin:0 auto']);
    echo html_writer::div($sarlavha, 'tzp-h1');
    echo html_writer::div(tz_kc('kc_sub'), 'tzp-sub');
    echo html_writer::div($tools, 'tz-dir-tools', ['style' => 'margin-bottom:10px']);
} else {
    echo $OUTPUT->header();
    shell::plain_start($sarlavha, tz_kc('kc_sub'), $tools);
}

// ------------------------------------------------------------- bugun kartasi
if ($bugunmi && ($ozi || $otaruxsat)) {
    $b = $agg[$bugun_kun] ?? null;
    echo html_writer::start_div('tz-kc-cards');
    echo html_writer::start_div('tz-kc-card');
    echo html_writer::tag('h2',
        tz_kc('kc_bugun', userdate($hozir->getTimestamp(), '%d %B, %A', $tz->getName())),
        ['class' => 'tz-kc-h2']);
    if (!$b) {
        echo html_writer::div(tz_kc('kc_bugun_yoq'), 'tz-kc-muted');
    } else {
        $ichkarida = $b->oxirgi->yonalish !== 'chiqdi';
        if ($ichkarida) {
            $daq = max(0, intdiv($hozir->getTimestamp() - $b->birinchi, 60));
            $holat = html_writer::span('', 'tz-kc-dot')
                . html_writer::tag('b', tz_kc('kc_bugun_ichkari'))
                . html_writer::span(tz_kc('kc_dan_beri', (object) [
                    'vaqt' => userdate($b->birinchi, '%H:%M', $tz->getName()),
                    'soat' => tz_kc_soat($daq)]), 'tz-kc-since');
        } else {
            $holat = html_writer::tag('b',
                tz_kc('kc_bugun_chiqdi', userdate((int) $b->oxirgi->vaqt, '%H:%M', $tz->getName())));
        }
        echo html_writer::div($holat, 'tz-kc-holat');
        $chips = '';
        foreach ($b->evs as $e) {
            $in = $e->yonalish !== 'chiqdi';
            $chips .= html_writer::span(
                ($in ? '↓ ' : '↑ ') . userdate((int) $e->vaqt, '%H:%M', $tz->getName())
                . ($e->terminal !== '' && $e->terminal !== null
                    ? html_writer::tag('small', s($e->terminal)) : ''),
                'tz-kc-chip ' . ($in ? 'in' : 'out'));
        }
        echo html_writer::div($chips, 'tz-kc-chips');
    }
    echo html_writer::end_div();

    // oy statistikasi kartasi
    echo html_writer::start_div('tz-kc-card');
    echo html_writer::tag('h2', tz_kc('kc_oy_boyicha',
        userdate((new DateTime(sprintf('%04d-%02d-15', $yil, $oy), $tz))->getTimestamp(),
            '%B', $tz->getName())), ['class' => 'tz-kc-h2']);
    echo html_writer::start_div('tz-kc-stats');
    $stat = function (string $v, string $l, string $cls = '') {
        return html_writer::div(
            html_writer::div($v, 'tz-kc-v' . ($cls ? " $cls" : ''))
            . html_writer::div($l, 'tz-kc-l'), 'tz-kc-stat');
    };
    echo $stat(tz_kc('kc_kun', $keldi_kun), tz_kc('kc_l_kelgan'));
    echo $stat($ort($kirish_daqlar), tz_kc('kc_l_ortkirish'));
    echo $stat($ort($chiqish_daqlar), tz_kc('kc_l_ortchiqish'));
    if ($xodimmi) {
        echo $stat(tz_kc('kc_marta', $kech_soni), tz_kc('kc_l_kech'),
            $kech_soni ? 'warn' : '');
    } else {
        echo $stat($ich_daqlar ? tz_kc_soat((int) round(array_sum($ich_daqlar)
                / count($ich_daqlar))) : '—',
            tz_kc('kc_l_ortich'));
    }
    echo html_writer::end_div();
    echo html_writer::end_div();
    echo html_writer::end_div();   // .tz-kc-cards
}

// --------------------------------------------------------------- kunlar jadvali
if (!$rows) {
    echo $OUTPUT->notification(tz_kc('kc_nodata'), \core\output\notification::NOTIFY_INFO);
} else {
    echo html_writer::start_div('tz-kc-tblwrap');
    echo html_writer::start_tag('table', ['class' => 'tz-kc-tbl']);
    echo html_writer::tag('thead', html_writer::tag('tr',
        html_writer::tag('th', tz_kc('kc_t_sana'))
        . html_writer::tag('th', tz_kc('kc_t_otishlar'))
        . html_writer::tag('th', tz_kc('kc_t_birinchi'))
        . html_writer::tag('th', tz_kc('kc_t_oxirgi'))
        . html_writer::tag('th', tz_kc('kc_t_ichkarida'))
        . html_writer::tag('th', tz_kc('kc_t_holat'))));
    echo html_writer::start_tag('tbody');

    for ($k = $oxirgi_kun; $k >= 1; $k--) {
        $sana_ts = (new DateTime(sprintf('%04d-%02d-%02d 12:00', $yil, $oy, $k), $tz))->getTimestamp();
        $hafta = (int) userdate($sana_ts, '%w', $tz->getName());   // 0=yakshanba
        $b = $agg[$k] ?? null;
        $bugun_qator = $bugunmi && $k == $bugun_kun;

        $cls = $bugun_qator ? 'bugun' : (!$b && $hafta == 0 ? 'dam' : '');
        $sana = html_writer::tag('b', userdate($sana_ts, '%d %b', $tz->getName()))
            . html_writer::tag('span', userdate($sana_ts, '%A', $tz->getName())
                . ($bugun_qator ? ' · ' . tz_kc('kc_bugun_lbl') : ''));

        if (!$b) {
            $otish = html_writer::span(
                $hafta == 0 ? tz_kc('kc_b_dam') : tz_kc('kc_b_yoq'),
                'tz-kc-badge ' . ($hafta == 0 ? 'dam' : 'yoq'));
            echo html_writer::tag('tr',
                html_writer::tag('td', $sana, ['class' => 'sana'])
                . html_writer::tag('td', $otish)
                . html_writer::tag('td', '—', ['class' => 'vaqt'])
                . html_writer::tag('td', '—', ['class' => 'vaqt'])
                . html_writer::tag('td', '—')
                . html_writer::tag('td', ''),
                ['class' => $cls]);
            continue;
        }

        $chips = '';
        foreach ($b->evs as $e) {
            $in = $e->yonalish !== 'chiqdi';
            $title = $e->terminal !== '' && $e->terminal !== null ? s($e->terminal) : '';
            $chips .= html_writer::span(
                ($in ? '↓ ' : '↑ ') . userdate((int) $e->vaqt, '%H:%M', $tz->getName()),
                'tz-kc-chip ' . ($in ? 'in' : 'out'), $title ? ['title' => $title] : []);
        }

        $ichkarida_hozir = $bugun_qator && $b->oxirgi->yonalish !== 'chiqdi';
        if ($b->oxirgi_out !== null) {
            $daq = max(0, intdiv($b->oxirgi_out - $b->birinchi, 60));
        } else if ($ichkarida_hozir) {
            $daq = max(0, intdiv($hozir->getTimestamp() - $b->birinchi, 60));
        } else {
            $daq = null;
        }
        $soat = $daq === null ? '—'
            : html_writer::div(html_writer::tag('b', tz_kc_soat($daq))
                . html_writer::span(html_writer::tag('i', '', ['style' =>
                    'width:' . min(100, (int) round($daq / (9 * 60) * 100)) . '%']),
                    'tz-kc-bar'), 'tz-kc-soat');

        $badges = '';
        if ($ichkarida_hozir) {
            $badges .= html_writer::span(tz_kc('kc_b_ichkari'), 'tz-kc-badge ichkari');
        }
        if ($xodimmi && $b->birinchi_daq > $kech_daq) {
            $badges .= ' ' . html_writer::span(
                tz_kc('kc_b_kech', userdate($b->birinchi, '%H:%M', $tz->getName())),
                'tz-kc-badge kech');
        }
        if ($xodimmi && !$bugun_qator && $b->oxirgi_out !== null) {
            $out_daq = (int) userdate($b->oxirgi_out, '%H', $tz->getName()) * 60
                + (int) userdate($b->oxirgi_out, '%M', $tz->getName());
            if ($out_daq < $erta_daq && $hafta != 0) {
                $badges .= ' ' . html_writer::span(
                    tz_kc('kc_b_erta', userdate($b->oxirgi_out, '%H:%M', $tz->getName())),
                    'tz-kc-badge erta');
            }
        }

        echo html_writer::tag('tr',
            html_writer::tag('td', $sana, ['class' => 'sana'])
            . html_writer::tag('td', html_writer::div($chips, 'tz-kc-chips'))
            . html_writer::tag('td', userdate($b->birinchi, '%H:%M', $tz->getName()),
                ['class' => 'vaqt'])
            . html_writer::tag('td', $b->oxirgi_out !== null
                ? userdate($b->oxirgi_out, '%H:%M', $tz->getName())
                : ($ichkarida_hozir ? tz_kc('kc_hali') : '—'), ['class' => 'vaqt'])
            . html_writer::tag('td', $soat)
            . html_writer::tag('td', $badges),
            ['class' => $cls]);
    }

    echo html_writer::end_tag('tbody');
    echo html_writer::end_tag('table');
    echo html_writer::end_div();
}

echo html_writer::div(tz_kc('kc_izoh'), 'tz-kc-izoh');

if ($portalmi) {
    echo html_writer::end_div();   // tz-oqp
    \local_targetzenit\output\maket::tugat();
} else {
    shell::plain_end();
    echo $OUTPUT->footer();
}
