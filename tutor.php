<?php
// TUTOR ISH JOYI — sinf rahbari (tutor) paneli.
//
// Tutor har kuni o'z guruh(lar)ini YO'QLAMA qiladi (turniket = dalil) va
// kunlik HISOBOT topshiradi; ota-ona bilan oyiga kamida bir marta aloqa
// qilib, suhbatni JURNALGA yozadi (turi, xulosa, natija, munosabat);
// biriktirilgan sinflarining DARS JADVALINI ko'radi va o'quvchilarning
// har bir darsdagi QATNASHUVINI (o'qituvchilar kokpitda belgilagan davomat)
// nazorat qiladi.
//
// UI — tasdiqlangan maket qobig'i (2026-12-09 direktor paneli dizayni):
// shell::start_menu = yashil top-bar + gorizontal tablar + telefon pastki
// navigatsiyasi; kartalar tz-dir-card, KPI tz-statgrid, jadval tz-dir-table.
//
// Kirish: shu yil `local_targetzenit_tutor` da biriktirilgan odam (o'z
// guruhlari, yozish mumkin) yoki rahbariyat (`viewteachers` — istalgan
// tutorni tanlab FAQAT O'QIYDI). Ichki CRM arxitekturasi bilan mos:
// suhbat jurnali keyin case qadamiga ulanadi (ICHKI_CRM_ARXITEKTURA.md).

require(__DIR__ . '/../../config.php');

use local_targetzenit\lesson;
use local_targetzenit\output\shell;
use local_targetzenit\timetable;
use local_targetzenit\tutorpanel;

require_login();

$context = context_system::instance();
$PAGE->set_context($context);

$t = fn(string $k, $a = null) => get_string($k, 'local_targetzenit', $a);

$year = timetable::current_year();
$rahbarmi = has_capability('local/targetzenit:viewteachers', $context);
$guruhlarim = $year ? tutorpanel::guruhlarim((int) $USER->id, $year) : [];
$tutormi = !empty($guruhlarim);

// ZAVUCH/DIREKTOR (2026-12-16): barcha SINFLAR (1 A … 11 B) ochiq — nafaqat
// ko'radi, balki O'ZI ham yo'qlama qila oladi va suhbat yozadi. Tutor
// biriktirilmagan sinf ham ro'yxatda turishi shart, aks holda u nazoratdan
// tushib qoladi. Fan/daraja guruhlari (MATH, ENGLISH …) bu yerga kirmaydi.
$sinfrejim = false;
if ($rahbarmi && $year) {
    $sinflar = tutorpanel::sinf_guruhlari($year);
    if ($sinflar) {
        $guruhlarim = $sinflar;        // kalit = to'liq nom, qiymat = «1 A»
        $sinfrejim = true;
    }
}
$tutorxarita = ($rahbarmi && $year) ? \local_targetzenit\tutor::map($year) : [];

if (!$tutormi && !$rahbarmi) {
    $PAGE->set_url(new moodle_url('/local/targetzenit/tutor.php'));
    $PAGE->set_title($t('tut_panel'));
    $PAGE->set_heading($t('tut_panel'));
    echo $OUTPUT->header();
    echo $OUTPUT->notification($t('tut_noaccess'), 'error');
    echo $OUTPUT->footer();
    exit;
}

// Yozish: o'z guruhining tutori yoki rahbariyat (zavuch yo'qlama qila oladi).
$yozamanmi = $tutormi || $rahbarmi;

$tz = core_date::get_user_timezone_object($USER);
$bugun = (new DateTime('now', $tz))->format('Y-m-d');

$view = optional_param('view', 'yoqlama', PARAM_ALPHA);
if (!in_array($view, ['yoqlama', 'otaona', 'jadval', 'davomat'], true)) {
    $view = 'yoqlama';
}

// Sana (yo'qlama/davomat): kelajak bo'lmaydi.
$sana = optional_param('sana', $bugun, PARAM_RAW_TRIMMED);
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $sana) || $sana > $bugun) {
    $sana = $bugun;
}

// Guruh tanlovi (bir nechta guruh tutori uchun).
$guruh = optional_param('guruh', (string) array_key_first($guruhlarim ?: ['' => '']), PARAM_RAW_TRIMMED);
if (!isset($guruhlarim[$guruh])) {
    $guruh = (string) array_key_first($guruhlarim ?: ['' => '']);
}

$selfurl = function (array $p = []) use ($view, $sana, $guruh) {
    return new moodle_url('/local/targetzenit/tutor.php',
        array_merge(['view' => $view, 'sana' => $sana, 'guruh' => $guruh], $p));
};

$PAGE->set_url($selfurl());

// =============================================================== AMALLAR
// Hammasi POST + sesskey; faqat O'Z guruhining tutori yozadi.
$amal = optional_param('amal', '', PARAM_ALPHA);
if ($amal !== '' && $yozamanmi && isset($guruhlarim[$guruh]) && confirm_sesskey()) {
    switch ($amal) {
        case 'yoqlama': // kunlik yo'qlamani saqlash (butun guruh bitta formada)
            $holatlar = optional_param_array('holat', [], PARAM_ALPHA);
            $izohlar = optional_param_array('izoh', [], PARAM_TEXT);
            $oquvchilar = tutorpanel::oquvchilar($guruh);
            foreach ($holatlar as $uid => $holat) {
                $uid = (int) $uid;
                if ($holat === '' || !isset($oquvchilar[$uid])) {
                    continue; // faqat shu guruh o'quvchisi, belgilanganlar
                }
                tutorpanel::yoqlama_saqla($year, $sana, $guruh, $uid,
                    $holat, $izohlar[$uid] ?? '', (int) $USER->id);
            }
            redirect($selfurl(), $t('tut_saqlandi'), 2);

        case 'hisobot': // kunlik hisobotni topshirish
            $matn = trim(optional_param('matn', '', PARAM_TEXT));
            if ($matn !== '') {
                tutorpanel::hisobot_saqla($year, $sana, $guruh, $matn, (int) $USER->id);
            }
            redirect($selfurl(), $t('tut_hisobot_ok'), 2);

        case 'suhbat': // ota-ona suhbat qaydi (faqat qo'shiladi)
            $uid = required_param('studentuserid', PARAM_INT);
            $oquvchilar = tutorpanel::oquvchilar($guruh);
            $xulosa = trim(optional_param('xulosa', '', PARAM_TEXT));
            if (isset($oquvchilar[$uid]) && $xulosa !== '') {
                $ssana = strtotime(optional_param('ssana', '', PARAM_RAW_TRIMMED)) ?: time();
                tutorpanel::suhbat_qosh($uid, (string) $oquvchilar[$uid]->idnumber,
                    $guruh, (int) $USER->id, $ssana,
                    optional_param('turi', 'telefon', PARAM_ALPHA), $xulosa,
                    trim(optional_param('natija', '', PARAM_TEXT)),
                    optional_param('munosabat', '', PARAM_ALPHA));
            }
            redirect(new moodle_url($selfurl(), ['view' => 'otaona']), $t('tut_suhbat_ok'), 2);
    }
}

// =============================================================== QOBIQ
shell::setup($PAGE, $t('tut_panel'));
echo $OUTPUT->header();

// Gorizontal tablar — maket navbari (direktor paneli bilan bir xil qobiq).
// Ichki CRM inbox'i — tutor ham vazifa OLADI va BERADI; badge try/catch:
// jadval hali o'rnatilmagan saytda panel yiqilmasin (2026-12-10 bugfix:
// tutorda CRM'ga yo'l yo'q edi — rahbariyat bergan ish ko'rinmasdi).
try {
    $ishbadge = \local_targetzenit\ish::badge((int) $USER->id);
} catch (\Throwable $e) {
    $ishbadge = 0;
}
$tabmenu = [['lab' => null, 'items' => [
    ['yoqlama', $t('tut_tab_yoqlama'), $selfurl(['view' => 'yoqlama'])],
    ['otaona', $t('tut_tab_otaona'), $selfurl(['view' => 'otaona'])],
    ['jadval', $t('tut_tab_jadval'), $selfurl(['view' => 'jadval'])],
    ['davomat', $t('tut_tab_davomat'), $selfurl(['view' => 'davomat'])],
    ['ishlarim', $t('ii_nav') . ($ishbadge ? ' (' . $ishbadge . ')' : ''),
        new moodle_url('/local/targetzenit/ishlarim.php')],
]]];

if ($sinfrejim) {
    // Zavuch: sarlavha ostida TANLANGAN sinf va uning tutori turadi.
    $tutorid = (int) ($tutorxarita[$guruh] ?? 0);
    $ism = $tutorid ? (\local_targetzenit\ish::ismlar([$tutorid])[$tutorid] ?? '') : '';
    $sub = s(($guruhlarim[$guruh] ?? '') . ' — '
        . ($ism !== '' ? $t('tut_tutori', $ism) : $t('tut_tutorsiz')));
} else {
    $sub = $guruhlarim ? implode(' · ', array_map('s', $guruhlarim)) : s($t('tut_guruh_yoq'));
}

// Zavuch rejimida yozish ochiq — buni sarlavha yonida ochiq aytamiz.
$tools = '';
if ($sinfrejim) {
    $tools = '<span class="tz-dir-chip tz-dir-good">' . s($t('tut_zavuch_rejimi')) . '</span>';
}

shell::start_menu($view, $t('tut_panel'), $sub, $tools, $tabmenu);
echo html_writer::start_div('tz-tut');

if (!$year || !$guruhlarim) {
    echo $OUTPUT->notification($t('tut_guruh_yoq'), 'info');
    echo html_writer::end_div();
    shell::end();
    echo $OUTPUT->footer();
    exit;
}

// ---- boshqaruv qatori: guruh chiplari + sana navigatsiyasi ----
$boshqaruv = function (bool $sanali) use ($guruhlarim, $guruh, $selfurl, $sana, $bugun, $t, $view) {
    echo '<div class="tz-tut-ctl">';
    if (count($guruhlarim) > 8) {
        // 20 ta sinf chip bo'lib sig'maydi — tanlagich (zavuch rejimi).
        echo '<form method="get" class="tz-tut-tanlov">';
        echo '<input type="hidden" name="view" value="' . s($view) . '">';
        echo '<input type="hidden" name="sana" value="' . s($sana) . '">';
        echo '<select name="guruh" class="form-control form-control-sm" onchange="this.form.submit()">';
        foreach ($guruhlarim as $gk => $gnom) {
            echo '<option value="' . s($gk) . '"' . ($gk === $guruh ? ' selected' : '')
                . '>' . s($gnom) . '</option>';
        }
        echo '</select></form>';
    } else if (count($guruhlarim) > 1) {
        echo '<div class="tz-tut-chips">';
        foreach ($guruhlarim as $gk => $gnom) {
            echo '<a class="tz-tut-chip' . ($gk === $guruh ? ' faol' : '') . '" href="'
                . $selfurl(['guruh' => $gk])->out(false) . '">' . s($gnom) . '</a>';
        }
        echo '</div>';
    }
    if ($sanali) {
        $kecha = date('Y-m-d', strtotime($sana) - 86400);
        $erta = date('Y-m-d', strtotime($sana) + 86400);
        echo '<div class="tz-tut-sana">';
        echo '<a class="tz-tut-chip" href="' . $selfurl(['sana' => $kecha])->out(false) . '">‹</a>';
        echo '<form method="get">';
        echo '<input type="hidden" name="view" value="' . s($view) . '">';
        echo '<input type="hidden" name="guruh" value="' . s($guruh) . '">';
        echo '<input type="date" class="form-control form-control-sm" name="sana" value="'
            . s($sana) . '" max="' . s($bugun) . '" onchange="this.form.submit()">';
        echo '</form>';
        if ($sana < $bugun) {
            echo '<a class="tz-tut-chip" href="' . $selfurl(['sana' => $erta])->out(false) . '">›</a>';
            echo '<a class="tz-tut-chip" href="' . $selfurl(['sana' => $bugun])->out(false) . '">'
                . s($t('tut_bugun')) . '</a>';
        }
        echo '</div>';
    }
    echo '</div>';
};

// ---- KPI kartalar (tz-statgrid — o'qituvchi portali komponenti) ----
$statgrid = function (array $statlar) {
    echo '<div class="tz-statgrid">';
    foreach ($statlar as [$son, $nom, $cls]) {
        echo '<div class="tz-stat ' . $cls . '"><span class="tz-stat-num">' . $son
            . '</span><span class="tz-stat-lab">' . s($nom) . '</span></div>';
    }
    echo '</div>';
};

$oquvchilar = tutorpanel::oquvchilar($guruh);
$idnumbers = array_map(fn($u) => (string) $u->idnumber, $oquvchilar);

// ======================================================= 1. KUNLIK YO'QLAMA
if ($view === 'yoqlama') {
    $boshqaruv(true);

    $yoq = tutorpanel::yoqlama($sana, $guruh);
    $turniket = tutorpanel::kirdi_chiqdi($idnumbers, $sana);
    $sabablar = tutorpanel::sabablar($idnumbers, $sana);

    $son = ['keldi' => 0, 'kechikdi' => 0, 'kelmadi' => 0, 'sababli' => 0];
    foreach ($yoq as $r) {
        if (isset($son[$r->holat])) {
            $son[$r->holat]++;
        }
    }
    $belgisiz = count($oquvchilar) - count($yoq);
    $statgrid([
        [count($oquvchilar), $t('tut_jami'), ''],
        [$son['keldi'], $t('tut_h_keldi'), 'tz-stat-ok'],
        [$son['kechikdi'], $t('tut_h_kechikdi'), 'tz-stat-warn'],
        [$son['kelmadi'], $t('tut_h_kelmadi'), 'tz-stat-bad'],
        [$son['sababli'], $t('tut_h_sababli'), ''],
        [$belgisiz, $t('tut_belgisiz'), $belgisiz ? 'tz-stat-warn' : 'tz-stat-ok'],
    ]);

    if ($yozamanmi) {
        echo '<form method="post" action="' . $selfurl()->out(false) . '">'
            . '<input type="hidden" name="sesskey" value="' . sesskey() . '">'
            . '<input type="hidden" name="amal" value="yoqlama">';
    }
    echo '<div class="tz-dir-card">';
    echo '<div class="tz-dir-cardtitle">' . s($guruhlarim[$guruh]) . ' — ' . s($sana) . '</div>';
    echo '<div class="tz-dir-tablewrap"><table class="tz-dir-table"><thead><tr>'
        . '<th class="tz-tut-nr">#</th><th>' . s($t('tut_oquvchi')) . '</th>'
        . '<th>' . s($t('tut_turniket')) . '</th><th>' . s($t('tut_holat')) . '</th>'
        . '<th class="tz-tut-izohth">' . s($t('tut_izoh')) . '</th></tr></thead><tbody>';
    $i = 0;
    foreach ($oquvchilar as $uid => $u) {
        $i++;
        $r = $yoq[$uid] ?? null;
        $tk = $turniket[(string) $u->idnumber] ?? null;
        $kirdi = $tk->kirdi ?? 0;
        $sabab = $sabablar[(string) $u->idnumber] ?? '';
        // Default: saqlangan holat; bo'lmasa turniketdan o'tgan = keldi taklifi.
        $joriy = $r->holat ?? ($kirdi ? 'keldi' : '');
        echo '<tr><td class="tz-tut-nr">' . $i . '</td>';
        echo '<td class="tz-tut-ism">' . s(fullname($u)) . '</td>';
        // Turniket: birinchi kirish + (oxirgi hodisa chiqish bo'lsa) chiqib
        // ketgan vaqti — tutor bolaning HOZIR maktabda yo'qligini darhol ko'radi.
        echo '<td class="tz-tut-tk">';
        if ($kirdi) {
            echo '<span class="tz-dir-chip tz-dir-good" title="'
                . s($t('tut_turniket_dalil')) . '">↘ '
                . userdate($kirdi, '%H:%M', $tz->getName()) . '</span>';
            if (($tk->oxirgi_yonalish ?? '') === 'chiqdi') {
                echo ' <span class="tz-dir-chip tz-dir-warning" title="'
                    . s($t('tut_chiqib_ketgan')) . '">↗ '
                    . userdate($tk->oxirgi_vaqt, '%H:%M', $tz->getName()) . '</span>';
            }
        } else {
            echo '<span class="tz-dir-chip tz-dir-critical" title="'
                . s($t('tut_kirmagan')) . '">∅</span>';
        }
        echo '</td>';
        echo '<td><div class="tz-seg">';
        foreach (tutorpanel::HOLATLAR as $h) {
            if ($yozamanmi) {
                echo '<label class="tz-seg-i ' . $h . ($joriy === $h ? ' faol' : '') . '">'
                    . '<input type="radio" name="holat[' . $uid . ']" value="' . $h . '"'
                    . ($joriy === $h ? ' checked' : '') . '><span>' . s($t('tut_h_' . $h)) . '</span></label>';
            } else if ($joriy === $h) {
                echo '<span class="tz-seg-i ' . $h . ' faol"><span>' . s($t('tut_h_' . $h)) . '</span></span>';
            }
        }
        echo '</div>';
        if ($sabab !== '') {
            echo ' <span class="tz-dir-chip tz-dir-warning" title="'
                . s($t('tut_sabab_frappe')) . '">' . s($sabab) . '</span>';
        }
        echo '</td><td class="tz-tut-izohtd">';
        if ($yozamanmi) {
            echo '<input type="text" class="form-control form-control-sm" name="izoh[' . $uid
                . ']" maxlength="255" value="' . s($r->izoh ?? '') . '" placeholder="…">';
        } else {
            echo s($r->izoh ?? '');
        }
        echo '</td></tr>';
    }
    if (!$oquvchilar) {
        echo '<tr><td colspan="5">' . s($t('tut_oquvchi_yoq')) . '</td></tr>';
    }
    echo '</tbody></table></div>';
    if ($yozamanmi) {
        echo '<div class="tz-tut-saqla"><button type="submit" class="btn btn-primary">'
            . s($t('tut_saqlash')) . '</button></div>';
    }
    echo '</div>';
    if ($yozamanmi) {
        echo '</form>';
    }

    // ---- kunlik hisobot ----
    $hisobot = tutorpanel::hisobot($sana, $guruh);
    echo '<div class="tz-dir-card">';
    echo '<div class="tz-dir-cardtitle">' . s($t('tut_hisobot')) . ' — ' . s($sana) . ' ';
    if ($hisobot) {
        echo '<span class="tz-dir-chip tz-dir-good">' . s($t('tut_topshirilgan',
            userdate((int) $hisobot->timemodified, '%d.%m %H:%M', $tz->getName()))) . '</span>';
    } else {
        echo '<span class="tz-dir-chip tz-dir-warning">' . s($t('tut_topshirilmagan')) . '</span>';
    }
    echo '</div>';
    if ($yozamanmi) {
        echo '<form method="post" action="' . $selfurl()->out(false) . '">'
            . '<input type="hidden" name="sesskey" value="' . sesskey() . '">'
            . '<input type="hidden" name="amal" value="hisobot">'
            . '<textarea name="matn" class="form-control" rows="3" required placeholder="'
            . s($t('tut_hisobot_ps')) . '">' . s($hisobot->matn ?? '') . '</textarea>'
            . '<div class="tz-tut-saqla"><button type="submit" class="btn btn-primary">'
            . s($t('tut_topshirish')) . '</button></div></form>';
    } else if ($hisobot) {
        echo '<div class="tz-tut-matn">' . nl2br(s($hisobot->matn)) . '</div>';
    }
    echo '</div>';
}

// ======================================================= 2. OTA-ONA ALOQASI
if ($view === 'otaona') {
    // Barcha guruhlar birga — guruh ustuni bilan.
    $hamma = [];
    foreach ($guruhlarim as $gk => $gnom) {
        foreach (tutorpanel::oquvchilar($gk) as $uid => $u) {
            if (!isset($hamma[$uid])) {
                $u->tutguruh = $gnom;
                $u->tutgk = $gk;
                $hamma[$uid] = $u;
            }
        }
    }
    $oyboshi = (new DateTime('now', $tz))->setDate((int) date('Y'), (int) date('n'), 1)
        ->setTime(0, 0)->getTimestamp();
    $xulosa = tutorpanel::suhbat_xulosa(array_keys($hamma), $oyboshi);

    $qamrov = 0;
    foreach ($xulosa as $x) {
        if ($x->oy_soni > 0) {
            $qamrov++;
        }
    }
    $statgrid([
        [count($hamma), $t('tut_jami'), ''],
        [$qamrov . ' / ' . count($hamma), $t('tut_oy_qamrov'),
            $qamrov >= count($hamma) ? 'tz-stat-ok' : 'tz-stat-warn'],
        [count($hamma) - $qamrov, $t('tut_aloqa_yoq'),
            (count($hamma) - $qamrov) ? 'tz-stat-bad' : 'tz-stat-ok'],
    ]);

    echo '<div class="tz-dir-card">';
    echo '<div class="tz-dir-cardtitle">' . s($t('tut_tab_otaona')) . '</div>';
    echo '<div class="tzp-sub">' . s($t('tut_otaona_izoh')) . '</div>';
    echo '<div class="tz-dir-tablewrap"><table class="tz-dir-table"><thead><tr>'
        . '<th class="tz-tut-nr">#</th><th>' . s($t('tut_oquvchi')) . '</th>'
        . '<th>' . s($t('tut_guruh')) . '</th>'
        . '<th>' . s($t('tut_oxirgi_aloqa')) . '</th>'
        . '<th>' . s($t('tut_shu_oy')) . '</th>'
        . ($yozamanmi ? '<th></th>' : '') . '</tr></thead><tbody>';
    $i = 0;
    foreach ($hamma as $uid => $u) {
        $i++;
        $x = $xulosa[$uid];
        echo '<tr><td class="tz-tut-nr">' . $i . '</td>';
        echo '<td class="tz-tut-ism">' . s(fullname($u)) . '</td>';
        echo '<td><span class="tz-dir-chip">' . s($u->tutguruh) . '</span></td>';
        echo '<td class="tz-tut-aloqa">';
        if ($x->oxirgi) {
            echo '<b>' . userdate((int) $x->oxirgi->sana, '%d.%m.%Y', $tz->getName()) . '</b>'
                . ' <span class="tz-tut-xira">· ' . s($t('tut_t_' . $x->oxirgi->turi)) . '</span>';
            $tarix = tutorpanel::suhbatlar($uid, 10);
            echo '<details class="tz-tut-tarix"><summary>' . s($t('tut_tarix', count($tarix)))
                . '</summary><div class="tz-tut-lenta">';
            foreach ($tarix as $srow) {
                echo '<div class="tz-tut-suhbat"><div class="tz-tut-suhbat-bosh"><b>'
                    . userdate((int) $srow->sana, '%d.%m.%Y', $tz->getName()) . '</b>'
                    . ' <span class="tz-dir-chip">' . s($t('tut_t_' . $srow->turi)) . '</span>'
                    . ($srow->munosabat !== ''
                        ? ' <span class="tz-dir-chip tz-m-' . s($srow->munosabat) . '">'
                            . s($t('tut_m_' . $srow->munosabat)) . '</span>' : '')
                    . '</div><div>' . nl2br(s($srow->xulosa)) . '</div>'
                    . ($srow->natija !== '' ? '<div class="tz-tut-xira">'
                        . s($t('tut_natija')) . ': ' . nl2br(s($srow->natija)) . '</div>' : '')
                    . '</div>';
            }
            echo '</div></details>';
        } else {
            echo '<span class="tz-tut-xira">' . s($t('tut_aloqa_yoq')) . '</span>';
        }
        echo '</td>';
        echo '<td>' . ($x->oy_soni > 0
            ? '<span class="tz-dir-chip tz-dir-good">✓ ' . $x->oy_soni . '</span>'
            : '<span class="tz-dir-chip tz-dir-critical">✗</span>') . '</td>';
        if ($yozamanmi) {
            echo '<td><details class="tz-tut-forma"><summary class="btn btn-outline-secondary btn-sm">'
                . s($t('tut_suhbat_qosh')) . '</summary>';
            echo '<form method="post" action="' . $selfurl()->out(false) . '">'
                . '<input type="hidden" name="sesskey" value="' . sesskey() . '">'
                . '<input type="hidden" name="amal" value="suhbat">'
                . '<input type="hidden" name="guruh" value="' . s($u->tutgk) . '">'
                . '<input type="hidden" name="studentuserid" value="' . $uid . '">';
            echo '<label>' . s($t('tut_sana')) . '<input type="date" class="form-control form-control-sm"'
                . ' name="ssana" value="' . s($bugun) . '" max="' . s($bugun) . '"></label>';
            echo '<label>' . s($t('tut_turi')) . '<select name="turi" class="form-control form-control-sm">';
            foreach (tutorpanel::SUHBAT_TURLARI as $tt) {
                echo '<option value="' . $tt . '">' . s($t('tut_t_' . $tt)) . '</option>';
            }
            echo '</select></label>';
            echo '<label>' . s($t('tut_xulosa'))
                . '<textarea name="xulosa" class="form-control form-control-sm" rows="2" required></textarea></label>';
            echo '<label>' . s($t('tut_natija'))
                . '<textarea name="natija" class="form-control form-control-sm" rows="2"></textarea></label>';
            echo '<label>' . s($t('tut_munosabat'))
                . '<select name="munosabat" class="form-control form-control-sm"><option value=""></option>';
            foreach (tutorpanel::MUNOSABATLAR as $mm) {
                echo '<option value="' . $mm . '">' . s($t('tut_m_' . $mm)) . '</option>';
            }
            echo '</select></label>';
            echo '<button type="submit" class="btn btn-primary btn-sm">' . s($t('tut_saqlash')) . '</button>';
            echo '</form></details></td>';
        }
        echo '</tr>';
    }
    echo '</tbody></table></div></div>';
}

// ======================================================= 3. DARS JADVALI
if ($view === 'jadval') {
    $bugun_dayno = timetable::bugun_dayno();
    foreach ($guruhlarim as $gk => $gnom) {
        $rows = timetable::for_group($year, $gk);
        echo '<div class="tz-dir-card"><div class="tz-dir-cardtitle">' . s($gnom) . '</div>';
        if (!$rows) {
            echo '<div class="tzp-sub">' . s($t('tut_jadval_yoq')) . '</div></div>';
            continue;
        }
        $matritsa = [];
        $maxdars = 0;
        foreach ($rows as $r) {
            $matritsa[(int) $r->lessonno][(int) $r->dayno][] = $r;
            $maxdars = max($maxdars, (int) $r->lessonno);
        }
        echo '<div class="tz-dir-tablewrap"><table class="tz-dir-table tz-tut-tt"><thead><tr>'
            . '<th class="tz-tut-nr">#</th>';
        for ($d = 1; $d <= 5; $d++) {
            echo '<th' . ($d === $bugun_dayno ? ' class="bugun"' : '') . '>'
                . s(timetable::kun_nomi($d)) . '</th>';
        }
        echo '</tr></thead><tbody>';
        for ($n = 1; $n <= $maxdars; $n++) {
            echo '<tr><td class="tz-tut-nr">' . $n . '</td>';
            for ($d = 1; $d <= 5; $d++) {
                echo '<td' . ($d === $bugun_dayno ? ' class="bugun"' : '') . '>';
                foreach ($matritsa[$n][$d] ?? [] as $r) {
                    echo '<div class="tz-tut-dars"><b>' . s($r->subjectname) . '</b>'
                        . ($r->starttime ? ' <span class="tz-tut-xira">' . s($r->starttime)
                            . '–' . s($r->endtime) . '</span>' : '')
                        . ($r->teachername ? '<div class="tz-tut-xira">'
                            . s($r->teachername) . '</div>' : '')
                        . '</div>';
                }
                echo '</td>';
            }
            echo '</tr>';
        }
        echo '</tbody></table></div></div>';
    }
}

// ======================================================= 4. DARS DAVOMATI
if ($view === 'davomat') {
    $boshqaruv(true);

    $davomat = tutorpanel::dars_davomat(array_keys($oquvchilar), $sana);
    $stat = tutorpanel::dars_statistika(array_keys($oquvchilar), $sana, 7);
    $maxdars = 0;
    $kun = ['yoq' => 0, 'kech' => 0];
    foreach ($davomat as $darslar) {
        foreach ($darslar as $n => $r) {
            $maxdars = max($maxdars, $n);
            if ($r->attendance === 'absent') {
                $kun['yoq']++;
            }
            if ($r->attendance === 'late') {
                $kun['kech']++;
            }
        }
    }
    $maxdars = max($maxdars, 1);

    $statgrid([
        [count($oquvchilar), $t('tut_jami'), ''],
        [$kun['yoq'], $t('tut_h_kelmadi'), $kun['yoq'] ? 'tz-stat-bad' : 'tz-stat-ok'],
        [$kun['kech'], $t('tut_h_kechikdi'), $kun['kech'] ? 'tz-stat-warn' : 'tz-stat-ok'],
    ]);

    echo '<div class="tz-dir-card">';
    echo '<div class="tz-dir-cardtitle">' . s($guruhlarim[$guruh]) . ' — ' . s($sana) . '</div>';
    echo '<div class="tzp-sub">' . s($t('tut_davomat_izoh')) . '</div>';
    echo '<div class="tz-dir-tablewrap"><table class="tz-dir-table tz-tut-dv"><thead><tr>'
        . '<th class="tz-tut-nr">#</th><th>' . s($t('tut_oquvchi')) . '</th>';
    for ($n = 1; $n <= $maxdars; $n++) {
        echo '<th class="tz-tut-dn">' . $n . '</th>';
    }
    echo '<th>' . s($t('tut_7kun')) . '</th></tr></thead><tbody>';
    $belgi = ['present' => ['✓', 'ok'], 'absent' => ['✗', 'bad'],
              'late' => ['K', 'warn'], 'excused' => ['S', 'exc']];
    $i = 0;
    foreach ($oquvchilar as $uid => $u) {
        $i++;
        echo '<tr><td class="tz-tut-nr">' . $i . '</td>';
        echo '<td class="tz-tut-ism">' . s(fullname($u)) . '</td>';
        for ($n = 1; $n <= $maxdars; $n++) {
            $r = $davomat[$uid][$n] ?? null;
            if (!$r) {
                echo '<td class="tz-tut-dn"><span class="tz-mark bosh">·</span></td>';
                continue;
            }
            [$b, $cls] = $belgi[$r->attendance] ?? ['?', ''];
            $title = $r->fan . ' — ' . lesson::attend_label($r->attendance)
                . ($r->latemin ? ' (' . $r->latemin . ' min)' : '');
            echo '<td class="tz-tut-dn"><span class="tz-mark ' . $cls . '" title="'
                . s($title) . '">' . $b . '</span></td>';
        }
        $st = $stat[$uid];
        echo '<td class="tz-tut-7kun">';
        if ($st->absent) {
            echo '<span class="tz-dir-chip tz-dir-critical">' . s($t('tut_yoq_soni', $st->absent)) . '</span> ';
        }
        if ($st->late) {
            echo '<span class="tz-dir-chip tz-dir-warning">' . s($t('tut_kech_soni', $st->late)) . '</span>';
        }
        if (!$st->absent && !$st->late) {
            echo '<span class="tz-dir-chip tz-dir-good">✓</span>';
        }
        echo '</td></tr>';
    }
    if (!$oquvchilar) {
        echo '<tr><td colspan="' . ($maxdars + 3) . '">' . s($t('tut_oquvchi_yoq')) . '</td></tr>';
    }
    echo '</tbody></table></div>';
    echo '<div class="tzp-sub" style="margin-top:8px">' . s($t('tut_davomat_legend')) . '</div>';
    echo '</div>';
}

echo html_writer::end_div();
shell::end();
echo $OUTPUT->footer();
