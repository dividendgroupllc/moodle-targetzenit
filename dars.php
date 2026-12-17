<?php
// Dars kokpiti — o'qituvchining kundalik ish ekrani.
// Bitta sahifada: mavzu, uy vazifa, yo'qlama, baho va oldingi baholar jurnali.

require(__DIR__ . '/../../config.php');

use local_targetzenit\lesson;
use local_targetzenit\detention;
use local_targetzenit\mavzu;
use local_targetzenit\timetable;

$courseid = required_param('courseid', PARAM_INT);
$date = optional_param('date', date('Y-m-d'), PARAM_TEXT);
$lessonno = optional_param('lessonno', 0, PARAM_INT);

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
    $date = date('Y-m-d');
}

$course = get_course($courseid);
require_login($course);

$context = context_course::instance($course->id);
require_capability('local/targetzenit:teach', $context);

$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/targetzenit/dars.php',
    ['courseid' => $courseid, 'date' => $date, 'lessonno' => $lessonno]));
// TO'LIQ MAKET QOBIG'I: embedded layout — Moodle navbar/drawer/footer yo'q,
// top-bar va tablarni output\maket chizadi (2026-11-18 yakuniy qarori).
$PAGE->set_pagelayout('embedded');
$PAGE->set_title(format_string($course->fullname));
$PAGE->requires->css('/local/targetzenit/styles.css');

// Dars raqami berilmagan bo'lsa (jadvaldan emas, to'g'ridan-to'g'ri kirilgan)
// uni JADVALDAN aniqlaymiz. Aks holda hamma narsa "1-dars" ostiga yozilib,
// chorak jurnalidagi to'g'ri ustunda ko'rinmay qolardi.
if ($lessonno < 1) {
    $dow = (int) date('N', strtotime($date));
    $jadval = $DB->get_fieldset_select('local_targetzenit_timetable', 'lessonno',
        'courseidnumber = :c AND dayno = :d',
        ['c' => $course->idnumber, 'd' => $dow]);
    sort($jadval);
    $lessonno = $jadval ? (int) $jadval[0] : 1;
}

$dars = lesson::get_or_create($courseid, $date, $lessonno, (int) $USER->id);

// ---------------------------------------- KTP MAVZUSINI AVTO-BIRIKTIRISH
// Foydalanuvchi talabi (2026-12-08): «har kun darsni ochganda rejadagi mavzu
// avto biriktirilsin». Mavzu katagi BO'SH bo'lsa rejadagi mavzu faktga
// yoziladi va inputda value bo'lib turadi — o'qituvchi xohlasa o'zgartiradi
// (reja o'zgarmaydi, faqat fakt; yakuniy so'z o'qituvchida).
//
// `topicauto=1` izi qoladi (save_lesson $auto) — qo'lda yozilgandan farqi
// bilinsin. KELAJAK sanaga yozilmaydi: o'qituvchi ertangi darsni ochib
// ko'rgani «dars o'tildi» faktini tug'dirmasligi kerak. Bugun —
// `timetable::bugun()` (foydalanuvchi mintaqasi), date() EMAS: server UTC.
// Kurs idnumber: "{yil}::{guruh}::{fan}" — slot kaliti shundan yasaladi.
[$yilkalit, $guruhkalit, $fankalit] =
    array_pad(explode('::', (string) $course->idnumber), 3, '');
$rejaqator = $fankalit !== ''
    ? mavzu::slot_mavzusi($yilkalit, $date, $lessonno, $guruhkalit, $fankalit)
    : null;
$ktpmavzu = $rejaqator ? trim((string) $rejaqator->mavzu) : '';

if (trim((string) $dars->topic) === '' && $ktpmavzu !== ''
        && $date <= timetable::bugun()) {
    lesson::save_lesson((int) $dars->id, $ktpmavzu,
        (string) $dars->homework, (int) $USER->id, true);
    $dars = $DB->get_record('local_targetzenit_lesson', ['id' => $dars->id]);
}
// KELAJAK darsda fakt yozilmaydi, lekin reja KO'RINIB turadi: `$ktpmavzu`
// quyida mavzu inputining placeholder'i va izoh qatori bo'lib chiqadi —
// o'qituvchi istalgan sanani ochib «reja bo'yicha nima» ekanini ko'radi.

$students = lesson::students($context);

// ------------------------------------------------------------------ SAQLASH
// ---------------------------------------------- DOSKADAGI MATERIAL (bitta fayl)
// Alohida forma: asosiy saqlash formasining kodirovkasiga tegmaymiz
// (fayl yuklash `multipart/form-data` talab qiladi).
if (optional_param('material', 0, PARAM_INT) && confirm_sesskey()) {
    $xato = \local_targetzenit\material::save_upload((int) $dars->id, $context, 'materialfayl');
    redirect($PAGE->url,
        $xato ?: get_string('mt_saved', 'local_targetzenit'),
        null, $xato ? \core\output\notification::NOTIFY_ERROR
                    : \core\output\notification::NOTIFY_SUCCESS);
}
if (optional_param('materialoch', 0, PARAM_INT) && confirm_sesskey()) {
    \local_targetzenit\material::delete((int) $dars->id, $context);
    redirect($PAGE->url, get_string('mt_deleted', 'local_targetzenit'), null,
        \core\output\notification::NOTIFY_SUCCESS);
}

// Dars haqidagi izoh (AI tahlil inobatga oladi) — doska materiali kartidan.
if (optional_param('darsizoh', 0, PARAM_INT) && confirm_sesskey()) {
    $DB->set_field('local_targetzenit_lesson', 'ainote',
        \core_text::substr(trim(optional_param('ainote', '', PARAM_TEXT)), 0, 2000),
        ['id' => (int) $dars->id]);
    redirect($PAGE->url, get_string('ck_ainote_saved', 'local_targetzenit'), null,
        \core\output\notification::NOTIFY_SUCCESS);
}

// ------------------------------------------ DARS RESURSLARI (o'quvchiga)
if (optional_param('resfayl', 0, PARAM_INT) && confirm_sesskey()) {
    $xato = \local_targetzenit\lessonres::add_file((int) $dars->id, $context,
        'resursfayl', optional_param('restitle', '', PARAM_TEXT), (int) $USER->id);
    redirect($PAGE->url, $xato ?: get_string('res_saved', 'local_targetzenit'),
        null, $xato ? \core\output\notification::NOTIFY_ERROR
                    : \core\output\notification::NOTIFY_SUCCESS);
}
if (optional_param('reshavola', 0, PARAM_INT) && confirm_sesskey()) {
    $xato = \local_targetzenit\lessonres::add_link((int) $dars->id,
        optional_param('resurl', '', PARAM_RAW_TRIMMED),
        optional_param('restitle', '', PARAM_TEXT), (int) $USER->id);
    redirect($PAGE->url, $xato ?: get_string('res_saved', 'local_targetzenit'),
        null, $xato ? \core\output\notification::NOTIFY_ERROR
                    : \core\output\notification::NOTIFY_SUCCESS);
}
if ($resoch = optional_param('resoch', 0, PARAM_INT)) {
    require_sesskey();
    \local_targetzenit\lessonres::delete($resoch, (int) $dars->id, $context);
    redirect($PAGE->url, get_string('res_deleted', 'local_targetzenit'), null,
        \core\output\notification::NOTIFY_SUCCESS);
}

if (optional_param('saqla', 0, PARAM_INT) && confirm_sesskey()) {
    // Sahifada IKKITA saqlash formasi bor (mavzu/UV alohida, o'quvchilar
    // alohida — orasida material kartalari turadi, forma ichiga forma
    // kiritib bo'lmaydi). Shuning uchun har qism FAQAT o'zi yuborilganda
    // saqlanadi: mavzu formasi davomatni "hamma keldi"ga yozib yubormasin,
    // davomat formasi mavzuni o'chirmasin.
    $topic = optional_param('topic', null, PARAM_TEXT);
    if ($topic !== null) {
        lesson::save_lesson((int) $dars->id, $topic,
            optional_param('homework', '', PARAM_TEXT), (int) $USER->id);
    }

    $att = optional_param_array('att', [], PARAM_ALPHA);
    $grades = optional_param_array('grade', [], PARAM_RAW_TRIMMED);
    $comments = optional_param_array('comment', [], PARAM_TEXT);
    $hw = optional_param_array('hw', [], PARAM_ALPHA);
    $hwgrades = optional_param_array('hwgrade', [], PARAM_RAW_TRIMMED);

    $royxat_keldi = ($att || $grades || $comments || $hw || $hwgrades)
        ? $students : [];
    foreach ($royxat_keldi as $s) {
        lesson::save_record(
            (int) $dars->id,
            (int) $s->id,
            $att[$s->id] ?? 'present',
            $grades[$s->id] ?? null,
            $comments[$s->id] ?? '',
            $hw[$s->id] ?? null,
            $hwgrades[$s->id] ?? null
        );
    }

    // ------------------------------------------------ DETENTIONGA QOLDIRISH
    // Faqat O'QUVCHILAR formasi yuborilganda (`detform`) ko'riladi: mavzu
    // formasi saqlanganda belgilangan detentionlar bekor bo'lib ketmasin.
    //
    // Belgisi olingan (checkbox bo'sh) o'quvchining faol detentioni BEKOR qilinadi —
    // bu ataylab: o'qituvchi xato bosganini o'sha yerdan qaytara olishi kerak.
    if (optional_param('detform', 0, PARAM_INT)) {
      try {
        $det = optional_param_array('det', [], PARAM_INT);
        $detsabab = optional_param_array('detsabab', [], PARAM_ALPHA);
        $detizoh = optional_param_array('detizoh', [], PARAM_TEXT);
        $detslot = optional_param('detslot', 0, PARAM_INT);
        $faol = detention::for_lesson((int) $dars->id);
        foreach ($students as $s) {
            $bor = $faol[$s->id] ?? null;
            if (!empty($det[$s->id])) {
                detention::qoldir((int) $dars->id, (int) $s->id,
                    $detsabab[$s->id] ?? 'boshqa', $detizoh[$s->id] ?? '',
                    $detslot, (int) $USER->id);
            } else if ($bor) {
                detention::bekor((int) $bor->id, (int) $USER->id);
            }
        }
      } catch (\Throwable $e) {
        // Detention jadvali hali yaratilmagan bo'lsa (deploy cron'idan oldin)
        // o'qituvchining yo'qlama/bahosi SAQLANGAN bo'lib qolaveradi.
        debugging('detention saqlash: ' . $e->getMessage(), DEBUG_DEVELOPER);
      }
    }

    // Gradebook'da ko'rinishi uchun kurs yakuniy baholarini qayta hisoblash.
    try {
        \local_targetzenit\gradebook::regrade((int) $courseid);
    } catch (\Throwable $e) {
        \local_targetzenit\gradebook::xato_yoz($e, "regrade kurs $courseid");
    }
    redirect($PAGE->url, get_string('ck_saved', 'local_targetzenit'), null,
        \core\output\notification::NOTIFY_SUCCESS);
}

// ------------------------------------------------------------------- FIDBEK
// O'qituvchi direktorning fidbegiga JAVOB yozadi — forma `output\fidbek`
// da chiziladi, qabul qilish esa SHU YERDA bo'lishi kerak.
//
// NEGA ALOHIDA ESLATMA: forma avval shu sahifada chizilar edi-yu, hech kim
// qabul qilmasdi — javob jim yo'qolardi. Sahifada ikki forma bor (fidbek va
// jurnal), ikkisi ham shu URL ga yuboradi; `fblesson` bo'lsa — fidbek,
// `saqla` bo'lsa — jurnal.
if (\local_targetzenit\output\fidbek::handle()) {
    redirect($PAGE->url, get_string('fb_saved', 'local_targetzenit'), null,
        \core\output\notification::NOTIFY_SUCCESS);
}

$yozuvlar = lesson::records((int) $dars->id);

// Shu darsda detentionga qoldirilganlar (faol yozuvlar) — «Detention» ustuni
// ular bilan to'ldiriladi. try/catch: jadval hali yaratilmagan saytda (deploy
// cron'idan oldin) kokpit yiqilmasin.
try {
    $detlar = detention::for_lesson((int) $dars->id);
} catch (\Throwable $e) {
    $detlar = [];
}
// Jadvaldagi KECHKI darslar (shu kundan boshlab) — kokpitdagi tanlagich.
// Kechki blokdagi har qanday dars detention o'rni bo'la oladi; ro'yxat
// «Sinfim → O'z fanim → boshqa» tartibida (foydalanuvchi, 2026-12-17).
try {
    $detslotlar = detention::slotlar($fankalit, $guruhkalit,
        (string) $dars->lessondate);
} catch (\Throwable $e) {
    $detslotlar = [];
}

// Sarlavha uchun jadval qatori (vaqt · xona) va yozuv tugmasi holati —
// maketda ikkisi ham yuqori chiziqda turadi.
$jqator = $DB->get_record('local_targetzenit_timetable', [
    'courseidnumber' => $course->idnumber,
    'dayno' => (int) date('N', strtotime($date)),
    'lessonno' => $lessonno,
], 'id, starttime, endtime, room', IGNORE_MULTIPLE);
$audioyoq = !get_config('local_targetzenit', 'audioenabled');
$yozuv = $audioyoq ? null : \local_targetzenit\audio::get((int) $dars->id);
$fayl_bor = $yozuv && in_array($yozuv->status, \local_targetzenit\audio::FAYLLI, true);
$recurl = new moodle_url('/local/targetzenit/rec.php', ['lessonid' => $dars->id]);

// AI tahlil xulosasi va foizi — o'ng karta (qisqa) va pastki to'liq blok uchun.
$tahlilbor = $yozuv && !empty($yozuv->analysis);
$tahlilxulosa = '';
$tahlilfoiz = null;
if ($tahlilbor) {
    $j = json_decode((string) $yozuv->analysis, true);
    if (is_array($j)) {
        $tahlilxulosa = trim((string) ($j['summary'] ?? ''));
    }
    $f = $DB->get_record('local_targetzenit_fact',
        ['lessonid' => (int) $dars->id], 'id, overallscore');
    if ($f && $f->overallscore !== null) {
        $tahlilfoiz = (int) round((float) $f->overallscore);
    }
}

\local_targetzenit\output\maket::boshla('jadval');

// Maket kanvasi (qobiq ichida fon shaffof — sahifa foni allaqachon kulrang).
echo html_writer::start_div('tz-ishstoli-wrap tz-kokpit');

// ------------------------------------------------------------------ SARLAVHA
// Maket (pagebar): chapda sana · dars raqami, o'ngda uchta yo'nalish.
// Har tugma BOSHQA savolga javob beradi: Jadval — butun hafta; Bugungi
// darslar — shu kun (yozuv tugmalari bilan); Jurnal — butun chorak setkasi.
// «Mening darslarim» ATAYLAB YO'Q: u yuqori menyuda har sahifada turadi.
$sana_matni = userdate(strtotime($date), '%A, %d-%B %Y');
$vaqt_matni = '';
if ($jqator && $jqator->starttime) {
    $vaqt_matni = ' · ' . s($jqator->starttime)
        . ($jqator->endtime ? '–' . s($jqator->endtime) : '')
        . ($jqator->room ? ' · ' . s($jqator->room) : '');
}
// GURUH TANLAGICH (2026-11-18 talabi): sarlavhadagi guruh nomi — tanlanadigan
// ro'yxat, o'qituvchi o'zi dars o'tadigan istalgan sinfga shu yerdan o'tadi.
// `lessonno=0` ATAYLAB: yangi guruh/sanada para jadvaldan qayta aniqlanadi
// (dars.php tepasidagi avto-aniqlash), aks holda eski para yopishib qolardi.
$kurslar = \local_targetzenit\journal::my_courses((int) $USER->id,
    timetable::current_year());
if (count($kurslar) > 1) {
    // Oddiy ochiladigan ro'yxat (2026-11-18: qidiruv varianti olib tashlandi —
    // joylashuvi noqulay chiqdi; kichik shriftli dropdown'ning o'zi yetarli).
    $kurstanlov = html_writer::start_tag('form', ['method' => 'get',
        'action' => new moodle_url('/local/targetzenit/dars.php'),
        'class' => 'd-inline m-0']);
    $kurstanlov .= html_writer::empty_tag('input',
        ['type' => 'hidden', 'name' => 'date', 'value' => $date]);
    $kurstanlov .= html_writer::empty_tag('input',
        ['type' => 'hidden', 'name' => 'lessonno', 'value' => 0]);
    $kurstanlov .= html_writer::start_tag('select', ['name' => 'courseid',
        'class' => 'tz-kurs-sel', 'onchange' => 'this.form.submit()',
        'title' => get_string('ck_pickcourse', 'local_targetzenit')]);
    foreach ($kurslar as $cid => $nom) {
        $kurstanlov .= html_writer::tag('option', s($nom),
            ['value' => $cid] + ((int) $cid === (int) $courseid
                ? ['selected' => 'selected'] : []));
    }
    $kurstanlov .= html_writer::end_tag('select');
    $kurstanlov .= html_writer::end_tag('form');
} else {
    $kurstanlov = html_writer::tag('div', format_string($course->fullname),
        ['class' => 'tzp-h1']);
}

// SANA BOSHQARUVI: ‹ › va kalendar — o'tgan kunlarning kokpitini ham ochish
// mumkin (to'ldirish/ko'rish). Paralar har safar qayta aniqlanadi.
$sanaoldin = date('Y-m-d', strtotime($date . ' -1 day'));
$sanakeyin = date('Y-m-d', strtotime($date . ' +1 day'));
$sananav = html_writer::link(
        new moodle_url('/local/targetzenit/dars.php',
            ['courseid' => $courseid, 'date' => $sanaoldin, 'lessonno' => 0]),
        '‹', ['class' => 'tzp-btn tz-sana-btn'])
    . html_writer::start_tag('form', ['method' => 'get',
        'action' => new moodle_url('/local/targetzenit/dars.php'),
        'class' => 'd-inline m-0'])
    . html_writer::empty_tag('input',
        ['type' => 'hidden', 'name' => 'courseid', 'value' => $courseid])
    . html_writer::empty_tag('input',
        ['type' => 'hidden', 'name' => 'lessonno', 'value' => 0])
    . html_writer::empty_tag('input', ['type' => 'date', 'name' => 'date',
        'value' => $date, 'class' => 'tz-sana-input',
        'onchange' => 'this.form.submit()'])
    . html_writer::end_tag('form')
    . html_writer::link(
        new moodle_url('/local/targetzenit/dars.php',
            ['courseid' => $courseid, 'date' => $sanakeyin, 'lessonno' => 0]),
        '›', ['class' => 'tzp-btn tz-sana-btn']);

echo html_writer::div(
    html_writer::div(
        $kurstanlov
        . html_writer::div(
            $sananav
            . html_writer::tag('span',
                ' ' . $sana_matni . ' · '
                . get_string('ck_lessonno', 'local_targetzenit', $lessonno)
                . $vaqt_matni, ['class' => 'tz-sana-meta']),
            'tzp-sub mb-0 tz-sana-nav'),
        'tz-dars-bosh') .
    html_writer::div(
        html_writer::link(new moodle_url('/local/targetzenit/index.php', ['view' => 'week']),
            '← ' . get_string('timetable', 'local_targetzenit'),
            ['class' => 'btn btn-sm btn-outline-secondary me-2']) .
        ($audioyoq ? '' : html_writer::tag('button',
            ($fayl_bor ? '✓ ' : '● ')
            . get_string($fayl_bor ? 'au_rerecord' : 'au_record', 'local_targetzenit'),
            ['type' => 'button', 'id' => 'tz-rec-open',
             'class' => 'btn btn-sm me-2 '
                . ($fayl_bor ? 'btn-outline-secondary' : 'btn-danger'),
             'data-url' => $recurl->out(false)])) .
        html_writer::link(new moodle_url('/local/targetzenit/jurnal.php', ['courseid' => $courseid]),
            get_string('jurnal_link', 'local_targetzenit') . ' →',
            ['class' => 'btn btn-sm btn-primary'])),
    'tzp-pagebar'
);

// Maket tartibi: chapda mavzu/UV + o'quvchilar, o'ngda yozuv/AI/fidbek/jurnal.
echo html_writer::start_div('tzp-cols tz-kokpit-cols');
echo html_writer::start_div('tz-kokpit-chap');

// MAKET TARTIBI: quyidagi bloklar yozilgan joyida QOLADI, lekin chiqishi
// puferga olinib, formadan KEYIN joylanadi (chapda: materiallar; o'ngda:
// AI tahlil va fidbek). Kod ko'chirilsa diff o'qib bo'lmas edi — pufer
// bilan mantiq joyida, faqat tartib maketdagidek.
ob_start();

// --------------------------------------------- DOSKADAGI MATERIAL
// NEGA BU KERAK: AI tahlili faqat audioni ESHITADI, doskani KO'RMAYDI —
// shuning uchun tahlilda "ko'rgazmali vositalardan foydalanmadingiz" deb
// yozilardi, o'qituvchi slayd ko'rsatgan bo'lsa ham. Shu yerga biriktirilgan
// fayl tahlilga KIRADI va dalil sifatida hisobga olinadi.
$material = \local_targetzenit\material::get((int) $dars->id, $context);

echo html_writer::start_div('card mb-3');
echo html_writer::start_div('card-body');
echo html_writer::tag('h5', get_string('mt_title', 'local_targetzenit'),
    ['class' => 'card-title h6']);

if ($material) {
    $murl = \local_targetzenit\material::url((int) $dars->id, $context);
    $korinadi = \local_targetzenit\material::korinadimi($material);

    if (strpos($material->get_mimetype(), 'image/') === 0) {
        echo html_writer::div(
            html_writer::empty_tag('img', [
                'src' => $murl->out(false),
                'alt' => s($material->get_filename()),
                'style' => 'max-height:160px;max-width:100%;border:1px solid #ddd;border-radius:4px',
            ]), 'mb-2');
    }

    echo html_writer::div(
        html_writer::link($murl->out(false), s($material->get_filename()),
            ['target' => '_blank', 'rel' => 'noopener'])
        . ' · ' . \local_targetzenit\material::tur_nomi($material)
        . ' · ' . display_size($material->get_filesize()),
        'mb-2');

    echo html_writer::div(
        get_string($korinadi ? 'mt_aisees' : 'mt_notread', 'local_targetzenit'),
        'small ' . ($korinadi ? 'text-success' : 'text-warning') . ' mb-2');

    // O'chirish — alohida forma (tasdiq bilan)
    echo html_writer::start_tag('form', ['method' => 'post',
        'action' => $PAGE->url->out(false), 'class' => 'd-inline']);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey',
        'value' => sesskey()]);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'materialoch',
        'value' => 1]);
    echo html_writer::tag('button', get_string('mt_delete', 'local_targetzenit'),
        ['type' => 'submit', 'class' => 'btn btn-sm btn-outline-danger',
         'onclick' => 'return confirm('
            . json_encode(get_string('mt_delete_q', 'local_targetzenit')) . ')']);
    echo html_writer::end_tag('form');
}

// Yuklash formasi (fayl bor bo'lsa — almashtirish)
echo html_writer::start_tag('form', ['method' => 'post',
    'action' => $PAGE->url->out(false), 'enctype' => 'multipart/form-data',
    'class' => $material ? 'mt-3' : '']);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey',
    'value' => sesskey()]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'material',
    'value' => 1]);
echo html_writer::start_div('mb-2');
echo html_writer::empty_tag('input', [
    'type' => 'file',
    'name' => 'materialfayl',
    'class' => 'form-control',
    'accept' => 'image/png,image/jpeg,image/webp,image/gif,application/pdf,'
        . '.pdf,.png,.jpg,.jpeg,.webp,.gif,.pptx,.ppt,.docx,.doc',
    'required' => 'required',
]);
echo html_writer::end_div();
echo html_writer::tag('button',
    get_string($material ? 'mt_replace' : 'mt_upload', 'local_targetzenit'),
    ['type' => 'submit', 'class' => 'btn btn-sm btn-primary']);
echo html_writer::end_tag('form');

echo html_writer::tag('div', get_string('mt_hint', 'local_targetzenit',
    round(\local_targetzenit\material::MAX_BYTES / 1048576)),
    ['class' => 'text-muted small mt-2']);

// --- Dars haqida izoh: AI tahlil FORMATNI shu izohga moslaydi.
// Masalan "amaliy dars — men kamroq gapiraman, o'quvchilar daftarda masala
// ishlaydi" deyilsa, kam gapirish KAMCHILIK sifatida baholanmaydi.
echo html_writer::start_tag('form', ['method' => 'post',
    'action' => $PAGE->url->out(false), 'class' => 'mt-3']);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey',
    'value' => sesskey()]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'darsizoh',
    'value' => 1]);
echo html_writer::tag('label', get_string('ck_ainote', 'local_targetzenit'),
    ['for' => 'tz-ainote', 'class' => 'fw-bold d-block mb-1']);
echo html_writer::tag('textarea',
    s(trim((string) ($dars->ainote ?? ''))),
    ['id' => 'tz-ainote', 'name' => 'ainote', 'rows' => 2, 'maxlength' => 2000,
     'class' => 'form-control mb-2',
     'placeholder' => get_string('ck_ainote_ph', 'local_targetzenit')]);
echo html_writer::tag('button', get_string('ck_ainote_btn', 'local_targetzenit'),
    ['type' => 'submit', 'class' => 'btn btn-sm btn-outline-primary']);
echo html_writer::end_tag('form');

echo html_writer::end_div();
echo html_writer::end_div();

$chap_doska = ob_get_clean();   // doska materiali + AI izohi — UVdan keyin
ob_start();

// --------------------------------------------- DARS RESURSLARI
// Doska materialidan FARQI: u AI uchun bitta dalil-fayl, bu esa O'QUVCHIGA
// ko'rinadigan materiallar to'plami (slayd, video, interaktiv havola) —
// o'quvchi uyda `darsim.php` orqali ochadi.
$resurslar = \local_targetzenit\lessonres::rows((int) $dars->id);

echo html_writer::start_div('card mb-3');
echo html_writer::start_div('card-body');
echo html_writer::tag('h5', get_string('res_title', 'local_targetzenit'),
    ['class' => 'card-title h6']);

if ($resurslar) {
    echo html_writer::start_tag('ul', ['class' => 'list-unstyled tz-res-list mb-2']);
    foreach ($resurslar as $res) {
        $rurl = \local_targetzenit\lessonres::url_for($res, $context);
        $nom = \local_targetzenit\lessonres::nom($res, $context);
        $belgi = \local_targetzenit\lessonres::tur_belgisi($res, $context);
        $ochirurl = new moodle_url($PAGE->url,
            ['resoch' => (int) $res->id, 'sesskey' => sesskey()]);
        echo html_writer::tag('li',
            html_writer::tag('span', s($belgi), ['class' => 'badge text-bg-secondary tz-res-badge me-2'])
            . ($rurl
                ? html_writer::link($rurl, s($nom), ['target' => '_blank', 'rel' => 'noopener'])
                : s($nom))
            . ' ' . html_writer::link($ochirurl, '✕',
                ['class' => 'text-danger small ms-2',
                 'title' => get_string('res_delete', 'local_targetzenit'),
                 'onclick' => 'return confirm('
                    . json_encode(get_string('res_delete_q', 'local_targetzenit')) . ')']),
            ['class' => 'mb-1']);
    }
    echo html_writer::end_tag('ul');
} else {
    echo html_writer::tag('div', get_string('res_empty', 'local_targetzenit'),
        ['class' => 'text-muted small mb-2']);
}

// Fayl qo'shish (alohida forma — multipart)
echo html_writer::start_tag('form', ['method' => 'post',
    'action' => $PAGE->url->out(false), 'enctype' => 'multipart/form-data',
    'class' => 'd-flex flex-wrap align-items-center gap-2 mb-2']);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'resfayl', 'value' => 1]);
echo html_writer::empty_tag('input', ['type' => 'file', 'name' => 'resursfayl',
    'class' => 'form-control me-2', 'required' => 'required',
    'accept' => '.pdf,.pptx,.ppt,.docx,.doc,.png,.jpg,.jpeg,.webp,.gif,.mp4,.webm,.mp3,.m4a']);
echo html_writer::empty_tag('input', ['type' => 'text', 'name' => 'restitle',
    'class' => 'form-control form-control-sm me-2', 'maxlength' => 255,
    'placeholder' => get_string('res_titleph', 'local_targetzenit')]);
echo html_writer::tag('button', get_string('res_add', 'local_targetzenit'),
    ['type' => 'submit', 'class' => 'btn btn-sm btn-primary']);
echo html_writer::end_tag('form');

// Havola qo'shish
echo html_writer::start_tag('form', ['method' => 'post',
    'action' => $PAGE->url->out(false), 'class' => 'd-flex flex-wrap align-items-center gap-2']);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'reshavola', 'value' => 1]);
echo html_writer::empty_tag('input', ['type' => 'url', 'name' => 'resurl',
    'class' => 'form-control form-control-sm me-2 tz-res-url', 'required' => 'required',
    'placeholder' => get_string('res_urlph', 'local_targetzenit')]);
echo html_writer::empty_tag('input', ['type' => 'text', 'name' => 'restitle',
    'class' => 'form-control form-control-sm me-2', 'maxlength' => 255,
    'placeholder' => get_string('res_titleph', 'local_targetzenit')]);
echo html_writer::tag('button', get_string('res_addlink', 'local_targetzenit'),
    ['type' => 'submit', 'class' => 'btn btn-sm btn-outline-primary']);
echo html_writer::end_tag('form');

echo html_writer::tag('div', get_string('res_hint', 'local_targetzenit', (object) [
    'limit' => \local_targetzenit\lessonres::LIMIT,
    'mb' => round(\local_targetzenit\lessonres::MAX_BYTES / 1048576),
]), ['class' => 'text-muted small mt-2']);

echo html_writer::end_div();
echo html_writer::end_div();

$chap_res = ob_get_clean();   // dars resurslari (o'quvchiga) — UVdan keyin
ob_start();

// ---------------------------------------------------------- AI DARS TAHLILI
// Chizish `classes/output/tahlil.php` da — XUDDI SHU karta direktorning
// faqat-o'qish sahifasida (dars_tahlil.php) ham ko'rinadi. Kod nusxalansa,
// tahlil ramkasi o'zgarganda ikki sahifa boshqa-boshqa narsa ko'rsatardi.
echo \local_targetzenit\output\tahlil::render($dars);

$ong_tahlil = ob_get_clean();   // AI tahlil — o'ng ustunga
ob_start();

// Direktor fidbegi — o'qituvchi O'Z darsida ko'radi va JAVOB yozadi
// (suhbat bir tomonlama bo'lmasligi kerak). Ohang va "maxfiy" belgisi unga
// chiqmaydi: o'ziga ogohlantirish yozmaydi va javobini o'zidan yashira
// olmaydi — buni `fidbek::render` o'zi hal qiladi.
// Ochilishi bilan fidbek "ko'rildi" deb belgilanadi.
echo \local_targetzenit\output\fidbek::render((int) $dars->id,
    (int) ($dars->teacherid ?: $USER->id), $PAGE->url->out(false));

$ong_fidbek = ob_get_clean();   // direktor fidbegi — o'ng ustunning PASTIDA
                                // (2026-11-18 talabi: fidbek jurnal ostida tursin)

echo html_writer::start_tag('form', ['method' => 'post', 'action' => $PAGE->url->out(false)]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'saqla', 'value' => 1]);

// ------------------------------------------------------- MAVZU VA UY VAZIFA
echo html_writer::start_div('card mb-3');
echo html_writer::start_div('card-body');

echo html_writer::label(get_string('topic', 'local_targetzenit'), 'tz-topic', true, ['class' => 'fw-bold']);
echo html_writer::empty_tag('input', [
    'type' => 'text', 'id' => 'tz-topic', 'name' => 'topic',
    'value' => $dars->topic, 'class' => 'form-control'
        . ($ktpmavzu !== '' ? ' mb-1' : ' mb-3'),
    // Reja bor-u, fakt hali yozilmagan (kelajak dars) — reja placeholder
    // bo'lib turadi: katak bo'sh ko'rinmasin.
    'placeholder' => $ktpmavzu !== ''
        ? $ktpmavzu : get_string('ck_topicph', 'local_targetzenit'),
]);
if ($ktpmavzu !== '' && $ktpmavzu !== trim((string) $dars->topic)) {
    // Reja bilan fakt FARQLI (yoki fakt hali yo'q) — rejani ko'rsatib
    // qo'yamiz: o'qituvchi «reja bo'yicha nima edi»ni kokpitdan chiqmay
    // ko'radi. Fakt rejaga teng bo'lsa bu qator shovqin, chiqarilmaydi.
    echo html_writer::div('📘 ' . get_string('ck_ktp', 'local_targetzenit',
        format_string($ktpmavzu)), 'text-muted small mb-3');
}

echo html_writer::label(get_string('homework', 'local_targetzenit'), 'tz-hw', true, ['class' => 'fw-bold']);
echo html_writer::empty_tag('input', [
    'type' => 'text', 'id' => 'tz-hw', 'name' => 'homework',
    'value' => $dars->homework, 'class' => 'form-control',
    'placeholder' => get_string('ck_homeworkph', 'local_targetzenit'),
]);

echo html_writer::div(
    html_writer::empty_tag('input', ['type' => 'submit',
        'value' => get_string('ck_save', 'local_targetzenit'),
        'class' => 'btn btn-sm btn-primary']),
    'mt-1');
echo html_writer::end_div();
echo html_writer::end_div();
echo html_writer::end_tag('form');   // mavzu/UV formasi shu yerda tugaydi

// 2026-11-18: ikkala material bo'limi KARTA emas, TUGMA — joy tejash uchun.
// Tugma bosilganda kichik MODAL oynada o'sha bo'limning to'liq tarkibi
// (yuklash/o'chirish/ro'yxat) ochiladi. Fayllar avvalgidek Moodle fayl
// omborida (kurs kontekstida) saqlanadi va shu yerdan/darsim'dan qayta
// yuklab olinadi; kurs sahifasining resurs bo'limiga modul qilib chiqarish —
// mavzu-section bosqichi bilan birga keladi.
echo html_writer::div(
    html_writer::tag('button',
        '📎 ' . get_string('ck_btn_res', 'local_targetzenit')
        . html_writer::tag('span', (string) count($resurslar),
            ['class' => 'tzp-cnt ms-2']),
        ['type' => 'button', 'class' => 'btn btn-outline-primary me-2',
         'data-modal' => 'tz-modal-res'])
    . html_writer::tag('button',
        '🧠 ' . get_string('ck_btn_doska', 'local_targetzenit')
        . html_writer::tag('span', $material ? '1' : '0',
            ['class' => 'tzp-cnt ms-2']),
        ['type' => 'button', 'class' => 'btn btn-outline-primary',
         'data-modal' => 'tz-modal-doska']),
    'tz-material-btnlar mb-3');

$modal = static function (string $id, string $ich): string {
    return html_writer::div(
        html_writer::div(
            html_writer::tag('button', '✕',
                ['type' => 'button', 'class' => 'tz-modal-yop',
                 'title' => get_string('ck_yopish', 'local_targetzenit')])
            . $ich,
            'tz-modal-quti'),
        'tz-modal', ['id' => $id, 'hidden' => 'hidden']);
};
echo $modal('tz-modal-res', $chap_res);
echo $modal('tz-modal-doska', $chap_doska);

$PAGE->requires->js_amd_inline("
    require([], function() {
        document.querySelectorAll('[data-modal]').forEach(function(b) {
            b.addEventListener('click', function() {
                var m = document.getElementById(b.getAttribute('data-modal'));
                if (m) { m.hidden = false; }
            });
        });
        document.querySelectorAll('.tz-modal').forEach(function(m) {
            m.addEventListener('click', function(e) {
                if (e.target === m) { m.hidden = true; }   // fon bosilsa yopiladi
            });
            var yop = m.querySelector('.tz-modal-yop');
            if (yop) {
                yop.addEventListener('click', function() { m.hidden = true; });
            }
        });
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                document.querySelectorAll('.tz-modal').forEach(function(m) {
                    m.hidden = true;
                });
            }
        });
    });
");

// O'quvchilar formasi (davomat/baho/UV tekshiruvi) — alohida forma.
echo html_writer::start_tag('form', ['method' => 'post', 'action' => $PAGE->url->out(false)]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'saqla', 'value' => 1]);
// `detform` — bu forma detentionlarni ham olib keladi degan belgi (mavzu formasi
// saqlanganda belgilangan detentionlar bekor bo'lib ketmasligi uchun, dars.php
// yuqorisidagi DETENTION blokiga qarang).
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'detform', 'value' => 1]);

// ------------------------------------------------- O'QUVCHILAR: YO'QLAMA+BAHO
// UV TEKSHIRUVI O'TGAN DARS HAQIDA: bugun tekshiriladigan uy vazifa OLDINGI
// darsda berilgan. Shuning uchun UV matni va fayl-topshiriq holati (assign)
// oldingi darsdan o'qiladi; `hwstatus` esa SHU darsning yozuviga saqlanadi —
// "bugun UVni tekshirdim" fakti bugungi davomat bilan bitta qatorda turadi.
$oldingi = null;
$topshirgan = [];
$rows = $DB->get_records_select('local_targetzenit_lesson',
    "courseid = :c AND (lessondate < :d1 OR (lessondate = :d2 AND lessonno < :n))",
    ['c' => $courseid, 'd1' => $date, 'd2' => $date, 'n' => $lessonno],
    'lessondate DESC, lessonno DESC', '*', 0, 1);
if ($rows) {
    $oldingi = reset($rows);
    if (!empty($oldingi->assigncmid)) {
        $cm = get_coursemodule_from_id('assign', (int) $oldingi->assigncmid,
            0, false, IGNORE_MISSING);
        if ($cm) {
            // latest=1 — qayta topshirishlarda faqat oxirgi urinish.
            $topshirgan = $DB->get_records_sql_menu("
                SELECT userid, status
                  FROM {assign_submission}
                 WHERE assignment = :a AND latest = 1",
                ['a' => (int) $cm->instance]);
        }
    }
}

if (!$students) {
    echo $OUTPUT->notification(get_string('ck_nostudents', 'local_targetzenit'), 'warn');
} else {
    if ($oldingi && trim((string) $oldingi->homework) !== '') {
        echo html_writer::div(
            get_string('ck_hwfrom', 'local_targetzenit', (object) [
                'sana' => userdate(strtotime($oldingi->lessondate), '%d.%m'),
                'matn' => format_string($oldingi->homework),
            ]),
            'text-muted small mb-1');
    }

    // DETENTION DARSI — butun forma uchun bitta tanlov.
    // Detentionning o'z vaqti yo'q: u JADVALDAGI KECHKI dars (prodda 9–10-para,
    // 16:10–17:35). Shuning uchun bu yerda sana emas, SLOT tanlanadi — vaqt,
    // xona va mas'ul o'qituvchi o'sha slotdan yozuvga ko'chadi.
    if (!$detslotlar) {
        // Jadvalda yaqin kunlarda kechki dars yo'q — ustun baribir chiziladi,
        // lekin belgilash foydasiz bo'lardi, shuning uchun ogohlantiramiz.
        echo html_writer::div(get_string('det_slot_yoq', 'local_targetzenit'),
            'tz-det-bar text-muted small');
    } else {
        // Uch guruh: o'z sinfining kechki darsi (bola odatda o'sha yerda
        // qoladi) → o'z fani → qolgan kechki darslar.
        $guruhlar = [
            'det_slot_sinfim' => [],
            'det_slot_ozfanim' => [],
            'det_slot_boshqa' => [],
        ];
        foreach ($detslotlar as $sl) {
            $kalit = !empty($sl->ozsinfi) ? 'det_slot_sinfim'
                : (!empty($sl->ozfani) ? 'det_slot_ozfanim' : 'det_slot_boshqa');
            $guruhlar[$kalit][] = $sl;
        }
        $sel = html_writer::start_tag('select', ['name' => 'detslot',
            'id' => 'detslot', 'class' => 'form-control form-control-sm tz-det-slot']);
        foreach ($guruhlar as $lab => $list) {
            if (!$list) {
                continue;
            }
            $sel .= html_writer::start_tag('optgroup',
                ['label' => get_string($lab, 'local_targetzenit')]);
            foreach ($list as $sl) {
                $sel .= html_writer::tag('option', detention::slot_label($sl),
                    ['value' => (int) $sl->id]);
            }
            $sel .= html_writer::end_tag('optgroup');
        }
        $sel .= html_writer::end_tag('select');

        echo html_writer::div(
            html_writer::tag('label', get_string('det_slot', 'local_targetzenit'),
                ['for' => 'detslot', 'class' => 'tz-det-sana-lab'])
            . $sel
            . html_writer::tag('span', get_string('det_slot_info', 'local_targetzenit'),
                ['class' => 'text-muted small']),
            'tz-det-bar');
    }

    $t = new html_table();
    $t->head = ['#', get_string('student', 'local_targetzenit'),
        get_string('attendance', 'local_targetzenit'),
        get_string('grade', 'local_targetzenit') . ' (1–' . lesson::MAX_GRADE . ')',
        get_string('ck_hwcol', 'local_targetzenit'),
        get_string('ck_hwgrade', 'local_targetzenit'),
        get_string('ck_hwfile', 'local_targetzenit'),
        get_string('det_col', 'local_targetzenit'),
        get_string('comment', 'local_targetzenit')];
    $t->attributes['class'] = 'generaltable tz-dars';
    $t->colclasses = ['tz-n', 'tz-ism', 'tz-att', 'tz-baho',
        'tz-hw', 'tz-hwbaho', 'tz-hwfayl', 'tz-det', 'tz-izoh'];

    // «Bola maktabdami?» — turniket (kirdi / chiqib ketgan / kelmagan) +
    // tutor yo'qlamasi + sabab belgisi, shu DARS SANASI uchun. O'qituvchi
    // yo'qlama qilayotganda ism ostida ko'rib turadi. try/catch: yangilanish
    // yarim qolgan saytda kokpit yiqilmasin.
    try {
        $maktab = \local_targetzenit\tutorpanel::maktab_holati($students, (string) $dars->lessondate);
    } catch (\Throwable $e) {
        $maktab = [];
    }
    $mkchips = function (?stdClass $m): string {
        if (!$m) {
            return '';
        }
        $c = [];
        if ($m->kirdi) {
            $c[] = html_writer::tag('span', '↘ ' . userdate($m->kirdi, '%H:%M'),
                ['class' => 'tz-dir-chip tz-dir-good',
                 'title' => get_string('tut_turniket_dalil', 'local_targetzenit')]);
            if ($m->oxirgi_yonalish === 'chiqdi') {
                $c[] = html_writer::tag('span', '↗ ' . userdate($m->oxirgi_vaqt, '%H:%M'),
                    ['class' => 'tz-dir-chip tz-dir-warning',
                     'title' => get_string('tut_chiqib_ketgan', 'local_targetzenit')]);
            }
        } else {
            $c[] = html_writer::tag('span',
                '∅ ' . get_string('ck_mk_kirmagan', 'local_targetzenit'),
                ['class' => 'tz-dir-chip tz-dir-critical',
                 'title' => get_string('tut_kirmagan', 'local_targetzenit')]);
        }
        if ($m->tutor_holat) {
            $cls = ['keldi' => 'tz-dir-good', 'kechikdi' => 'tz-dir-warning',
                    'kelmadi' => 'tz-dir-critical', 'sababli' => ''][$m->tutor_holat] ?? '';
            $c[] = html_writer::tag('span',
                get_string('ck_mk_tutor', 'local_targetzenit') . ': '
                    . get_string('tut_h_' . $m->tutor_holat, 'local_targetzenit'),
                ['class' => trim('tz-dir-chip ' . $cls)]);
        }
        if ($m->sabab) {
            $c[] = html_writer::tag('span', s($m->sabab),
                ['class' => 'tz-dir-chip',
                 'title' => get_string('tut_sabab_frappe', 'local_targetzenit')]);
        }
        return html_writer::div(implode(' ', $c), 'tz-mk');
    };

    // ------------------------------------------------------ DETENTION KATAGI
    // Tugma = checkbox + yorliq (yo'qlama tugmalari bilan bir xil naqsh:
    // `tz-radio` + `tz-att-label`). Belgilansa — ostida SABAB tanlagichi
    // ochiladi (CSS, JS siz). Club sloti butun forma uchun bitta — setka tepasida.
    //
    // Allaqachon qoldirilgan bo'lsa: checkbox belgilangan turadi va yonida
    // club nomi + kuni (yoki davomat holati) chipi chiqadi. Belgini olib
    // saqlash = bekor qilish.
    $detkatak = function (\stdClass $s) use ($detlar): string {
        $bor = $detlar[$s->id] ?? null;
        $id = "det-{$s->id}";
        $chk = html_writer::empty_tag('input', [
                'type' => 'checkbox', 'name' => "det[{$s->id}]", 'value' => 1,
                'id' => $id, 'class' => 'tz-radio tz-det-chk',
            ] + ($bor ? ['checked' => 'checked'] : []));
        $lbl = html_writer::tag('label',
            get_string('det_btn', 'local_targetzenit'),
            ['for' => $id, 'class' => 'tz-att-label tz-det-label',
             'title' => get_string('det_btn_help', 'local_targetzenit')]);

        $sabab = html_writer::start_tag('select', [
            'name' => "detsabab[{$s->id}]",
            'class' => 'form-control form-control-sm tz-det-sel']);
        foreach (\local_targetzenit\detention::SABAB as $k) {
            $sabab .= html_writer::tag('option',
                \local_targetzenit\detention::sabab_label($k),
                ['value' => $k]
                + (($bor && $bor->sabab === $k) ? ['selected' => 'selected'] : []));
        }
        $sabab .= html_writer::end_tag('select');
        $sabab .= html_writer::empty_tag('input', [
            'type' => 'text', 'name' => "detizoh[{$s->id}]",
            'value' => $bor->izoh ?? '', 'maxlength' => 255,
            'class' => 'form-control form-control-sm tz-det-izoh',
            'placeholder' => get_string('det_izoh_ph', 'local_targetzenit')]);

        // Holat chipi — detention o'tib bo'lgan bo'lsa (keldi/kelmadi) ko'rinadi.
        $chip = '';
        if ($bor && $bor->holat !== 'belgilandi') {
            $chip = html_writer::tag('span',
                \local_targetzenit\detention::holat_label((string) $bor->holat),
                ['class' => 'tz-dir-chip '
                    . ($bor->holat === 'keldi' ? 'tz-dir-good' : 'tz-dir-critical')]);
        } else if ($bor) {
            $chip = html_writer::tag('span',
                userdate(strtotime((string) $bor->sana), '%d.%m')
                    . ' ' . s((string) $bor->boshvaqt)
                    . ($bor->clubname ? ' · ' . s((string) $bor->clubname) : ''),
                ['class' => 'tz-dir-chip',
                 'title' => s((string) ($bor->clubname ?? ''))]);
        }

        return html_writer::div($chk . $lbl . $chip
            . html_writer::div($sabab, 'tz-det-more'), 'tz-det-cell');
    };

    $n = 0;
    foreach ($students as $s) {
        $n++;
        $y = $yozuvlar[$s->id] ?? null;
        $joriy = $y->attendance ?? 'present';

        $tugmalar = '';
        foreach (array_keys(lesson::ATTEND) as $kalit) {
            $nom = lesson::attend_label($kalit);
            $id = "att-{$s->id}-{$kalit}";
            $tugmalar .= html_writer::empty_tag('input', [
                    'type' => 'radio', 'name' => "att[{$s->id}]", 'value' => $kalit,
                    'id' => $id, 'class' => 'tz-radio',
                ] + ($joriy === $kalit ? ['checked' => 'checked'] : []));
            $tugmalar .= html_writer::tag('label', $nom,
                ['for' => $id, 'class' => 'tz-att-label tz-att-' . $kalit]);
        }

        // UV holati: saqlanmagan bo'lsa-yu fayl topshirilgan bo'lsa,
        // «bajardi» AVTO-TAKLIF qilinadi (o'qituvchi o'zgartira oladi).
        $fayl = $topshirgan[$s->id] ?? null;
        $hwjoriy = $y->hwstatus ?? null;
        if ($hwjoriy === null && $fayl === 'submitted') {
            $hwjoriy = 'bajardi';
        }
        $hwtanlov = html_writer::start_tag('select', [
            'name' => "hw[{$s->id}]", 'class' => 'form-control form-control-sm tz-hw-sel']);
        $hwtanlov .= html_writer::tag('option', '—', ['value' => '']
            + ($hwjoriy === null ? ['selected' => 'selected'] : []));
        foreach (lesson::HWSTATUS as $kalit) {
            $hwtanlov .= html_writer::tag('option',
                get_string('hw_' . $kalit, 'local_targetzenit'),
                ['value' => $kalit] + ($hwjoriy === $kalit ? ['selected' => 'selected'] : []));
        }
        $hwtanlov .= html_writer::end_tag('select');

        if ($fayl === 'submitted') {
            $faylmatn = html_writer::tag('span',
                get_string('ck_sub_ok', 'local_targetzenit'), ['class' => 'text-success']);
        } else if ($fayl === 'draft') {
            $faylmatn = html_writer::tag('span',
                get_string('ck_sub_draft', 'local_targetzenit'), ['class' => 'text-warning']);
        } else {
            $faylmatn = html_writer::tag('span', '—', ['class' => 'text-muted']);
        }

        $t->data[] = [
            $n,
            $OUTPUT->user_picture($s, ['size' => 28, 'link' => false])
                . ' ' . html_writer::link(
                    new moodle_url('/local/targetzenit/oquvchi360.php', ['userid' => $s->id]),
                    fullname($s),
                    ['class' => 'tz-stud-link',
                     'title' => get_string('s360_open', 'local_targetzenit', fullname($s))])
                . $mkchips($maktab[$s->id] ?? null),
            html_writer::div($tugmalar, 'tz-att-group'),
            html_writer::empty_tag('input', [
                'type' => 'number', 'name' => "grade[{$s->id}]",
                'value' => ($y && $y->grade !== null) ? $y->grade : '',
                'min' => 1, 'max' => lesson::MAX_GRADE, 'step' => 1,
                'class' => 'form-control tz-grade-input',
            ]),
            $hwtanlov,
            html_writer::empty_tag('input', [
                'type' => 'number', 'name' => "hwgrade[{$s->id}]",
                'value' => ($y && $y->hwgrade !== null) ? $y->hwgrade : '',
                'min' => 1, 'max' => lesson::MAX_GRADE, 'step' => 1,
                'class' => 'form-control tz-grade-input',
            ]),
            $faylmatn,
            $detkatak($s),
            html_writer::empty_tag('input', [
                'type' => 'text', 'name' => "comment[{$s->id}]",
                'value' => $y->comment ?? '', 'class' => 'form-control',
                'maxlength' => 255,
            ]),
        ];
    }
    echo html_writer::div(html_writer::table($t), 'tz-scroll');

    if ($oldingi && !empty($oldingi->assigncmid)) {
        echo html_writer::div(
            html_writer::link(new moodle_url('/mod/assign/view.php',
                ['id' => (int) $oldingi->assigncmid, 'action' => 'grading']),
                get_string('ck_opensub', 'local_targetzenit'),
                ['target' => '_blank', 'rel' => 'noopener']),
            'small mb-2');
    }
}

echo html_writer::div(
    html_writer::empty_tag('input', [
        'type' => 'submit', 'value' => get_string('savechanges'),
        'class' => 'btn btn-primary btn-lg',
    ]),
    'my-3'
);
echo html_writer::end_tag('form');

// ===================================== TO'LIQ AI TAHLIL (chapning eng pasti)
// Yopiq holatda — umumiy xulosa + foiz; ochilganda — to'liq tahlil kartasi
// (kuchli tomonlar / rivojlantirish — tahlil kartasining o'z tuzilmasi) va
// oxirida dars transkripti. O'ngdagi «Dars yozuvi» kartidagi xulosa havolasi
// shu blokka olib keladi (#tz-tahlil-toliq).
if ($tahlilbor) {
    echo html_writer::start_tag('details',
        ['class' => 'tz-tahlil-toliq', 'id' => 'tz-tahlil-toliq']);
    echo html_writer::tag('summary',
        html_writer::tag('span',
            ($tahlilfoiz !== null ? $tahlilfoiz . '%' : '—'),
            ['class' => 'tz-tahlil-foiz'])
        . html_writer::tag('b', get_string('ck_ai_full', 'local_targetzenit'))
        . ($tahlilxulosa !== ''
            ? html_writer::tag('span', s($tahlilxulosa), ['class' => 'tz-tahlil-qisqa'])
            : '')
        . html_writer::tag('span', get_string('ck_ai_open', 'local_targetzenit'),
            ['class' => 'tz-tahlil-och']));
    echo html_writer::start_div('tz-tahlil-ich');
    echo $ong_tahlil;
    if (!empty($yozuv->transcript)) {
        echo html_writer::start_tag('details', ['class' => 'tz-transkript']);
        echo html_writer::tag('summary',
            get_string('ck_transcript', 'local_targetzenit'));
        echo html_writer::tag('pre', s($yozuv->transcript),
            ['class' => 'tz-transkript-matn']);
        echo html_writer::end_tag('details');
    }
    echo html_writer::end_div();
    echo html_writer::end_tag('details');
}

echo html_writer::end_div();   // tz-kokpit-chap

// ============================================== O'NG USTUN (maket)
echo html_writer::start_div('tz-kokpit-ong');

// --- Dars yozuvi holati (tugma yuqorida, pagebar'da).
if (!$audioyoq) {
    $kunret = (int) (get_config('local_targetzenit', 'audioretentiondays') ?: 15);
    echo html_writer::start_div('card mb-3 tz-audio-card');
    echo html_writer::start_div('card-body');
    echo html_writer::tag('h5', get_string('au_card', 'local_targetzenit'),
        ['class' => 'card-title h6']);
    if ($yozuv && $yozuv->status === 'recording') {
        echo html_writer::tag('div', get_string('au_open', 'local_targetzenit'),
            ['class' => 'text-danger fw-bold mb-2']);
    } else if ($fayl_bor) {
        $url = \local_targetzenit\audio::file_url((int) $dars->id, $context);
        echo html_writer::tag('div',
            '🎙 ' . get_string('audio_ready', 'local_targetzenit') . ' — ' .
            gmdate('H:i:s', (int) $yozuv->duration) . ', ' .
            number_format($yozuv->filesize / 1048576, 1) . ' MB',
            ['class' => 'fw-bold mb-2']);
        if ($url) {
            echo html_writer::tag('audio', '', ['src' => $url->out(false),
                'controls' => 'controls', 'preload' => 'none', 'class' => 'w-100 mb-2']);
        }
        if (!empty($yozuv->warning)) {
            echo html_writer::tag('div',
                get_string('au_warning', 'local_targetzenit', s($yozuv->warning)),
                ['class' => 'alert alert-warning py-1 px-2 small mb-2']);
        }
        if ($yozuv->status === 'transcribed') {
            $qoldi = max(0, $kunret - (int) floor((time() - $yozuv->timecreated) / DAYSECS));
            echo html_writer::tag('div',
                get_string('au_analysed', 'local_targetzenit', $qoldi),
                ['class' => 'text-muted small mb-2']);
        }
    } else if ($yozuv && $yozuv->status === 'deleted') {
        echo html_writer::tag('div', get_string('au_deleted', 'local_targetzenit'),
            ['class' => 'text-muted mb-2']);
    } else {
        echo html_writer::tag('div', get_string('au_none', 'local_targetzenit'),
            ['class' => 'text-muted mb-2']);
    }
    // AI xulosa + foiz — bosilsa pastdagi to'liq tahlil ochilib, o'sha
    // joyga suriladi (havola #tz-tahlil-toliq, JS details'ni ochadi).
    if ($tahlilbor) {
        echo html_writer::link('#tz-tahlil-toliq',
            html_writer::tag('span',
                ($tahlilfoiz !== null ? $tahlilfoiz . '%' : '—'),
                ['class' => 'tz-tahlil-foiz'])
            . html_writer::tag('span',
                $tahlilxulosa !== ''
                    ? s(\core_text::substr($tahlilxulosa, 0, 160))
                      . (\core_text::strlen($tahlilxulosa) > 160 ? '…' : '')
                    : get_string('ck_ai_open', 'local_targetzenit'),
                ['class' => 'tz-ai-mini-matn']),
            ['class' => 'tz-ai-mini', 'id' => 'tz-ai-mini']);
    }
    echo html_writer::tag('div',
        get_string('au_windowhint', 'local_targetzenit', $kunret),
        ['class' => 'text-muted small']);
    echo html_writer::end_div();
    echo html_writer::end_div();

    // Yozuv qo'riqchisi: popup muzlab qolsa/yopilsa SHU sahifa ogohlantiradi
    // (banner + ovoz + bildirishnoma) — popup o'zi muzlaganda jim bo'ladi.
    $PAGE->requires->js(new moodle_url('/local/targetzenit/js/recwatch.js',
        ['v' => get_config('local_targetzenit', 'version')]));
    $PAGE->requires->js_amd_inline("
        require([], function() {
            var b = document.getElementById('tz-rec-open');
            if (b) {
                b.addEventListener('click', function() {
                    // User gesture ichida: ovozli signal va Notification
                    // ruxsati faqat shu paytda olinadi.
                    if (window.tzRecWatchArm) { window.tzRecWatchArm(); }
                    window.open(b.getAttribute('data-url'), 'tzrec',
                        'width=420,height=460,menubar=no,toolbar=no,location=no');
                });
            }
            // Qisqa xulosa bosilganda pastdagi to'liq tahlil OCHIQ holda ochilsin
            var m = document.getElementById('tz-ai-mini');
            if (m) {
                m.addEventListener('click', function() {
                    var d = document.getElementById('tz-tahlil-toliq');
                    if (d) { d.open = true; }
                });
            }
        });
    ");
}

// AI tahlilning to'lig'i endi CHAP ustunning pastida (tz-tahlil-toliq);
// bu yerda faqat «Dars yozuvi» kartasidagi qisqa xulosa havolasi qoldi.

// ------------------------------------------------- MINI JURNAL (o'ng karta)
$jurnal = lesson::journal($courseid, 8);
if ($jurnal['lessons'] && $students) {
    echo html_writer::start_div('card mb-3');
    echo html_writer::start_div('card-body');
    // Sarlavha JURNAL bilan tenglashtirilgan: xuddi shu nom + to'liq
    // jurnalga havola (bu karta — o'sha sahifaning qisqa ko'rinishi).
    echo html_writer::tag('h5',
        html_writer::link(
            new moodle_url('/local/targetzenit/jurnal.php', ['courseid' => $courseid]),
            get_string('jurnal_link', 'local_targetzenit') . ' →'),
        ['class' => 'card-title h6']);

    $t = new html_table();
    $head = [get_string('student', 'local_targetzenit')];
    foreach ($jurnal['lessons'] as $l) {
        $head[] = html_writer::div(userdate(strtotime($l->lessondate), '%d.%m'), 'tz-j-date') .
            html_writer::div(
                get_string('ck_lessonshort', 'local_targetzenit', $l->lessonno),
                'tz-meta');
    }
    $head[] = get_string('average', 'local_targetzenit');
    $t->head = $head;
    $t->attributes['class'] = 'generaltable tz-journal';

    foreach ($students as $s) {
        $qator = [fullname($s)];
        $uniki = $jurnal['cells'][$s->id] ?? [];
        foreach ($jurnal['lessons'] as $l) {
            $r = $uniki[$l->id] ?? null;
            if (!$r) {
                $qator[] = '';
            } else if ($r->grade !== null) {
                $qator[] = html_writer::tag('strong', $r->grade,
                    ['class' => 'tz-g tz-g-' . ($r->grade >= 4 ? 'ok' : ($r->grade >= 3 ? 'mid' : 'low'))]);
            } else {
                $qator[] = html_writer::tag('span', lesson::ATTEND_SHORT[$r->attendance] ?? '',
                    ['class' => 'tz-meta']);
            }
        }
        $ort = lesson::average($uniki);
        $qator[] = $ort !== null ? html_writer::tag('strong', $ort) : '';
        $t->data[] = $qator;
    }
    echo html_writer::div(html_writer::table($t), 'tz-scroll');
    echo html_writer::end_div();
    echo html_writer::end_div();
}

// --- Direktor fidbegi — o'ng ustunning eng pastida.
echo $ong_fidbek;

echo html_writer::end_div();   // tz-kokpit-ong
echo html_writer::end_div();   // tzp-cols
echo html_writer::end_div();   // tz-ishstoli-wrap (kanvas)

\local_targetzenit\output\maket::tugat();
