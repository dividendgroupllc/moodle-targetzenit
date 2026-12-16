<?php
// WRITING (INSHO)NI AI YORDAMIDA BAHOLASH — o'qituvchi sahifasi.
//
// Oqim: har topshirilgan insho uchun Gemini BALL TAVSIYASI + qisqa izoh
// chiqaradi; o'qituvchi ballni ko'rib (xohlasa o'zgartirib) «Saqlash» bosadi —
// shunda yadroga RASMIY baho yoziladi va jami ball o'zi yig'iladi. AI yakuniy
// baho QO'YMAYDI — faqat taklif (kredit tugasa qo'lda baholash ishlayveradi).

require(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

use local_targetzenit\ai;
use local_targetzenit\imtihon_en;
use local_targetzenit\output\maket;

$cmid = required_param('cmid', PARAM_INT);
$cm = get_coursemodule_from_id('quiz', $cmid, 0, false, MUST_EXIST);
require_login($cm->course, false, $cm);
$modcontext = context_module::instance($cm->id);
require_capability('mod/quiz:grade', $modcontext);

$ex = imtihon_en::by_cmid($cmid);
if (!$ex) {
    throw new moodle_exception('invalidrecord', 'error');
}
$t = fn(string $k, $a = null) => get_string($k, 'local_targetzenit', $a);

$PAGE->set_context($modcontext);
$PAGE->set_url(new moodle_url('/local/targetzenit/imtihon_en_essay.php', ['cmid' => $cmid]));
$PAGE->set_pagelayout('embedded');
$PAGE->set_title($t('en_e_title'));
$PAGE->requires->css('/local/targetzenit/styles.css');

$quizobj = imtihon_en::quizobj($ex);
$quiz = $quizobj->get_quiz();
$es = imtihon_en::essay_malumot($ex);

maket::boshla('imtihon');
echo html_writer::start_div('tz-ishstoli-wrap');
echo html_writer::div(html_writer::link(new moodle_url('/local/targetzenit/imtihon_en_kuzat.php',
    ['cmid' => $cmid]), '← ' . $t('en_k_title'), ['class' => 'btn btn-sm btn-outline-secondary']), 'mb-3');
echo html_writer::tag('div', '✍️ ' . $t('en_e_title') . ' · ' . format_string($quiz->name),
    ['class' => 'tzp-h1']);

if (!$es) {
    echo html_writer::div($t('en_e_yoq'), 'tzp-empty m-3');
    echo html_writer::end_div();
    maket::tugat();
    return;
}
echo html_writer::tag('div', $t('en_e_sub', format_float($es['ball'], 1)), ['class' => 'tzp-sub']);

// Topshirilgan urinishlar (preview emas) + insho matni + joriy ball.
global $DB;
$attempts = $DB->get_records_sql(
    "SELECT a.id, a.userid, u.firstname, u.lastname
       FROM {quiz_attempts} a JOIN {user} u ON u.id = a.userid
      WHERE a.quiz = ? AND a.state = 'finished' AND a.preview = 0
   ORDER BY u.lastname, u.firstname", [$quiz->id]);

if (!ai::enabled()) {
    echo $OUTPUT->notification($t('en_e_aioff'), \core\output\notification::NOTIFY_WARNING);
}
if (!$attempts) {
    echo html_writer::div($t('en_e_bosh'), 'tzp-empty m-3');
    echo html_writer::end_div();
    maket::tugat();
    return;
}

echo html_writer::div(
    html_writer::tag('button', '✨ ' . $t('en_e_hammasi'),
        ['type' => 'button', 'id' => 'tz-ai-all', 'class' => 'btn btn-primary btn-sm'])
    . ' ' . html_writer::tag('span', '', ['id' => 'tz-ai-holat', 'class' => 'tzp-sub ms-2']),
    'mb-3');

foreach ($attempts as $a) {
    $attemptobj = \mod_quiz\quiz_attempt::create((int) $a->id);
    $qa = $attemptobj->get_question_attempt($es['slot']);
    $javob = trim((string) ($qa->get_last_qt_data()['answer'] ?? ''));
    $joriy = $qa->get_mark();   // null = hali baholanmagan
    $soz = $javob === '' ? 0 : count(preg_split('/\s+/', $javob, -1, PREG_SPLIT_NO_EMPTY));

    echo html_writer::start_div('tzp-card tz-essay-row', ['data-attempt' => (int) $a->id,
        'data-bosh' => $javob === '' ? 1 : 0]);
    echo html_writer::div(
        html_writer::tag('b', s($a->lastname . ' ' . $a->firstname))
        . ' · ' . $t('en_p_words') . ': ' . $soz
        . ($es['minword'] ? ' / ' . $t('en_p_min') . ' ' . $es['minword'] : '')
        . ($joriy !== null ? ' ' . html_writer::tag('span',
            $t('en_e_baholangan') . ': ' . format_float((float) $joriy, 1),
            ['class' => 'tz-pill tz-pill-a']) : ''),
        'mb-1');
    echo $javob === ''
        ? html_writer::div($t('en_e_javobsiz'), 'tzp-note')
        : html_writer::tag('div', nl2br(s($javob)),
            ['class' => 'tz-essay-matn', 'style' => 'background:#f8fafc;border-radius:10px;'
                . 'padding:10px 14px;font-size:14px;line-height:1.6;max-height:180px;'
                . 'overflow-y:auto;margin-bottom:8px']);
    // AI tavsiya + ball + izoh + saqlash
    echo html_writer::start_div('d-flex', ['style' => 'gap:8px;flex-wrap:wrap;align-items:flex-start']);
    echo html_writer::tag('button', '✨ AI',
        ['type' => 'button', 'class' => 'btn btn-sm btn-outline-primary tz-ai-btn']);
    echo html_writer::empty_tag('input', ['type' => 'number', 'class' => 'form-control tz-ball',
        'style' => 'width:90px', 'step' => '0.5', 'min' => 0, 'max' => $es['ball'],
        'placeholder' => $t('en_k_ball'),
        'value' => $joriy !== null ? format_float((float) $joriy, 1, true, true) : '']);
    echo html_writer::tag('textarea', '', ['class' => 'form-control tz-izoh',
        'rows' => 2, 'style' => 'flex:1;min-width:240px',
        'placeholder' => $t('en_e_izoh_ph')]);
    echo html_writer::tag('button', $t('en_e_saqla'),
        ['type' => 'button', 'class' => 'btn btn-sm btn-success tz-saqla']);
    echo html_writer::end_div();
    echo html_writer::div('', 'tzp-note tz-ai-sabab mt-1');
    echo html_writer::end_div();
}

echo html_writer::end_div();   // wrap

$ajaxurl = (new moodle_url('/local/targetzenit/imtihon_en_ajax.php'))->out(false);
$labels = json_encode(['kutish' => $t('en_e_kutish'), 'xato' => $t('en_e_xato'),
    'saqlandi' => $t('en_e_saqlandi'), 'javobsiz' => $t('en_e_javobsiz'),
    'tugadi' => $t('en_e_tugadi')],
    JSON_UNESCAPED_UNICODE | JSON_HEX_APOS);
$PAGE->requires->js_amd_inline("
require([], function() {
    var L = $labels;
    var CMID = " . (int) $cmid . ";
    function post(data, cb) {
        var fd = new FormData();
        Object.keys(data).forEach(function(k) { fd.append(k, data[k]); });
        fd.append('cmid', CMID);
        fd.append('sesskey', M.cfg.sesskey);
        fetch('" . $ajaxurl . "', {method: 'POST', body: fd, credentials: 'same-origin'})
            .then(function(r) { return r.json(); }).then(function(j) { cb(null, j); })
            .catch(function(e) { cb(e); });
    }
    function ai(row, cb) {
        var btn = row.querySelector('.tz-ai-btn');
        var sabab = row.querySelector('.tz-ai-sabab');
        btn.disabled = true;
        sabab.textContent = L.kutish;
        post({action: 'aiessay', attempt: row.dataset.attempt}, function(err, j) {
            btn.disabled = false;
            if (err || !j || !j.ok) {
                sabab.textContent = L.xato + (j && j.xabar ? ' — ' + j.xabar : '');
                if (cb) { cb(); } return;
            }
            if (j.bosh) { sabab.textContent = L.javobsiz; if (cb) { cb(); } return; }
            row.querySelector('.tz-ball').value = j.ball;
            row.querySelector('.tz-izoh').value = j.izoh || '';
            sabab.textContent = '✨ ' + j.ball + ' — ' + (j.sabab || '');
            if (cb) { cb(); }
        });
    }
    document.querySelectorAll('.tz-essay-row').forEach(function(row) {
        row.querySelector('.tz-ai-btn').addEventListener('click', function() { ai(row); });
        row.querySelector('.tz-saqla').addEventListener('click', function() {
            var ball = row.querySelector('.tz-ball').value;
            if (ball === '') { return; }
            var b = row.querySelector('.tz-saqla');
            b.disabled = true;
            post({action: 'essaybaho', attempt: row.dataset.attempt, mark: ball,
                  comment: row.querySelector('.tz-izoh').value}, function(err, j) {
                b.disabled = false;
                if (!err && j && j.ok) {
                    b.textContent = '✓ ' + L.saqlandi;
                    b.classList.remove('btn-success');
                    b.classList.add('btn-outline-success');
                    row.style.borderLeft = '4px solid #15803d';
                }
            });
        });
    });
    document.getElementById('tz-ai-all').addEventListener('click', function() {
        var rows = Array.prototype.filter.call(
            document.querySelectorAll('.tz-essay-row'),
            function(r) { return r.dataset.bosh !== '1'; });
        var i = 0;
        var holat = document.getElementById('tz-ai-holat');
        this.disabled = true;
        (function keyingi() {
            if (i >= rows.length) { holat.textContent = L.tugadi; return; }
            holat.textContent = (i + 1) + ' / ' + rows.length + '…';
            ai(rows[i++], keyingi);
        })();
    });
});");

maket::tugat();
