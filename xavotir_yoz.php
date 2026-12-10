<?php
// XAVOTIR YOZISH — 2 daqiqalik forma (CPOMS modeli).
//
// Istalgan xodim istalgan o'quvchi haqida yozadi (signal to'siqsiz bo'lishi
// kerak). O'quvchi 360 kartadan kelganda studentid tayyor; bo'lmasa guruh/
// kurs orqali tanlanadi (ish_yangi.php naqshi). Kategoriya marshrutni
// belgilaydi — forma "kimga boradi"ni oldindan ko'rsatadi.

require(__DIR__ . '/../../config.php');

use local_targetzenit\ish;
use local_targetzenit\journal;
use local_targetzenit\lesson;
use local_targetzenit\output\shell;
use local_targetzenit\timetable;
use local_targetzenit\xavotir;

require_login();
$context = context_system::instance();
$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/targetzenit/xavotir_yoz.php'));

$men = (int) $USER->id;
if (ish::daraja($men) === ish::D_OQUVCHI) {
    redirect(new moodle_url('/local/targetzenit/oquvchi_portal.php'));
}

$t = fn(string $k, $a = null) => get_string($k, 'local_targetzenit', $a);
$studentid = optional_param('studentid', 0, PARAM_INT);
$manba = optional_param('manba', '', PARAM_RAW_TRIMMED);
$turi = optional_param('turi', 'xavotir', PARAM_ALPHA);   // xavotir | maqtov
$maqtovmi = $turi === 'maqtov';

// ---- o'quvchi tanlash manbalari (studentid berilmaganda)
$yil = (string) timetable::current_year();
$manbalar = [];
$oquvchilar = [];
if (!$studentid) {
    if (ish::hammasi_mumkin($men)) {
        global $DB;
        $idnlar = $DB->get_fieldset_sql(
            "SELECT DISTINCT idnumber FROM {course} WHERE idnumber LIKE :p",
            ['p' => $yil . '::%']);
        $g = [];
        foreach ($idnlar as $idn) {
            $q = explode('::', (string) $idn);
            if (!empty($q[1])) {
                $g[$q[1]] = true;
            }
        }
        $g = array_keys($g);
        natcasesort($g);
        foreach ($g as $gk) {
            $manbalar['guruh:' . $gk] = $gk;
        }
    } else {
        foreach (ish::tutor_guruhlari($men) as $gk) {
            $manbalar['guruh:' . $gk] = $t('ii_sinfim_yorliq', $gk);
        }
        foreach (journal::my_courses($men, $yil) as $cid => $nom) {
            $manbalar['kurs:' . $cid] = $nom;
        }
    }
    if ($manba !== '' && isset($manbalar[$manba])) {
        // DIQQAT: $turi EMAS — u sahifaning xavotir|maqtov rejimi (31-qator).
        [$mturi, $qiymat] = explode(':', $manba, 2);
        if ($mturi === 'guruh') {
            $oquvchilar = ish::guruh_oquvchilari($qiymat);
        } else {
            $cctx = context_course::instance((int) $qiymat, IGNORE_MISSING);
            if ($cctx) {
                foreach (lesson::students($cctx) as $s) {
                    $oquvchilar[(int) $s->id] = fullname($s);
                }
            }
        }
    }
}

// --------------------------------------------------------------- YUBORISH
if (optional_param('yubor', 0, PARAM_INT) && confirm_sesskey()) {
    if ($maqtovmi) {
        $sid = required_param('studentuserid', PARAM_INT);
        xavotir::maqtov_yoz((object) [
            'studentuserid' => $sid,
            'matn' => required_param('matn', PARAM_TEXT),
        ]);
        redirect(new moodle_url('/local/targetzenit/oquvchi360.php', ['userid' => $sid]),
            $t('xv_maqtov_yozildi'), 0, \core\output\notification::NOTIFY_SUCCESS);
    }
    $natija = xavotir::yoz((object) [
        'studentuserid' => required_param('studentuserid', PARAM_INT),
        'kategoriyaid' => required_param('kategoriyaid', PARAM_INT),
        'daraja' => optional_param('daraja', 'orta', PARAM_ALPHA),
        'maxfiy' => optional_param('maxfiy', 0, PARAM_INT),
        'matn' => required_param('matn', PARAM_TEXT),
    ]);
    $case = xavotir::get($natija->caseid);
    $qayt = $case && xavotir::korish_mumkin($case, $men)
        ? new moodle_url('/local/targetzenit/xcase.php', ['id' => $natija->caseid])
        : new moodle_url('/local/targetzenit/xavotirlar.php');
    redirect($qayt, $t('xv_yozildi'), 0, \core\output\notification::NOTIFY_SUCCESS);
}

// ---------------------------------------------------------------- CHIZISH
shell::setup($PAGE, $t($maqtovmi ? 'xv_maqtov_yoz' : 'xv_yoz'));
echo $OUTPUT->header();
shell::start_menu('ishlarim', $t($maqtovmi ? 'xv_maqtov_yoz' : 'xv_yoz'),
    $t($maqtovmi ? 'xv_maqtov_sub' : 'xv_yoz_sub'),
    html_writer::link(new moodle_url('/local/targetzenit/xavotirlar.php'),
        '← ' . $t('xv_panel'), ['class' => 'tz-dir-chip']),
    shell::ish_menu());

echo html_writer::start_div('tz-mur tz-ish');

// Agar topshiriq bermoqchi bo'lsa — chalkashlik himoyasi (6-bo'lim UX qoidasi).
if (!$maqtovmi) {
    echo html_writer::div($t('xv_vs_ish'), 'tz-dir-sub');
}

// Xavotir ↔ Maqtov almashgich (Starfish flag/kudos juftligi).
$alm = fn(string $tur, string $kalit) => html_writer::link(
    new moodle_url('/local/targetzenit/xavotir_yoz.php',
        ['turi' => $tur] + ($studentid ? ['studentid' => $studentid] : [])
        + ($manba !== '' ? ['manba' => $manba] : [])),
    $t($kalit), ['class' => 'tz-dir-tab' . ($turi === $tur ? ' tz-on' : '')]);
echo html_writer::div($alm('xavotir', 'xv_yoz') . $alm('maqtov', 'xv_maqtov_yoz'),
    'tz-dir-tabs');

echo html_writer::start_tag('form', ['method' => 'post', 'class' => 'tz-ish-forma']);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'yubor', 'value' => 1]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'manba', 'value' => $manba]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'turi', 'value' => $turi]);

// ---- o'quvchi
echo html_writer::start_div('tz-mur-sec');
echo html_writer::div($t('xv_oquvchi'), 'tz-dir-lab');
if ($studentid) {
    $st = core_user::get_user($studentid);
    echo html_writer::div(html_writer::tag('b', $st ? fullname($st) : '—')
        . ' · ' . s(ish::oquvchi_sinfi($studentid)));
    echo html_writer::empty_tag('input', ['type' => 'hidden',
        'name' => 'studentuserid', 'value' => $studentid]);
} else {
    $opts = html_writer::tag('option', $t('ii_manba_tanla'), ['value' => '']);
    foreach ($manbalar as $kod => $nom) {
        $opts .= html_writer::tag('option', s($nom), array_merge(['value' => $kod],
            $kod === $manba ? ['selected' => 'selected'] : []));
    }
    echo html_writer::tag('select', $opts, ['class' => 'tz-ish-tanla',
        'onchange' => "location.href='"
            . (new moodle_url('/local/targetzenit/xavotir_yoz.php'))->out(false)
            . "?turi=" . $turi . "&manba=' + encodeURIComponent(this.value)"]);
    if ($oquvchilar) {
        $opts = '';
        foreach ($oquvchilar as $uid => $nom) {
            $opts .= html_writer::tag('option', s($nom), ['value' => $uid]);
        }
        echo html_writer::tag('select', $opts, ['name' => 'studentuserid',
            'required' => 'required', 'size' => 8, 'class' => 'tz-ish-tanla']);
    } else if ($manba !== '') {
        echo html_writer::div($t('ii_bosh'), 'tz-dir-sub');
    }
}
echo html_writer::end_div();

// ---- kategoriya + daraja + maxfiy (maqtovda kerak emas)
if (!$maqtovmi) {
echo html_writer::start_div('tz-mur-sec');
echo html_writer::div($t('xv_kategoriya'), 'tz-dir-lab');
$opts = '';
foreach (xavotir::kategoriyalar() as $k) {
    $opts .= html_writer::tag('option',
        s($k->nom) . ' → ' . $t('xv_marshrut_' . $k->marshrut)
        . ((int) $k->maxfiy ? ' 🔒' : ''),
        ['value' => $k->id]);
}
echo html_writer::tag('select', $opts, ['name' => 'kategoriyaid',
    'required' => 'required', 'class' => 'tz-ish-tanla']);
$opts = '';
foreach (xavotir::DARAJALAR as $d) {
    $opts .= html_writer::tag('option', $t('xv_d_' . $d), array_merge(
        ['value' => $d], $d === 'orta' ? ['selected' => 'selected'] : []));
}
echo html_writer::tag('select', $opts, ['name' => 'daraja', 'class' => 'tz-dir-chip']);
echo html_writer::tag('label',
    html_writer::empty_tag('input', ['type' => 'checkbox', 'name' => 'maxfiy',
        'value' => 1]) . ' ' . $t('xv_maxfiy_belgi'),
    ['class' => 'tz-ish-check']);
echo html_writer::end_div();
}

// ---- matn
echo html_writer::start_div('tz-mur-sec');
echo html_writer::div($t($maqtovmi ? 'xv_maqtov_matn' : 'xv_matn'), 'tz-dir-lab');
echo html_writer::tag('textarea', '', ['name' => 'matn', 'rows' => 5,
    'required' => 'required', 'minlength' => $maqtovmi ? 10 : 20,
    'class' => 'tz-fb-ctext',
    'placeholder' => $t($maqtovmi ? 'xv_maqtov_hint' : 'xv_matn_hint')]);
echo html_writer::end_div();

echo html_writer::tag('button', $t($maqtovmi ? 'xv_maqtov_yubor' : 'xv_yuborish'),
    ['type' => 'submit', 'class' => 'tz-mur-btn tz-ish-yubor']);
echo html_writer::end_tag('form');

echo html_writer::end_div();
shell::end();
echo $OUTPUT->footer();
