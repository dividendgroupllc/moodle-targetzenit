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

// Rahbariyat istalgan tutorni tanlab ko'radi (faqat o'qish).
$tanlangantutor = (int) $USER->id;
if (!$tutormi && $rahbarmi && $year) {
    $tutorlar = tutorpanel::tutorlar($year);
    $tanlangantutor = optional_param('tutor', (int) array_key_first($tutorlar ?: [0 => 0]), PARAM_INT);
    if (isset($tutorlar[$tanlangantutor])) {
        $guruhlarim = tutorpanel::guruhlarim($tanlangantutor, $year);
    }
}

if (!$tutormi && !$rahbarmi) {
    $PAGE->set_url(new moodle_url('/local/targetzenit/tutor.php'));
    $PAGE->set_title($t('tut_panel'));
    $PAGE->set_heading($t('tut_panel'));
    echo $OUTPUT->header();
    echo $OUTPUT->notification($t('tut_noaccess'), 'error');
    echo $OUTPUT->footer();
    exit;
}

$yozamanmi = $tutormi; // faqat o'z guruhining tutori yozadi; rahbariyat o'qiydi.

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

$selfurl = function (array $p = []) use ($view, $sana, $guruh, $tutormi, $tanlangantutor) {
    $asos = ['view' => $view, 'sana' => $sana, 'guruh' => $guruh];
    if (!$tutormi) {
        $asos['tutor'] = $tanlangantutor;
    }
    return new moodle_url('/local/targetzenit/tutor.php', array_merge($asos, $p));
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

// =============================================================== SAHIFA
shell::setup($PAGE, $t('tut_panel'));
echo $OUTPUT->header();

echo html_writer::start_div('tz-tut');

echo html_writer::div(s($t('tut_panel')), 'tz-tut-h1');
$sub = $guruhlarim ? implode(' · ', array_map('s', $guruhlarim)) : $t('tut_guruh_yoq');
if (!$tutormi && $rahbarmi) {
    // Rahbariyat uchun tutor selektori (faqat o'qish rejimi).
    $opts = '';
    foreach (($tutorlar ?? []) as $uid => $ism) {
        $opts .= '<option value="' . $uid . '"' . ($uid === $tanlangantutor ? ' selected' : '')
            . '>' . s($ism) . '</option>';
    }
    echo '<form method="get" class="tz-tut-tanlov">'
        . '<input type="hidden" name="view" value="' . s($view) . '">'
        . '<label>' . s($t('tut_tanla')) . ' <select name="tutor" onchange="this.form.submit()">'
        . $opts . '</select></label> <span class="tz-tut-sub">' . s($sub) . ' · '
        . s($t('tut_oqish_rejimi')) . '</span></form>';
} else {
    echo html_writer::div(s($sub), 'tz-tut-sub');
}

if (!$year || !$guruhlarim) {
    echo $OUTPUT->notification($t('tut_guruh_yoq'), 'info');
    echo html_writer::end_div();
    echo $OUTPUT->footer();
    exit;
}

// ---- tablar ----
$tablar = ['yoqlama' => $t('tut_tab_yoqlama'), 'otaona' => $t('tut_tab_otaona'),
           'jadval' => $t('tut_tab_jadval'), 'davomat' => $t('tut_tab_davomat')];
echo '<div class="tz-tut-tabs">';
foreach ($tablar as $k => $nom) {
    echo '<a class="tz-tut-tab' . ($view === $k ? ' faol' : '') . '" href="'
        . $selfurl(['view' => $k])->out(false) . '">' . s($nom) . '</a>';
}
echo '</div>';

// ---- guruh chiplari (bir nechta guruh bo'lsa) ----
if (count($guruhlarim) > 1 && in_array($view, ['yoqlama', 'davomat'], true)) {
    echo '<div class="tz-tut-guruhlar">';
    foreach ($guruhlarim as $gk => $gnom) {
        echo '<a class="tz-tut-chip' . ($gk === $guruh ? ' faol' : '') . '" href="'
            . $selfurl(['guruh' => $gk])->out(false) . '">' . s($gnom) . '</a>';
    }
    echo '</div>';
}

// ---- sana navigatsiyasi (yo'qlama / davomat) ----
$sananav = function () use ($selfurl, $sana, $bugun, $t) {
    $kecha = date('Y-m-d', strtotime($sana) - 86400);
    $erta = date('Y-m-d', strtotime($sana) + 86400);
    echo '<div class="tz-tut-sana">';
    echo '<a class="tz-tut-chip" href="' . $selfurl(['sana' => $kecha])->out(false) . '">‹</a>';
    echo '<form method="get" style="display:inline">';
    foreach (['view', 'guruh', 'tutor'] as $k) {
        $v = (string) optional_param($k, '', PARAM_RAW_TRIMMED);
        if ($v !== '') {
            echo '<input type="hidden" name="' . $k . '" value="' . s($v) . '">';
        }
    }
    echo '<input type="date" name="sana" value="' . s($sana) . '" max="' . s($bugun)
        . '" onchange="this.form.submit()">';
    echo '</form>';
    if ($sana < $bugun) {
        echo '<a class="tz-tut-chip" href="' . $selfurl(['sana' => $erta])->out(false) . '">›</a>';
        echo '<a class="tz-tut-chip" href="' . $selfurl(['sana' => $bugun])->out(false) . '">'
            . s($t('tut_bugun')) . '</a>';
    }
    echo '</div>';
};

$oquvchilar = tutorpanel::oquvchilar($guruh);
$idnumbers = array_map(fn($u) => (string) $u->idnumber, $oquvchilar);

// ======================================================= 1. KUNLIK YO'QLAMA
if ($view === 'yoqlama') {
    $sananav();

    $yoq = tutorpanel::yoqlama($sana, $guruh);
    $turniket = tutorpanel::turniket($idnumbers, $sana);
    $sabablar = tutorpanel::sabablar($idnumbers, $sana);

    // KPI chiplar
    $son = ['keldi' => 0, 'kechikdi' => 0, 'kelmadi' => 0, 'sababli' => 0];
    foreach ($yoq as $r) {
        if (isset($son[$r->holat])) {
            $son[$r->holat]++;
        }
    }
    $belgisiz = count($oquvchilar) - count($yoq);
    echo '<div class="tz-tut-kpi">';
    echo '<span class="tz-tut-pill">' . s($t('tut_jami')) . ': <b>' . count($oquvchilar) . '</b></span>';
    echo '<span class="tz-tut-pill ok">' . s($t('tut_h_keldi')) . ': <b>' . $son['keldi'] . '</b></span>';
    echo '<span class="tz-tut-pill warn">' . s($t('tut_h_kechikdi')) . ': <b>' . $son['kechikdi'] . '</b></span>';
    echo '<span class="tz-tut-pill bad">' . s($t('tut_h_kelmadi')) . ': <b>' . $son['kelmadi'] . '</b></span>';
    echo '<span class="tz-tut-pill">' . s($t('tut_h_sababli')) . ': <b>' . $son['sababli'] . '</b></span>';
    if ($belgisiz > 0) {
        echo '<span class="tz-tut-pill warn">' . s($t('tut_belgisiz')) . ': <b>' . $belgisiz . '</b></span>';
    }
    echo '</div>';

    if ($yozamanmi) {
        echo '<form method="post" action="' . $selfurl()->out(false) . '">';
        echo '<input type="hidden" name="sesskey" value="' . sesskey() . '">';
        echo '<input type="hidden" name="amal" value="yoqlama">';
    }
    echo '<table class="tz-tut-jadval"><thead><tr>'
        . '<th>#</th><th class="chap">' . s($t('tut_oquvchi')) . '</th>'
        . '<th>' . s($t('tut_turniket')) . '</th><th class="chap">' . s($t('tut_holat')) . '</th>'
        . '<th class="chap">' . s($t('tut_izoh')) . '</th></tr></thead><tbody>';
    $i = 0;
    foreach ($oquvchilar as $uid => $u) {
        $i++;
        $r = $yoq[$uid] ?? null;
        $kirdi = $turniket[(string) $u->idnumber] ?? 0;
        $sabab = $sabablar[(string) $u->idnumber] ?? '';
        // Default: saqlangan holat; bo'lmasa turniketdan o'tgan = keldi taklifi.
        $joriy = $r->holat ?? ($kirdi ? 'keldi' : '');
        echo '<tr><td>' . $i . '</td><td class="chap tz-tut-ism">' . s(fullname($u)) . '</td>';
        echo '<td>' . ($kirdi
            ? '<span class="tz-tut-pill ok" title="' . s($t('tut_turniket_dalil')) . '">'
                . userdate($kirdi, '%H:%M', $tz->getName()) . '</span>'
            : '<span class="tz-tut-pill xira">—</span>') . '</td>';
        echo '<td class="chap tz-tut-holatlar">';
        foreach (tutorpanel::HOLATLAR as $h) {
            if ($yozamanmi) {
                echo '<label class="tz-tut-radio ' . $h . ($joriy === $h ? ' faol' : '') . '">'
                    . '<input type="radio" name="holat[' . $uid . ']" value="' . $h . '"'
                    . ($joriy === $h ? ' checked' : '') . '> ' . s($t('tut_h_' . $h)) . '</label>';
            } else if ($joriy === $h) {
                echo '<span class="tz-tut-radio ' . $h . ' faol">' . s($t('tut_h_' . $h)) . '</span>';
            }
        }
        if ($sabab !== '') {
            echo ' <span class="tz-tut-pill" title="' . s($t('tut_sabab_frappe')) . '">'
                . s($sabab) . '</span>';
        }
        echo '</td><td class="chap">';
        if ($yozamanmi) {
            echo '<input type="text" name="izoh[' . $uid . ']" maxlength="255" value="'
                . s($r->izoh ?? '') . '" placeholder="…">';
        } else {
            echo s($r->izoh ?? '');
        }
        echo '</td></tr>';
    }
    if (!$oquvchilar) {
        echo '<tr><td colspan="5">' . s($t('tut_oquvchi_yoq')) . '</td></tr>';
    }
    echo '</tbody></table>';
    if ($yozamanmi) {
        echo '<div class="tz-tut-amal"><button type="submit" class="tz-tut-btn">'
            . s($t('tut_saqlash')) . '</button></div></form>';
    }

    // ---- kunlik hisobot ----
    $hisobot = tutorpanel::hisobot($sana, $guruh);
    echo '<div class="tz-tut-karta">';
    echo '<div class="tz-tut-karta-sarl">' . s($t('tut_hisobot')) . ' — ' . s($sana);
    if ($hisobot) {
        echo ' <span class="tz-tut-pill ok">' . s($t('tut_topshirilgan',
            userdate((int) $hisobot->timemodified, '%d.%m %H:%M', $tz->getName()))) . '</span>';
    } else {
        echo ' <span class="tz-tut-pill warn">' . s($t('tut_topshirilmagan')) . '</span>';
    }
    echo '</div>';
    if ($yozamanmi) {
        echo '<form method="post" action="' . $selfurl()->out(false) . '">'
            . '<input type="hidden" name="sesskey" value="' . sesskey() . '">'
            . '<input type="hidden" name="amal" value="hisobot">'
            . '<textarea name="matn" rows="3" required placeholder="'
            . s($t('tut_hisobot_ps')) . '">' . s($hisobot->matn ?? '') . '</textarea>'
            . '<div class="tz-tut-amal"><button type="submit" class="tz-tut-btn">'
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
    echo '<div class="tz-tut-kpi">';
    echo '<span class="tz-tut-pill">' . s($t('tut_jami')) . ': <b>' . count($hamma) . '</b></span>';
    echo '<span class="tz-tut-pill ' . ($qamrov >= count($hamma) ? 'ok' : 'warn') . '">'
        . s($t('tut_oy_qamrov')) . ': <b>' . $qamrov . ' / ' . count($hamma) . '</b></span>';
    echo '</div>';
    echo '<div class="tz-tut-sub">' . s($t('tut_otaona_izoh')) . '</div>';

    echo '<table class="tz-tut-jadval"><thead><tr>'
        . '<th>#</th><th class="chap">' . s($t('tut_oquvchi')) . '</th>'
        . '<th class="chap">' . s($t('tut_guruh')) . '</th>'
        . '<th class="chap">' . s($t('tut_oxirgi_aloqa')) . '</th>'
        . '<th>' . s($t('tut_shu_oy')) . '</th>'
        . ($yozamanmi ? '<th></th>' : '') . '</tr></thead><tbody>';
    $i = 0;
    foreach ($hamma as $uid => $u) {
        $i++;
        $x = $xulosa[$uid];
        echo '<tr><td>' . $i . '</td><td class="chap tz-tut-ism">' . s(fullname($u)) . '</td>';
        echo '<td class="chap">' . s($u->tutguruh) . '</td>';
        echo '<td class="chap">';
        if ($x->oxirgi) {
            echo userdate((int) $x->oxirgi->sana, '%d.%m.%Y', $tz->getName())
                . ' · ' . s($t('tut_t_' . $x->oxirgi->turi));
            $soni = count(tutorpanel::suhbatlar($uid, 10));
            echo ' <details class="tz-tut-tarix"><summary>' . s($t('tut_tarix', $soni))
                . '</summary>';
            foreach (tutorpanel::suhbatlar($uid, 10) as $srow) {
                echo '<div class="tz-tut-suhbat"><b>'
                    . userdate((int) $srow->sana, '%d.%m.%Y', $tz->getName())
                    . ' · ' . s($t('tut_t_' . $srow->turi)) . '</b>'
                    . ($srow->munosabat !== '' ? ' · ' . s($t('tut_m_' . $srow->munosabat)) : '')
                    . '<div>' . nl2br(s($srow->xulosa)) . '</div>'
                    . ($srow->natija !== '' ? '<div class="tz-tut-sub">'
                        . s($t('tut_natija')) . ': ' . nl2br(s($srow->natija)) . '</div>' : '')
                    . '</div>';
            }
            echo '</details>';
        } else {
            echo '<span class="tz-tut-pill xira">' . s($t('tut_aloqa_yoq')) . '</span>';
        }
        echo '</td>';
        echo '<td>' . ($x->oy_soni > 0
            ? '<span class="tz-tut-pill ok">✓ ' . $x->oy_soni . '</span>'
            : '<span class="tz-tut-pill bad">✗</span>') . '</td>';
        if ($yozamanmi) {
            echo '<td class="chap"><details class="tz-tut-forma"><summary class="tz-tut-chip">'
                . s($t('tut_suhbat_qosh')) . '</summary>';
            echo '<form method="post" action="' . $selfurl()->out(false) . '">'
                . '<input type="hidden" name="sesskey" value="' . sesskey() . '">'
                . '<input type="hidden" name="amal" value="suhbat">'
                . '<input type="hidden" name="guruh" value="' . s($u->tutgk) . '">'
                . '<input type="hidden" name="studentuserid" value="' . $uid . '">';
            echo '<label>' . s($t('tut_sana')) . ' <input type="date" name="ssana" value="'
                . s($bugun) . '" max="' . s($bugun) . '"></label>';
            echo '<label>' . s($t('tut_turi')) . ' <select name="turi">';
            foreach (tutorpanel::SUHBAT_TURLARI as $tt) {
                echo '<option value="' . $tt . '">' . s($t('tut_t_' . $tt)) . '</option>';
            }
            echo '</select></label>';
            echo '<label>' . s($t('tut_xulosa')) . ' <textarea name="xulosa" rows="2" required></textarea></label>';
            echo '<label>' . s($t('tut_natija')) . ' <textarea name="natija" rows="2"></textarea></label>';
            echo '<label>' . s($t('tut_munosabat')) . ' <select name="munosabat">'
                . '<option value=""></option>';
            foreach (tutorpanel::MUNOSABATLAR as $mm) {
                echo '<option value="' . $mm . '">' . s($t('tut_m_' . $mm)) . '</option>';
            }
            echo '</select></label>';
            echo '<button type="submit" class="tz-tut-btn">' . s($t('tut_saqlash')) . '</button>';
            echo '</form></details></td>';
        }
        echo '</tr>';
    }
    echo '</tbody></table>';
}

// ======================================================= 3. DARS JADVALI
if ($view === 'jadval') {
    foreach ($guruhlarim as $gk => $gnom) {
        $rows = timetable::for_group($year, $gk);
        echo '<div class="tz-tut-karta"><div class="tz-tut-karta-sarl">' . s($gnom) . '</div>';
        if (!$rows) {
            echo '<div class="tz-tut-sub">' . s($t('tut_jadval_yoq')) . '</div></div>';
            continue;
        }
        $matritsa = [];
        $maxdars = 0;
        foreach ($rows as $r) {
            $matritsa[(int) $r->lessonno][(int) $r->dayno][] = $r;
            $maxdars = max($maxdars, (int) $r->lessonno);
        }
        echo '<div class="tz-tut-orab"><table class="tz-tut-jadval"><thead><tr><th>#</th>';
        for ($d = 1; $d <= 5; $d++) {
            echo '<th>' . s(timetable::kun_nomi($d)) . '</th>';
        }
        echo '</tr></thead><tbody>';
        for ($n = 1; $n <= $maxdars; $n++) {
            echo '<tr><td>' . $n . '</td>';
            for ($d = 1; $d <= 5; $d++) {
                echo '<td class="chap">';
                foreach ($matritsa[$n][$d] ?? [] as $r) {
                    echo '<div class="tz-tut-dars"><b>' . s($r->subjectname) . '</b>'
                        . ($r->starttime ? ' <span class="tz-tut-sub">' . s($r->starttime)
                            . '–' . s($r->endtime) . '</span>' : '')
                        . ($r->teachername ? '<br><span class="tz-tut-sub">'
                            . s($r->teachername) . '</span>' : '')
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
    $sananav();

    $davomat = tutorpanel::dars_davomat(array_keys($oquvchilar), $sana);
    $stat = tutorpanel::dars_statistika(array_keys($oquvchilar), $sana, 7);
    $maxdars = 0;
    foreach ($davomat as $darslar) {
        foreach (array_keys($darslar) as $n) {
            $maxdars = max($maxdars, $n);
        }
    }
    $maxdars = max($maxdars, 1);

    echo '<div class="tz-tut-sub">' . s($t('tut_davomat_izoh')) . '</div>';
    echo '<div class="tz-tut-orab"><table class="tz-tut-jadval"><thead><tr>'
        . '<th>#</th><th class="chap">' . s($t('tut_oquvchi')) . '</th>';
    for ($n = 1; $n <= $maxdars; $n++) {
        echo '<th>' . $n . '</th>';
    }
    echo '<th>' . s($t('tut_7kun')) . '</th></tr></thead><tbody>';
    $belgi = ['present' => ['✓', 'ok'], 'absent' => ['✗', 'bad'],
              'late' => ['K', 'warn'], 'excused' => ['S', 'xira']];
    $i = 0;
    foreach ($oquvchilar as $uid => $u) {
        $i++;
        echo '<tr><td>' . $i . '</td><td class="chap tz-tut-ism">' . s(fullname($u)) . '</td>';
        for ($n = 1; $n <= $maxdars; $n++) {
            $r = $davomat[$uid][$n] ?? null;
            if (!$r) {
                echo '<td class="tz-tut-xira">·</td>';
                continue;
            }
            [$b, $cls] = $belgi[$r->attendance] ?? ['?', ''];
            $title = $r->fan . ' — ' . lesson::attend_label($r->attendance)
                . ($r->latemin ? ' (' . $r->latemin . ' min)' : '');
            echo '<td class="tz-tut-' . $cls . '" title="' . s($title) . '">' . $b . '</td>';
        }
        $st = $stat[$uid];
        echo '<td class="chap">';
        if ($st->absent) {
            echo '<span class="tz-tut-pill bad">' . s($t('tut_yoq_soni', $st->absent)) . '</span> ';
        }
        if ($st->late) {
            echo '<span class="tz-tut-pill warn">' . s($t('tut_kech_soni', $st->late)) . '</span>';
        }
        if (!$st->absent && !$st->late) {
            echo '<span class="tz-tut-pill ok">✓</span>';
        }
        echo '</td></tr>';
    }
    if (!$oquvchilar) {
        echo '<tr><td colspan="' . ($maxdars + 3) . '">' . s($t('tut_oquvchi_yoq')) . '</td></tr>';
    }
    echo '</tbody></table></div>';
    echo '<div class="tz-tut-sub">' . s($t('tut_davomat_legend')) . '</div>';
}

echo html_writer::end_div();
echo $OUTPUT->footer();
