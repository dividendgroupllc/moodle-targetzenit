<?php
// YANGI ISH (topshiriq) — beruvchi formasi.
//
// Nishon ikki ustunda: XODIMLAR (matritsa ruxsat berganlari, so'rov/buyruq
// yorlig'i bilan) va O'QUVCHILAR (avval guruh/kurs tanlanadi — GET bilan
// qayta yuklanadi, keyin o'quvchilar ro'yxati chiqadi). Muddat majburiy,
// default: +3 kun, 18:00. ICHKI_CRM_TOPSHIRIQ_ARXITEKTURA.md.

require(__DIR__ . '/../../config.php');

use local_targetzenit\ish;
use local_targetzenit\journal;
use local_targetzenit\lesson;
use local_targetzenit\output\shell;
use local_targetzenit\timetable;

require_login();
$context = context_system::instance();
$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/targetzenit/ish_yangi.php'));

$men = (int) $USER->id;
$daraja = ish::daraja($men);
if ($daraja === ish::D_OQUVCHI) {
    redirect(new moodle_url('/local/targetzenit/oquvchi_portal.php'));
}

$t = fn(string $k, $a = null) => get_string($k, 'local_targetzenit', $a);
$manba = optional_param('manba', '', PARAM_RAW_TRIMMED);   // "guruh:7 A" | "kurs:123"

// ---------------------------------------------- O'QUVCHI MANBALARI RO'YXATI
// Zavuch+ : barcha guruhlar; oddiy xodim: o'z tutor-guruhlari + o'z kurslari.
$yil = (string) timetable::current_year();
$manbalar = [];   // kod => nom
if ($daraja >= ish::D_ZAVUCH) {
    global $DB;
    $idnlar = $DB->get_fieldset_sql(
        "SELECT DISTINCT idnumber FROM {course} WHERE idnumber LIKE :p",
        ['p' => $yil . '::%']);
    $guruhlar = [];
    foreach ($idnlar as $idn) {
        $q = explode('::', (string) $idn);
        if (isset($q[1]) && $q[1] !== '') {
            $guruhlar[$q[1]] = true;
        }
    }
    $guruhlar = array_keys($guruhlar);
    natcasesort($guruhlar);
    foreach ($guruhlar as $g) {
        $manbalar['guruh:' . $g] = $g;
    }
} else {
    foreach (ish::tutor_guruhlari($men) as $g) {
        $manbalar['guruh:' . $g] = $t('ii_sinfim_yorliq', $g);
    }
    foreach (journal::my_courses($men, $yil) as $cid => $nom) {
        $manbalar['kurs:' . $cid] = $nom;
    }
}

// Tanlangan manbadagi o'quvchilar.
$oquvchilar = [];
if ($manba !== '' && isset($manbalar[$manba])) {
    [$turi, $qiymat] = explode(':', $manba, 2);
    if ($turi === 'guruh') {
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

// --------------------------------------------------------------- YUBORISH
if (optional_param('yubor', 0, PARAM_INT) && confirm_sesskey()) {
    $sana = required_param('sana', PARAM_RAW_TRIMMED);
    $soat = optional_param('soat', '18:00', PARAM_RAW_TRIMMED);
    $dt = DateTime::createFromFormat('Y-m-d H:i', $sana . ' ' . $soat,
        core_date::get_user_timezone_object());
    $muddat = $dt ? $dt->getTimestamp() : 0;

    $ijrochilar = array_merge(
        optional_param_array('xodimlar', [], PARAM_INT),
        optional_param_array('oquvchilar', [], PARAM_INT));
    if (optional_param('butunguruh', 0, PARAM_INT) && $oquvchilar) {
        $ijrochilar = array_merge($ijrochilar, array_keys($oquvchilar));
    }

    $data = (object) [
        'sarlavha' => required_param('sarlavha', PARAM_TEXT),
        'matn' => optional_param('matn', '', PARAM_TEXT),
        'muddat' => $muddat,
        'faylkerak' => optional_param('faylkerak', 0, PARAM_INT),
    ];
    $natija = ish::yarat($data, $ijrochilar);

    // Biriktirilgan fayllar — ish yaratildi, endi itemid bor.
    $xatolar = [];
    if (!empty($_FILES['fayllar']['name'][0] ?? '')) {
        $xatolar = ish::fayl_yukla(ish::FILEAREA, $natija->ishid, $men);
    }
    if ($natija->taqiq) {
        $xatolar[] = $t('ii_taqiq_ogoh', count($natija->taqiq));
    }
    redirect(new moodle_url('/local/targetzenit/ish.php', ['id' => $natija->ishid]),
        $xatolar ? implode(' · ', $xatolar) : $t('ii_yaratildi'), 0,
        $xatolar ? \core\output\notification::NOTIFY_WARNING
                 : \core\output\notification::NOTIFY_SUCCESS);
}

// ---------------------------------------------------------------- CHIZISH
shell::setup($PAGE, $t('ii_yangi'));
echo $OUTPUT->header();
shell::start_menu('ishlarim', $t('ii_yangi'), $t('ii_yangi_sub'),
    html_writer::link(new moodle_url('/local/targetzenit/ishlarim.php'),
        '← ' . $t('ii_panel'), ['class' => 'tz-dir-chip']),
    shell::ish_menu());

echo html_writer::start_div('tz-mur tz-ish');

echo html_writer::start_tag('form', ['method' => 'post',
    'enctype' => 'multipart/form-data', 'class' => 'tz-ish-forma']);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'yubor', 'value' => 1]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'manba', 'value' => $manba]);

// ---- matn qismi
echo html_writer::start_div('tz-mur-sec');
echo html_writer::div($t('ii_nima'), 'tz-dir-lab');
echo html_writer::empty_tag('input', ['type' => 'text', 'name' => 'sarlavha',
    'required' => 'required', 'maxlength' => 255, 'class' => 'tz-ish-kirit',
    'placeholder' => $t('ii_sarlavha_hint')]);
echo html_writer::tag('textarea', '', ['name' => 'matn', 'rows' => 4,
    'class' => 'tz-fb-ctext', 'placeholder' => $t('ii_matn_hint')]);
echo html_writer::end_div();

// ---- muddat + bayroqlar
echo html_writer::start_div('tz-mur-sec');
echo html_writer::div($t('ii_muddat'), 'tz-dir-lab');
echo html_writer::empty_tag('input', ['type' => 'date', 'name' => 'sana',
    'required' => 'required', 'class' => 'tz-ish-kirit tz-ish-sana',
    'value' => date('Y-m-d', time() + 3 * DAYSECS),
    'min' => date('Y-m-d')]);
echo html_writer::empty_tag('input', ['type' => 'time', 'name' => 'soat',
    'value' => '18:00', 'class' => 'tz-ish-kirit tz-ish-sana']);
echo html_writer::tag('label',
    html_writer::empty_tag('input', ['type' => 'checkbox', 'name' => 'faylkerak',
        'value' => 1]) . ' ' . $t('ii_faylkerak'),
    ['class' => 'tz-ish-check']);
echo html_writer::end_div();

// ---- nishon: xodimlar
$xodimlar = ish::xodimlar($men);
echo html_writer::start_div('tz-mur-sec');
echo html_writer::div($t('ii_xodimlar') . ' '
    . html_writer::tag('span', $t('ii_sorov_eslatma'), ['class' => 'tz-dir-sub']),
    'tz-dir-lab');
$opts = '';
foreach ($xodimlar as $uid => $x) {
    $opts .= html_writer::tag('option',
        s($x['nom']) . ($x['rejim'] === 'sorov' ? ' — ' . $t('ii_sorov') : ''),
        ['value' => $uid]);
}
echo html_writer::tag('select', $opts, ['name' => 'xodimlar[]',
    'multiple' => 'multiple', 'size' => 10, 'class' => 'tz-ish-tanla']);
echo html_writer::end_div();

// ---- nishon: o'quvchilar (avval guruh/kurs tanlanadi)
if ($manbalar) {
    echo html_writer::start_div('tz-mur-sec');
    echo html_writer::div($t('ii_oquvchilar'), 'tz-dir-lab');
    $opts = html_writer::tag('option', $t('ii_manba_tanla'), ['value' => '']);
    foreach ($manbalar as $kod => $nom) {
        $opts .= html_writer::tag('option', s($nom), array_merge(['value' => $kod],
            $kod === $manba ? ['selected' => 'selected'] : []));
    }
    // GET bilan qayta yuklash — forma ma'lumotini yo'qotmaslik uchun manba
    // tanlagich ALOHIDA kichik formada emas, onchange'da GET'ga o'tadi
    // (kiritilgan sarlavha yo'qoladi — shuning uchun avval manba, keyin matn
    // yozish tavsiyasi hint'da).
    echo html_writer::tag('select', $opts, ['class' => 'tz-ish-tanla',
        'onchange' => "location.href='" . (new moodle_url('/local/targetzenit/ish_yangi.php'))->out(false)
            . "?manba=' + encodeURIComponent(this.value)"]);
    if ($oquvchilar) {
        $opts = '';
        foreach ($oquvchilar as $uid => $nom) {
            $opts .= html_writer::tag('option', s($nom), ['value' => $uid]);
        }
        echo html_writer::tag('select', $opts, ['name' => 'oquvchilar[]',
            'multiple' => 'multiple', 'size' => 10, 'class' => 'tz-ish-tanla']);
        echo html_writer::tag('label',
            html_writer::empty_tag('input', ['type' => 'checkbox',
                'name' => 'butunguruh', 'value' => 1]) . ' '
            . $t('ii_butunguruh', count($oquvchilar)),
            ['class' => 'tz-ish-check']);
    } else if ($manba !== '') {
        echo html_writer::div($t('ii_bosh'), 'tz-dir-sub');
    }
    echo html_writer::end_div();
}

// ---- fayllar
echo html_writer::start_div('tz-mur-sec');
echo html_writer::div($t('ii_fayllar_topshiriq'), 'tz-dir-lab');
echo html_writer::empty_tag('input', ['type' => 'file', 'name' => 'fayllar[]',
    'multiple' => 'multiple']);
echo html_writer::div($t('ii_fayl_hint',
    (object) ['mb' => round(ish::MAX_BYTES / 1048576), 'soni' => ish::MAX_FAYL]),
    'tz-dir-sub');
echo html_writer::end_div();

echo html_writer::tag('button', $t('ii_yuborish'),
    ['type' => 'submit', 'class' => 'tz-mur-btn tz-ish-yubor']);
echo html_writer::end_tag('form');

echo html_writer::end_div();
shell::end();
echo $OUTPUT->footer();
