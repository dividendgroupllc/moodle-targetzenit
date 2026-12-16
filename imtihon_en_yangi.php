<?php
// INGLIZ TILI IMTIHONI USTASI (o'qituvchi tomoni).
//
// Oqim — AI YO'Q, deterministik (katta test markazlari modeli: strukturali
// shablon): ① o'qituvchi tayyor .xlsx shablonni (+ listening MP3) yuklaydi;
// ② tizim Excel'ni o'qib TEKSHIRISH ko'rINISHINI ko'rsatadi (har savol, kaliti,
// xato qatorlar qizil); ③ «Yaratish» — yadro quiz + savollar quriladi,
// o'quvchiga IELTS-uslub pleyer ochiladi (imtihon_en.php).

require(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

use local_targetzenit\imtihon_en;
use local_targetzenit\timetable;
use local_targetzenit\topshiriq;
use local_targetzenit\output\maket;

require_login();
$context = context_system::instance();
$t = fn(string $k, $a = null) => get_string($k, 'local_targetzenit', $a);

$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/targetzenit/imtihon_en_yangi.php'));
$PAGE->set_pagelayout('embedded');
$PAGE->set_title($t('en_w_title'));
$PAGE->requires->css('/local/targetzenit/styles.css');

$kurslar = topshiriq::yaratish_kurslari((int) $USER->id);
$men = (int) $USER->id;
$xato = '';

// ------------------------------------------------ QORALAMANI O'CHIRISH
if (optional_param('ochir', 0, PARAM_INT) && confirm_sesskey()) {
    $ex = imtihon_en::get(optional_param('exid', 0, PARAM_INT));
    if ($ex && $ex->holat === 'qoralama' && (int) $ex->egauserid === $men) {
        imtihon_en::ochir($ex);
    }
    redirect(new moodle_url('/local/targetzenit/imtihon_en_yangi.php'));
}

// ------------------------------------------------ 1-QADAM: EXCEL YUKLASH
$preview = null;   // [ex, xatolar]
if (optional_param('yukla', 0, PARAM_INT) && confirm_sesskey()) {
    $courseid = optional_param('courseid', 0, PARAM_INT);
    if (!isset($kurslar[$courseid])) {
        $xato = $t('en_w_err_kurs');
    } else if (empty($_FILES['xlsx']['tmp_name']) || !is_uploaded_file($_FILES['xlsx']['tmp_name'])) {
        $xato = $t('en_w_err_fayl');
    } else {
        $natija = imtihon_en::excel_oqi($_FILES['xlsx']['tmp_name']);
        if (!$natija['parts']) {
            $xato = $t('en_w_err_bosh');
            foreach ($natija['xatolar'] as $x) {
                $xato .= ' · ' . $t('en_w_x_' . $x[1])
                    . ($x[2] !== '' ? ' (' . s($x[2]) . ')' : '');
            }
        } else {
            $exid = imtihon_en::qoralama_yarat($courseid, ['parts' => $natija['parts']], $men);
            if (!empty($_FILES['mp3']['tmp_name']) && is_uploaded_file($_FILES['mp3']['tmp_name'])) {
                imtihon_en::audio_saqla_path($exid, $_FILES['mp3']['tmp_name'],
                    (string) $_FILES['mp3']['name']);
            }
            $preview = [imtihon_en::get($exid), $natija['xatolar']];
        }
    }
}

// ------------------------------------------------ 2-QADAM: YARATISH
if (optional_param('yarat', 0, PARAM_INT) && confirm_sesskey()) {
    $ex = imtihon_en::get(optional_param('exid', 0, PARAM_INT));
    if (!$ex || $ex->holat !== 'qoralama' || (int) $ex->egauserid !== $men) {
        $xato = $t('en_w_err_qoralama');
    } else {
        $cmid = imtihon_en::quiz_qur($ex, [
            'name' => optional_param('name', '', PARAM_TEXT),
            'timeopen' => strtotime((string) optional_param('timeopen', '', PARAM_TEXT)) ?: 0,
            'duration_min' => optional_param('duration', 60, PARAM_INT),
            'kech_min' => optional_param('kech', 30, PARAM_INT),
            'maxgrade' => optional_param('maxgrade', 0, PARAM_FLOAT),
            'parol' => optional_param('parol', '', PARAM_RAW_TRIMMED),
            'nizom' => optional_param('nizom', '', PARAM_ALPHA),
            'termname' => optional_param('termname', '', PARAM_TEXT),
        ], $men);
        if ($cmid) {
            redirect(new moodle_url('/local/targetzenit/imtihon_en_kuzat.php', ['cmid' => $cmid]),
                $t('en_w_created'), null, \core\output\notification::NOTIFY_SUCCESS);
        }
        $xato = $t('en_w_err_yaratish')
            . (imtihon_en::$xato !== '' ? ' — ' . s(imtihon_en::$xato) : '');
        $preview = [$ex, []];
    }
}

maket::boshla('imtihon');
echo html_writer::start_div('tz-ishstoli-wrap');

echo html_writer::div(html_writer::link(new moodle_url('/local/targetzenit/imtihonlar.php'),
    '← ' . $t('im_nav'), ['class' => 'btn btn-sm btn-outline-secondary']), 'mb-3');
echo html_writer::tag('div', '🇬🇧 ' . $t('en_w_title'), ['class' => 'tzp-h1']);
echo html_writer::tag('div', $t('en_w_sub'), ['class' => 'tzp-sub']);

if ($xato !== '') {
    echo $OUTPUT->notification($xato, \core\output\notification::NOTIFY_ERROR);
}

if (!$kurslar) {
    echo html_writer::div($t('im_w_nocourse'), 'tzp-empty m-3');
    echo html_writer::end_div();
    maket::tugat();
    return;
}

$wkod = fn(string $w) => ['test' => 'A·B·C·D', 'tfng' => 'T/F/NG',
    'gap' => 'GAP', 'essay' => 'ESSAY'][$w] ?? $w;

// ================================================================ PREVIEW
if ($preview) {
    [$ex, $xatolar] = $preview;
    $config = imtihon_en::config($ex);

    echo html_writer::start_div('tz-wizcols');
    echo html_writer::start_div('tz-wizmain');

    // Xato qatorlar (bo'lsa) — baribir davom etsa bo'ladi, lekin ko'rinadi.
    if ($xatolar) {
        $r = '';
        foreach ($xatolar as $x) {
            $r .= html_writer::tag('li',
                ($x[0] ? $t('en_w_qator', $x[0]) . ': ' : '')
                . $t('en_w_x_' . $x[1]) . ($x[2] !== '' ? ' — ' . s($x[2]) : ''));
        }
        echo html_writer::div(html_writer::tag('b', $t('en_w_xatolar'))
            . html_writer::tag('ul', $r, ['class' => 'mb-0 mt-1']),
            'alert alert-warning');
    }

    // Partlar bo'yicha savollar jadvali — o'qituvchi KALITNI tekshiradi.
    $slot = 0;
    foreach ($config['parts'] as $p) {
        echo html_writer::start_div('tzp-card');
        echo html_writer::tag('div',
            'Part ' . $p['n'] . ' · ' . s($p['title'])
            . ' ' . html_writer::tag('span', s($p['type']), ['class' => 'tz-qbadge'])
            . ($p['type'] === 'listening' && !$ex->audiomavjud
                ? ' ' . html_writer::tag('span', '⚠ ' . $t('en_w_audiosiz'),
                    ['class' => 'tz-pill tz-pill-r'])
                : ''),
            ['class' => 'tzp-h3']);
        if (trim((string) $p['passage']) !== '') {
            // Oddiy axborot qatori — tzp-note EMAS (u to'q sariq rangda bo'lib,
            // o'qituvchiga xato-ogohlantirishdek ko'rinardi).
            echo html_writer::div(
                '📄 ' . html_writer::tag('b', $t('en_w_matn') . ': ')
                . s(core_text::substr(trim($p['passage']), 0, 220)) . '…'
                . ' (' . $t('en_w_belgi', core_text::strlen($p['passage'])) . ')',
                'mb-2', ['style' => 'background:#f1f5f9;color:#475569;'
                    . 'border-radius:8px;padding:8px 12px;font-size:13px']);
        }
        echo html_writer::start_div('tz-scroll');
        echo html_writer::start_tag('table', ['class' => 'tz-im-table', 'style' => 'min-width:560px']);
        echo html_writer::start_tag('tbody');
        foreach ($p['questions'] as $q) {
            if ($q['w'] === 'info') {
                // Ko'rsatma qatori — savol emas, banner sifatida ko'rinadi.
                echo html_writer::tag('tr', html_writer::tag('td', '', ['style' => 'width:34px'])
                    . html_writer::tag('td',
                        html_writer::tag('span', 'INSTR', ['class' => 'tz-qbadge'])
                        . ' ' . html_writer::tag('i', s(core_text::substr((string) $q['text'], 0, 120))),
                        ['colspan' => 3]));
                continue;
            }
            $slot++;
            if ($q['w'] === 'test') {
                $kalit = 'ABCD'[(int) $q['javob']] . ' — ' . s($q['opts'][(int) $q['javob']]);
            } else if ($q['w'] === 'tfng') {
                $kalit = ['TRUE', 'FALSE', 'NOT GIVEN'][(int) $q['javob']];
            } else if ($q['w'] === 'gap') {
                $kalit = s(implode(' / ', (array) $q['javob']));
            } else {
                $kalit = $t('en_w_qolda');
            }
            echo html_writer::tag('tr',
                html_writer::tag('td', html_writer::tag('span', (string) $slot,
                    ['class' => 'tz-qnum']), ['style' => 'width:34px'])
                . html_writer::tag('td', html_writer::tag('span', $wkod($q['w']),
                    ['class' => 'tz-qbadge']) . ' '
                    . s(core_text::substr((string) $q['text'], 0, 90)))
                . html_writer::tag('td', html_writer::tag('b', $kalit), ['class' => 'tz-nowrap'])
                . html_writer::tag('td', format_float((float) $q['ball'], 1),
                    ['class' => 'tz-nowrap']));
        }
        echo html_writer::end_tag('tbody') . html_writer::end_tag('table');
        echo html_writer::end_div();
        echo html_writer::end_div();
    }
    echo html_writer::end_div();   // tz-wizmain

    // O'ng ustun: sozlamalar + yaratish.
    echo html_writer::start_div('tz-wizside');
    echo html_writer::start_tag('form', ['method' => 'post',
        'action' => $PAGE->url->out(false)]);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'yarat', 'value' => 1]);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'exid', 'value' => (int) $ex->id]);

    echo html_writer::start_div('tzp-card');
    echo html_writer::tag('div', $t('en_w_sozlama'), ['class' => 'tzp-h3']);
    echo html_writer::div(html_writer::tag('span', $t('im_col_group'))
        . html_writer::tag('b', s($kurslar[(int) $ex->courseid] ?? ('#' . $ex->courseid))), 'tz-kv');
    echo html_writer::div(
        html_writer::tag('label', $t('im_w_name'))
        . html_writer::empty_tag('input', ['type' => 'text', 'name' => 'name',
            'class' => 'form-control', 'placeholder' => $t('en_w_name_ph')]), 'tz-fld');
    echo html_writer::div(
        html_writer::tag('label', $t('im_w_start'))
        . html_writer::empty_tag('input', ['type' => 'datetime-local', 'name' => 'timeopen',
            'class' => 'form-control']), 'tz-fld');
    echo html_writer::div(
        html_writer::tag('label', $t('im_w_duration'))
        . html_writer::empty_tag('input', ['type' => 'number', 'name' => 'duration',
            'class' => 'form-control', 'value' => 60, 'min' => 5]), 'tz-fld');
    echo html_writer::div(
        html_writer::tag('label', $t('en_w_kech'))
        . html_writer::empty_tag('input', ['type' => 'number', 'name' => 'kech',
            'class' => 'form-control', 'value' => 30, 'min' => 0]), 'tz-fld');
    echo html_writer::div($t('en_w_kech_note'), 'tzp-note');
    echo html_writer::div(
        html_writer::tag('label', $t('en_w_shkala'))
        . html_writer::empty_tag('input', ['type' => 'number', 'name' => 'maxgrade',
            'class' => 'form-control', 'min' => 0, 'step' => '1',
            'placeholder' => $t('en_w_shkala_ph')]), 'tz-fld');
    echo html_writer::div($t('en_w_shkala_note'), 'tzp-note');
    echo html_writer::div(
        html_writer::tag('label', $t('im_w_password'))
        . html_writer::empty_tag('input', ['type' => 'text', 'name' => 'parol',
            'class' => 'form-control', 'autocomplete' => 'off']), 'tz-fld');
    $termopts = [];
    foreach (timetable::terms(timetable::current_year()) as $tr) {
        $termopts[(string) $tr->name] = (string) $tr->name;
    }
    echo html_writer::div(
        html_writer::tag('label', $t('im_w_nizom'))
        . html_writer::select(['' => $t('im_w_nizom_none'), 'BSB' => $t('im_w_nizom_bsb'),
            'CHSB' => $t('im_w_nizom_chsb'), 'LI' => $t('im_w_nizom_li')],
            'nizom', '', false, ['class' => 'form-control']), 'tz-fld');
    if ($termopts) {
        echo html_writer::div(
            html_writer::tag('label', $t('im_w_term'))
            . html_writer::select($termopts, 'termname', '', false,
                ['class' => 'form-control']), 'tz-fld');
    }
    echo html_writer::div($t('en_w_parol_note'), 'tzp-note');
    echo html_writer::tag('button', '✓ ' . $t('en_w_yarat'),
        ['type' => 'submit', 'class' => 'btn btn-primary mt-2 w-100']);
    echo html_writer::end_div();
    echo html_writer::end_tag('form');

    // Bekor qilish (qoralama o'chadi) / boshqa fayl yuklash.
    echo html_writer::start_tag('form', ['method' => 'post',
        'action' => $PAGE->url->out(false), 'class' => 'mt-2']);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'ochir', 'value' => 1]);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'exid', 'value' => (int) $ex->id]);
    echo html_writer::tag('button', '← ' . $t('en_w_bekor'),
        ['type' => 'submit', 'class' => 'btn btn-outline-secondary w-100']);
    echo html_writer::end_tag('form');
    echo html_writer::end_div();   // tz-wizside
    echo html_writer::end_div();   // tz-wizcols

    echo html_writer::end_div();
    maket::tugat();
    return;
}

// ================================================================ 1-QADAM FORMA
echo html_writer::start_div('tz-wizcols');
echo html_writer::start_div('tz-wizmain');

echo html_writer::start_tag('form', ['method' => 'post', 'enctype' => 'multipart/form-data',
    'action' => $PAGE->url->out(false)]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'yukla', 'value' => 1]);

echo html_writer::start_div('tzp-card');
echo html_writer::tag('div', '1 · ' . $t('en_w_s1'), ['class' => 'tzp-h3']);
echo html_writer::div(
    html_writer::tag('label', $t('im_col_group'))
    . html_writer::select($kurslar, 'courseid', '', false, ['class' => 'form-control']),
    'tz-fld');
echo html_writer::end_div();

echo html_writer::start_div('tzp-card');
echo html_writer::tag('div', '2 · ' . $t('en_w_s2'), ['class' => 'tzp-h3']);
echo html_writer::div($t('en_w_s2_note'), 'tzp-sub mb-2');
echo html_writer::div(
    html_writer::link(new moodle_url('/local/targetzenit/imtihon_en_shablon.php'),
        '⬇ ' . $t('en_w_shablon'), ['class' => 'btn btn-sm btn-outline-secondary']),
    'mb-3');
echo html_writer::div(
    html_writer::tag('label', $t('en_w_xlsx'))
    . html_writer::empty_tag('input', ['type' => 'file', 'name' => 'xlsx',
        'accept' => '.xlsx', 'class' => 'form-control', 'required' => 'required']), 'tz-fld');
echo html_writer::div(
    html_writer::tag('label', $t('en_w_mp3'))
    . html_writer::empty_tag('input', ['type' => 'file', 'name' => 'mp3',
        'accept' => 'audio/*', 'class' => 'form-control']), 'tz-fld');
echo html_writer::div($t('en_w_mp3_note'), 'tzp-note');
echo html_writer::end_div();

echo html_writer::tag('button', $t('en_w_tekshir') . ' →',
    ['type' => 'submit', 'class' => 'btn btn-primary']);
echo html_writer::end_tag('form');
echo html_writer::end_div();   // tz-wizmain

// O'ng ustun: format eslatmasi.
echo html_writer::start_div('tz-wizside');
echo html_writer::start_div('tzp-card');
echo html_writer::tag('div', $t('en_w_format_t'), ['class' => 'tzp-h3']);
echo html_writer::tag('ul',
    html_writer::tag('li', html_writer::tag('code', 'PART') . ' — ' . $t('en_w_f_part'))
    . html_writer::tag('li', html_writer::tag('code', 'MATN') . ' — ' . $t('en_w_f_matn'))
    . html_writer::tag('li', html_writer::tag('code', 'INSTR') . ' — ' . $t('en_w_f_instr'))
    . html_writer::tag('li', html_writer::tag('code', 'TEST') . ' — ' . $t('en_w_f_test'))
    . html_writer::tag('li', html_writer::tag('code', 'TFNG') . ' — ' . $t('en_w_f_tfng'))
    . html_writer::tag('li', html_writer::tag('code', 'GAP') . ' — ' . $t('en_w_f_gap'))
    . html_writer::tag('li', html_writer::tag('code', 'ESSAY') . ' — ' . $t('en_w_f_essay'))
    . html_writer::tag('li', html_writer::tag('code', '(1) ______') . ' — ' . $t('en_w_f_marker')),
    ['class' => 'tz-todo', 'style' => 'padding-left:18px']);
echo html_writer::div($t('en_w_f_note'), 'tzp-note');
echo html_writer::end_div();
echo html_writer::end_div();   // tz-wizside
echo html_writer::end_div();   // tz-wizcols

echo html_writer::end_div();   // tz-ishstoli-wrap
maket::tugat();
