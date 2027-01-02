<?php
// O'quvchining DARS SAHIFASI: mavzu, uy vazifa, materiallar va o'z natijasi.
//
// Kokpit (dars.php) o'qituvchiniki; bu sahifa esa o'sha darsning O'QUVCHI
// ko'radigan tomoni (portal 2-bosqichi): "bugun nima o'tildi, uyga nima
// berildi, qaysi materiallarni ochishim mumkin, men qanday baholandim".
// Kirish nuqtasi — baholarim.php dagi uy vazifalar ro'yxati.
//
// XAVFSIZLIK: faqat o'z natijasi ko'rinadi ($USER), URL'dan userid olinmaydi
// (oylik.php naqshi). O'qituvchi/rahbariyat ham ochishi mumkin — ular natija
// qismida butun ro'yxatni emas, hech narsa ko'rmaydi (ularning ekrani kokpit).

require(__DIR__ . '/../../config.php');

use local_targetzenit\lesson;
use local_targetzenit\lessonres;
use local_targetzenit\output\maket;

// Dars yozuvi `id` bilan, YOKI jadval koordinatasi (kurs+sana+para) bilan
// ochiladi. Koordinata bilan — yozuv hali bo'lmasa ham jadval + o'qituvchi
// ko'rsatiladi (BUGUN'dagi HAR BIR dars bosiladi).
$lessonid = optional_param('id', 0, PARAM_INT);
$courseid = optional_param('course', 0, PARAM_INT);
$lessondate = optional_param('date', '', PARAM_TEXT);
$lessonno = optional_param('lessonno', 0, PARAM_INT);

if ($lessonid) {
    $dars = $DB->get_record('local_targetzenit_lesson', ['id' => $lessonid], '*', MUST_EXIST);
    $course = get_course((int) $dars->courseid);
    $lessondate = (string) $dars->lessondate;
    $lessonno = (int) $dars->lessonno;
} else if ($courseid && $lessondate !== '' && $lessonno) {
    $course = get_course($courseid);
    $dars = $DB->get_record('local_targetzenit_lesson',
        ['courseid' => $courseid, 'lessondate' => $lessondate, 'lessonno' => $lessonno]) ?: null;
    if ($dars) {
        $lessonid = (int) $dars->id;
    }
} else {
    throw new moodle_exception('invalidrecord', 'error');
}
require_login($course);
$context = context_course::instance($course->id);

$oquvchimi = is_enrolled($context, $USER, '', true)
    && !has_capability('local/targetzenit:teach', $context);
if (!$oquvchimi
        && !has_capability('local/targetzenit:teach', $context)
        && !has_capability('local/targetzenit:viewanalysis', context_system::instance())) {
    throw new moodle_exception('nopermissions', 'error', '',
        get_string('ds_title', 'local_targetzenit'));
}

// O'quvchi — yashil portal qobig'i (maket); o'qituvchi/rahbariyat — standart.
$portalmi = $oquvchimi && maket::oquvchimi();

$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/targetzenit/darsim.php',
    $lessonid ? ['id' => $lessonid]
        : ['course' => $course->id, 'date' => $lessondate, 'lessonno' => $lessonno]));

// ---- VAZIFANI PORTAL ICHIDA TOPSHIRISH (2026-12-10, foydalanuvchi talabi).
// Fayl/matn shu sahifadan mod_assign'ga yoziladi (classes/topshirish.php) —
// o'quvchi standart Moodle sahifasiga chiqib ketmaydi.
if ($oquvchimi && optional_param('tztopshir', 0, PARAM_INT) && confirm_sesskey()
        && $dars && !empty($dars->assigncmid)) {
    $xato = \local_targetzenit\topshirish::yukla((int) $dars->assigncmid,
        (int) $USER->id, optional_param('tzmatn', '', PARAM_TEXT));
    if ($xato === '') {
        redirect($PAGE->url, get_string('ds_top_ok', 'local_targetzenit'), null,
            \core\output\notification::NOTIFY_SUCCESS);
    }
    redirect($PAGE->url, $xato, null, \core\output\notification::NOTIFY_ERROR);
}

if ($portalmi) {
    $PAGE->set_pagelayout('embedded');
    $PAGE->set_title(format_string($course->fullname));
    $PAGE->requires->css('/local/targetzenit/styles.css');
    maket::boshla('bugun');
    echo html_writer::start_div('tz-oqp', ['style' => 'max-width:1180px;margin:0 auto']);
} else {
    $PAGE->set_pagelayout('incourse');
    $PAGE->set_title(format_string($course->fullname));
    $PAGE->set_heading(format_string($course->fullname));
    echo $OUTPUT->header();
}

// ------------------------------------------------------ UMUMIY MA'LUMOTLAR
// Fan nomi + sinf + o'qituvchi + xona/vaqt — jadvaldan (_slot).
$slot = $DB->get_record_sql(
    "SELECT subjectname, teacheruserid, room, starttime, groupname
       FROM {local_targetzenit_slot}
      WHERE academicyear = :y AND courseid = :cid
        AND lessonno = :l AND lessondate = :d
   ORDER BY id",
    ['y' => \local_targetzenit\timetable::current_year(),
        'cid' => (int) $course->id, 'l' => (int) $lessonno, 'd' => (string) $lessondate],
    IGNORE_MULTIPLE);
$oqituvchi = '';
if ($dars && !empty($dars->teacherid) && ($tu = core_user::get_user((int) $dars->teacherid))) {
    $oqituvchi = fullname($tu);
} else if ($slot && !empty($slot->teacheruserid)
        && ($tu = core_user::get_user((int) $slot->teacheruserid))) {
    $oqituvchi = fullname($tu);
}
$fan = format_string(($slot && $slot->subjectname) ? $slot->subjectname : $course->fullname);
$metaparts = [];
if ($slot && trim((string) $slot->groupname) !== '') {
    $metaparts[] = s($slot->groupname);
}
$metaparts[] = get_string('ck_lessonno', 'local_targetzenit', (int) $lessonno);
if ($slot && $slot->starttime) {
    $metaparts[] = s($slot->starttime);
}
if ($slot && $slot->room) {
    $metaparts[] = s($slot->room);
}
if ($oqituvchi !== '') {
    $metaparts[] = get_string('ds_teacher', 'local_targetzenit') . ': ' . s($oqituvchi);
}
$resurslar = lessonres::rows($lessonid, true);
$y = $oquvchimi
    ? $DB->get_record('local_targetzenit_record',
        ['lessonid' => $lessonid, 'userid' => (int) $USER->id])
    : false;
$bugunmi = ($lessondate === date('Y-m-d'));
$bormavzu = ($dars && trim((string) $dars->topic) !== '');
$borhw = ($dars && trim((string) $dars->homework) !== '');

if ($portalmi) {
    // =============================== MAKET (o'quvchi portali dizayni)
    $card = fn(string $sarlavha, string $body) => html_writer::div(
        html_writer::div($sarlavha, 'tzp-h3') . $body, 'tzp-card');

    echo html_writer::link(new moodle_url('/local/targetzenit/oquvchi_portal.php',
        ['view' => 'bugun']), '← ' . get_string(
            \local_targetzenit\output\yangi::yoqilgan('bugun') ? 'yd_bugun' : 'oq_nav_bugun', 'local_targetzenit'),
        ['class' => 'tzp-btn']);
    echo html_writer::div($fan . ' · ' . userdate(strtotime($lessondate), '%d-%B'), 'tzp-h1');
    echo html_writer::div(implode(' · ', $metaparts), 'tzp-sub');

    // ---- CHAP: mavzu · uy vazifa · materiallar
    $mavzub = $bormavzu
        ? html_writer::tag('p', format_string($dars->topic))
        : html_writer::div(get_string('ds_notopic', 'local_targetzenit'), 'tzp-sub');
    $chap = $card(get_string('topic', 'local_targetzenit'), $mavzub);

    $hwbody = '';
    if ($borhw) {
        $hwbody .= html_writer::tag('p', format_string($dars->homework));
        if (!empty($dars->assigncmid) && $oquvchimi) {
            // ---- PORTAL ICHIDA TOPSHIRISH: holat + fayllar + yuklash formasi.
            $th = \local_targetzenit\topshirish::holat((int) $dars->assigncmid, (int) $USER->id);
            if ($th) {
                $hwbody .= html_writer::start_div('tz-top-blok');
                // Holat qatori: baho > topshirilgan > muddat.
                if ($th->baho !== null) {
                    $hwbody .= html_writer::div(html_writer::tag('span',
                        get_string('ds_top_grade', 'local_targetzenit', $th->baho),
                        ['class' => 'tz-pill tz-pill-g']), 'tz-top-holat');
                } else if ($th->status === 'submitted') {
                    $hwbody .= html_writer::div(html_writer::tag('span',
                        get_string('ds_top_done', 'local_targetzenit',
                            userdate($th->vaqt, '%d-%b %H:%M')),
                        ['class' => 'tz-pill tz-pill-g']), 'tz-top-holat');
                } else if ($th->duedate) {
                    $hwbody .= html_writer::div(html_writer::tag('span',
                        get_string('ds_top_due', 'local_targetzenit',
                            userdate($th->duedate, '%d-%b %H:%M')),
                        ['class' => 'tz-pill tz-pill-a']), 'tz-top-holat');
                }
                // Topshirilgan fayllar.
                foreach ($th->fayllar as $f) {
                    $hwbody .= html_writer::div('📎 ' . html_writer::link($f['url'],
                        s($f['nom'])), 'tz-top-fayl');
                }
                // Forma: muddat ochiq bo'lsa (qayta topshirish ham mumkin —
                // submissiondrafts=0, saqlash = topshirish).
                if ($th->ochiq) {
                    $hwbody .= html_writer::start_tag('form', ['method' => 'post',
                        'action' => $PAGE->url->out(false),
                        'enctype' => 'multipart/form-data', 'class' => 'tz-top-forma']);
                    $hwbody .= html_writer::empty_tag('input', ['type' => 'hidden',
                        'name' => 'sesskey', 'value' => sesskey()]);
                    $hwbody .= html_writer::empty_tag('input', ['type' => 'hidden',
                        'name' => 'tztopshir', 'value' => 1]);
                    $hwbody .= html_writer::tag('textarea', s($th->matn), [
                        'name' => 'tzmatn', 'rows' => 3, 'class' => 'form-control',
                        'placeholder' => get_string('ds_top_text', 'local_targetzenit')]);
                    $hwbody .= html_writer::empty_tag('input', ['type' => 'file',
                        'name' => 'tzfayl[]', 'multiple' => 'multiple',
                        'class' => 'form-control tz-top-file']);
                    $hwbody .= html_writer::div(
                        get_string('ds_top_file', 'local_targetzenit'), 'tzp-sub');
                    $hwbody .= html_writer::tag('button',
                        get_string('ds_submit', 'local_targetzenit'),
                        ['type' => 'submit', 'class' => 'tzp-btn tzp-btn-pri']);
                    $hwbody .= html_writer::end_tag('form');
                } else if ($th->baho === null && $th->status !== 'submitted') {
                    $hwbody .= html_writer::div(
                        get_string('ds_top_closed', 'local_targetzenit'), 'tz-mur-ogoh');
                }
                $hwbody .= html_writer::end_div();
            } else {
                // Modul topilmadi — eski zaxira havola.
                $hwbody .= html_writer::link(new moodle_url('/mod/assign/view.php',
                    ['id' => (int) $dars->assigncmid]),
                    get_string('ds_submit', 'local_targetzenit'),
                    ['class' => 'tzp-btn tzp-btn-pri']);
            }
        }
    } else {
        $hwbody = html_writer::div(get_string('ds_nohomework', 'local_targetzenit'), 'tzp-sub');
    }
    $hwtitle = get_string('homework', 'local_targetzenit')
        . (($borhw && $bugunmi) ? ' ' . html_writer::tag('span',
            get_string('oq_due_today', 'local_targetzenit'), ['class' => 'tz-pill tz-pill-a']) : '');
    $chap .= $card($hwtitle, $hwbody);

    $resb = '';
    foreach (($resurslar ?: []) as $res) {
        $rurl = lessonres::url_for($res, $context);
        if (!$rurl) {
            continue;
        }
        $resb .= html_writer::div(
            html_writer::tag('span', s(lessonres::tur_belgisi($res, $context)) . ' ')
            . html_writer::link($rurl, s(lessonres::nom($res, $context)),
                ['target' => '_blank', 'rel' => 'noopener']), 'tz-kv');
    }
    if ($resb === '') {
        $resb = html_writer::div(get_string('ds_noresources', 'local_targetzenit'), 'tzp-sub');
    }
    $chap .= $card(get_string('ds_resources', 'local_targetzenit'), $resb);

    // ---- O'NG: mening holatim
    $kv = fn(string $lab, string $val) => html_writer::div(
        html_writer::tag('span', $lab) . html_writer::tag('b', $val), 'tz-kv');
    $ong = '';
    if ($oquvchimi) {
        if ($y) {
            $dp = $y->attendance === 'present' ? 'tz-pill-g'
                : ($y->attendance === 'absent' ? 'tz-pill-r' : 'tz-pill-a');
            $hbody = $kv(get_string('attendance', 'local_targetzenit'),
                html_writer::tag('span', lesson::attend_label((string) $y->attendance),
                    ['class' => 'tz-pill ' . $dp]));
            if ($y->grade !== null) {
                $hbody .= $kv(get_string('grade', 'local_targetzenit'), (string) $y->grade);
            }
            if ($y->hwstatus !== null) {
                $uv = get_string('hw_' . $y->hwstatus, 'local_targetzenit')
                    . ($y->hwgrade !== null ? ' · ' . $y->hwgrade : '');
                $hbody .= $kv(get_string('ck_hwcol', 'local_targetzenit'), $uv);
            }
            if (trim((string) $y->comment) !== '') {
                $hbody .= $kv(get_string('comment', 'local_targetzenit'),
                    format_string($y->comment));
            }
        } else {
            $hbody = html_writer::div(get_string('ds_norecord', 'local_targetzenit'), 'tzp-sub');
        }
        $ong = $card(get_string('ds_myresult', 'local_targetzenit'), $hbody);
    }

    echo html_writer::start_div('tzp-cols');
    echo html_writer::div($chap);
    echo html_writer::div($ong);
    echo html_writer::end_div();
} else {
    // =============================== STANDART (o'qituvchi/rahbariyat)
    echo html_writer::div(
        html_writer::tag('span', userdate(strtotime($lessondate), '%A, %d-%B %Y'),
            ['class' => 'tz-dars-sana']) . ' · '
        . html_writer::tag('span',
            get_string('ck_lessonno', 'local_targetzenit', (int) $lessonno),
            ['class' => 'tz-dars-raqam']), 'tz-dars-bosh mb-2');
    echo html_writer::tag('h4', $fan, ['class' => 'mb-1']);
    echo html_writer::div(implode(' · ', array_slice($metaparts, 1)), 'text-muted mb-2');
    echo html_writer::div(
        html_writer::link(new moodle_url('/local/targetzenit/baholarim.php'),
            '← ' . get_string('mygrades', 'local_targetzenit'),
            ['class' => 'btn btn-sm btn-outline-secondary']), 'mb-3');

    echo html_writer::start_div('card mb-3');
    echo html_writer::start_div('card-body');
    echo html_writer::tag('h5', get_string('topic', 'local_targetzenit'), ['class' => 'card-title h6']);
    echo html_writer::tag('p', $bormavzu ? format_string($dars->topic)
        : html_writer::tag('span', get_string('ds_notopic', 'local_targetzenit'),
            ['class' => 'text-muted']));
    echo html_writer::tag('h5', get_string('homework', 'local_targetzenit'),
        ['class' => 'card-title h6 mt-3']);
    if ($borhw) {
        echo html_writer::tag('p', format_string($dars->homework));
    } else {
        echo html_writer::tag('p', get_string('ds_nohomework', 'local_targetzenit'),
            ['class' => 'text-muted']);
    }
    echo html_writer::end_div();
    echo html_writer::end_div();

    echo html_writer::start_div('card mb-3');
    echo html_writer::start_div('card-body');
    echo html_writer::tag('h5', get_string('ds_resources', 'local_targetzenit'),
        ['class' => 'card-title h6']);
    if ($resurslar) {
        echo html_writer::start_tag('ul', ['class' => 'list-unstyled tz-res-list mb-0']);
        foreach ($resurslar as $res) {
            $rurl = lessonres::url_for($res, $context);
            if (!$rurl) {
                continue;
            }
            echo html_writer::tag('li',
                html_writer::tag('span', s(lessonres::tur_belgisi($res, $context)),
                    ['class' => 'badge text-bg-secondary tz-res-badge me-2'])
                . html_writer::link($rurl, s(lessonres::nom($res, $context)),
                    ['target' => '_blank', 'rel' => 'noopener']), ['class' => 'mb-1']);
        }
        echo html_writer::end_tag('ul');
    } else {
        echo html_writer::tag('div', get_string('ds_noresources', 'local_targetzenit'),
            ['class' => 'text-muted small']);
    }
    echo html_writer::end_div();
    echo html_writer::end_div();

    if ($oquvchimi) {
        echo html_writer::start_div('card mb-3');
        echo html_writer::start_div('card-body');
        echo html_writer::tag('h5', get_string('ds_myresult', 'local_targetzenit'),
            ['class' => 'card-title h6']);
        if ($y) {
            $tbl = new html_table();
            $tbl->attributes['class'] = 'generaltable tz-ds-natija';
            $tbl->data[] = [html_writer::tag('b', get_string('attendance', 'local_targetzenit')),
                lesson::attend_label((string) $y->attendance)];
            if ($y->grade !== null) {
                $tbl->data[] = [html_writer::tag('b', get_string('grade', 'local_targetzenit')),
                    (string) $y->grade];
            }
            if ($y->hwstatus !== null) {
                $tbl->data[] = [html_writer::tag('b', get_string('ck_hwcol', 'local_targetzenit')),
                    get_string('hw_' . $y->hwstatus, 'local_targetzenit')
                    . ($y->hwgrade !== null ? ' · ' . $y->hwgrade : '')];
            }
            echo html_writer::table($tbl);
        } else {
            echo html_writer::tag('div', get_string('ds_norecord', 'local_targetzenit'),
                ['class' => 'text-muted']);
        }
        echo html_writer::end_div();
        echo html_writer::end_div();
    }
}

if ($portalmi) {
    echo html_writer::end_div();   // .tz-oqp
    maket::tugat();
} else {
    echo $OUTPUT->footer();
}
