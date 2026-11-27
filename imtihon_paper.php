<?php
// PAPER (qog'oz) IMTIHON — BAHO QO'YISH. Moodle moduli yo'q: o'qituvchi
// qog'ozda o'tkazadi, o'quvchilar ballini SHU YERDA qo'lda kiritadi. Saqlanganda
// exam::result_save (_exam_result) + exam::term_score_save (chorak bali) —
// ya'ni baho darhol chorakka o'tadi, journalda exam ustuni bo'lib ko'rinadi va
// o'quvchiga (oquvchi360/hisobot) ko'rinadi. Savol bosqichi YO'Q.

require(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

use local_targetzenit\exam;
use local_targetzenit\output\maket;

$sittingid = required_param('sitting', PARAM_INT);
$t = fn(string $k, $a = null) => get_string($k, 'local_targetzenit', $a);

$sitting = $DB->get_record('local_targetzenit_exam_sitting', ['id' => $sittingid], '*', MUST_EXIST);
$exam = $DB->get_record('local_targetzenit_exam', ['id' => $sitting->examid], '*', MUST_EXIST);
$course = get_course((int) $sitting->courseid);
require_login($course);
$coursectx = context_course::instance($course->id);
require_capability('local/targetzenit:teach', $coursectx);

$maxscore = max(1, (int) $exam->maxscore);

// O'quvchilar — kursga yozilgan student roli.
$studentrole = $DB->get_field('role', 'id', ['shortname' => 'student']);
$oquvchilar = $studentrole ? $DB->get_records_sql("
    SELECT u.id, u.firstname, u.lastname, u.middlename
      FROM {user} u
      JOIN {role_assignments} ra ON ra.userid = u.id
           AND ra.roleid = :rid AND ra.contextid = :ctxid
     WHERE u.deleted = 0 AND u.suspended = 0
  ORDER BY u.lastname, u.firstname",
    ['rid' => $studentrole, 'ctxid' => $coursectx->id]) : [];

// Joriy ballar (_exam_result) — studentid bo'yicha indekslangan.
$natijalar = $DB->get_records('local_targetzenit_exam_result',
    ['sittingid' => $sittingid], '', 'studentid, score');

$selfurl = new moodle_url('/local/targetzenit/imtihon_paper.php', ['sitting' => $sittingid]);

// --------------------------------------------------------- SAQLASH (POST)
if (optional_param('saqla', 0, PARAM_INT) && confirm_sesskey()) {
    $n = 0;
    foreach ($oquvchilar as $o) {
        $raw = trim((string) optional_param('ball_' . $o->id, '', PARAM_TEXT));
        if ($raw === '' || !is_numeric($raw)) {
            continue;
        }
        $ball = max(0, min($maxscore, (float) $raw));
        try {
            exam::result_save($sittingid, (int) $o->id, $ball);
            exam::term_score_save((int) $o->id, (int) $sitting->courseid,
                (string) $exam->academicyear, (string) $exam->termname);
            $n++;
        } catch (\Throwable $e) {
            debugging('imtihon_paper: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }
    redirect($selfurl, $t('im_p_saved', $n), null, \core\output\notification::NOTIFY_SUCCESS);
}

$PAGE->set_context($coursectx);
$PAGE->set_url($selfurl);
$PAGE->set_pagelayout('embedded');
$PAGE->set_title($t('im_p_title'));
$PAGE->requires->css('/local/targetzenit/styles.css');

maket::boshla('imtihon');
echo html_writer::start_div('tz-ishstoli-wrap');

echo html_writer::div(html_writer::link(new moodle_url('/local/targetzenit/imtihonlar.php'),
    '← ' . $t('im_nav'), ['class' => 'btn btn-sm btn-outline-secondary']), 'mb-3');
echo html_writer::tag('div', $t('im_p_title') . ' · ' . format_string($exam->name),
    ['class' => 'tzp-h1']);
list($pg, $pf) = \local_targetzenit\topshiriq::guruh_fan(
    (string) $course->idnumber, (string) $course->fullname);
echo html_writer::div(
    html_writer::tag('span', s($exam->turi . ' · ' . $exam->termname),
        ['class' => 'tz-spill tz-spill-g']) . ' '
    . html_writer::tag('span', s($pg . ($pf !== '' ? ' — ' . $pf : '')),
        ['class' => 'tz-spill tz-spill-wt']),
    'mb-2');
echo html_writer::div($t('im_p_sub', $maxscore), 'tzp-sub');

if (!$oquvchilar) {
    echo html_writer::div($t('im_p_none'), 'tzp-empty m-3');
    echo html_writer::end_div();
    maket::tugat();
    return;
}

echo html_writer::start_tag('form', ['method' => 'post', 'action' => $selfurl->out(false)]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'saqla', 'value' => 1]);

echo html_writer::start_div('tzp-card p-0 tz-scroll');
echo html_writer::start_tag('table', ['class' => 'tz-im-table', 'style' => 'min-width:480px']);
echo html_writer::tag('thead', html_writer::tag('tr',
    html_writer::tag('th', $t('im_p_student'))
    . html_writer::tag('th', $t('im_p_score') . ' (0–' . $maxscore . ')')));
echo html_writer::start_tag('tbody');
foreach ($oquvchilar as $o) {
    $joriy = isset($natijalar[$o->id]) && $natijalar[$o->id]->score !== null
        ? (0 + $natijalar[$o->id]->score) : '';
    echo html_writer::tag('tr',
        html_writer::tag('td', html_writer::tag('b', s(fullname($o))))
        . html_writer::tag('td', html_writer::empty_tag('input', [
            'type' => 'number', 'name' => 'ball_' . $o->id, 'value' => (string) $joriy,
            'min' => 0, 'max' => $maxscore, 'step' => 'any',
            'class' => 'form-control form-control-sm', 'style' => 'width:7em'])));
}
echo html_writer::end_tag('tbody') . html_writer::end_tag('table');
echo html_writer::end_div();

echo html_writer::div(html_writer::tag('button', $t('im_p_save'),
    ['type' => 'submit', 'class' => 'btn btn-primary']), 'mt-2');
echo html_writer::end_tag('form');

echo html_writer::div($t('im_b_import_note'), 'tzp-note');

echo html_writer::end_div();   // tz-ishstoli-wrap
maket::tugat();
