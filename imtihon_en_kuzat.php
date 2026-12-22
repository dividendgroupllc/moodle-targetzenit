<?php
// INGLIZ TILI IMTIHONI — JONLI KUZATUV (o'qituvchi).
//
// 10 soniyada yangilanadigan jadval: kim boshladi, nechta javob berdi, fokus
// buzilishlari (blur/fullscreen'dan chiqish), topshirganlarning balli.
// Baholash: obyektiv savollar avto; writing — yadro «qo'lda baholash»
// hisobotiga havola (imtihon_baho.php bilan bir xil yondashuv).

require(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

use local_targetzenit\imtihon_en;
use local_targetzenit\output\maket;

$cmid = required_param('cmid', PARAM_INT);
$cm = get_coursemodule_from_id('quiz', $cmid, 0, false, MUST_EXIST);
require_login($cm->course, false, $cm);
$modcontext = context_module::instance($cm->id);
require_capability('mod/quiz:viewreports', $modcontext);

$ex = imtihon_en::by_cmid($cmid);
if (!$ex) {
    throw new moodle_exception('invalidrecord', 'error');
}
$t = fn(string $k, $a = null) => get_string($k, 'local_targetzenit', $a);

$PAGE->set_context($modcontext);
$PAGE->set_url(new moodle_url('/local/targetzenit/imtihon_en_kuzat.php', ['cmid' => $cmid]));
$PAGE->set_pagelayout('embedded');
$PAGE->set_title($t('en_k_title'));
$PAGE->requires->css('/local/targetzenit/styles.css');

$quizobj = imtihon_en::quizobj($ex);
$quiz = $quizobj->get_quiz();
$config = imtihon_en::config($ex);
$parol = (string) ($config['sozlama']['parol'] ?? '');

maket::boshla('imtihon');
echo html_writer::start_div('tz-ishstoli-wrap');

echo html_writer::div(html_writer::link(new moodle_url('/local/targetzenit/imtihonlar.php'),
    '← ' . $t('im_nav'), ['class' => 'btn btn-sm btn-outline-secondary']), 'mb-3');
echo html_writer::tag('div', '🇬🇧 ' . format_string($quiz->name), ['class' => 'tzp-h1']);
echo html_writer::tag('div', $t('en_k_sub'), ['class' => 'tzp-sub']);

echo html_writer::start_div('tz-oqp-cols');
echo html_writer::start_div('tz-oqp-main');

// Jonli jadval (JS to'ldiradi).
echo html_writer::start_div('tzp-card p-0 tz-scroll');
echo html_writer::start_tag('table', ['class' => 'tz-im-table', 'style' => 'min-width:620px']);
echo html_writer::tag('thead', html_writer::tag('tr',
    html_writer::tag('th', $t('en_k_oquvchi'))
    . html_writer::tag('th', $t('en_k_holat'))
    . html_writer::tag('th', $t('en_k_javob'))
    . html_writer::tag('th', $t('en_k_buzilish'))
    . html_writer::tag('th', $t('en_k_ball'))));
echo html_writer::tag('tbody', html_writer::tag('tr',
    html_writer::tag('td', '…', ['colspan' => 5])),
    ['id' => 'tz-kuzat-body']);
echo html_writer::end_tag('table');
echo html_writer::end_div();
echo html_writer::div('', 'tzp-note', ['id' => 'tz-kuzat-vaqt']);
echo html_writer::end_div();   // main

// O'ng ustun: imtihon ma'lumotlari + havolalar.
echo html_writer::start_div('tz-oqp-side');
echo html_writer::start_div('tzp-card');
echo html_writer::tag('div', $t('en_k_info'), ['class' => 'tzp-h3']);
$kv = fn($lab, $val) => html_writer::div(html_writer::tag('span', $lab)
    . html_writer::tag('b', $val), 'tz-kv');
echo $kv($t('im_w_start'), $quiz->timeopen
    ? userdate((int) $quiz->timeopen, '%d %b · %H:%M') : '—');
echo $kv($t('im_w_duration'), round(((int) $quiz->timelimit) / 60) . ' min');
echo $kv($t('im_w_password'), $parol !== '' ? s($parol) : '—');
echo $kv($t('en_k_audio'), $ex->audiomavjud ? '✓' : '—');

// Kech kirish oynasi — shu yerdan O'ZGARTIRILADI (0 = yopilishgacha ochiq).
$kech = (int) ($config['sozlama']['kech'] ?? 30);
echo html_writer::div(
    html_writer::tag('label', $t('en_w_kech'), ['class' => 'mb-1'])
    . html_writer::start_div('d-flex', ['style' => 'gap:6px'])
    . html_writer::empty_tag('input', ['type' => 'number', 'id' => 'tz-kech',
        'class' => 'form-control', 'style' => 'width:90px', 'min' => 0,
        'value' => $kech])
    . html_writer::tag('button', $t('en_e_saqla'),
        ['type' => 'button', 'id' => 'tz-kech-saqla', 'class' => 'btn btn-sm btn-outline-primary'])
    . html_writer::end_div(), 'mt-2');
echo html_writer::div($t('en_k_kech_note'), 'tzp-note');
echo html_writer::end_div();

$playerurl = new moodle_url('/local/targetzenit/imtihon_en.php', ['cmid' => $cmid]);
echo html_writer::start_div('tzp-card');
echo html_writer::tag('div', $t('en_k_havola'), ['class' => 'tzp-h3']);
echo html_writer::div($t('en_k_havola_note'), 'tzp-sub mb-2');
echo html_writer::empty_tag('input', ['type' => 'text', 'class' => 'form-control mb-2',
    'readonly' => 'readonly', 'value' => $playerurl->out(false),
    'onclick' => 'this.select()']);
echo html_writer::link($playerurl, $t('en_k_sinab') . ' →',
    ['class' => 'btn btn-sm btn-outline-secondary', 'target' => '_blank']);
echo html_writer::end_div();

echo html_writer::start_div('tzp-card');
echo html_writer::tag('div', $t('en_k_baho'), ['class' => 'tzp-h3']);
echo html_writer::div($t('en_k_baho_note'), 'tzp-sub mb-2');
echo html_writer::link(new moodle_url('/local/targetzenit/imtihon_en_essay.php',
    ['cmid' => $cmid]),
    '✨ ' . $t('en_e_title') . ' →', ['class' => 'btn btn-sm btn-primary mb-1']);
echo ' ';
echo html_writer::link(new moodle_url('/mod/quiz/report.php',
    ['id' => $cmid, 'mode' => 'grading']),
    $t('en_k_essay') . ' →', ['class' => 'btn btn-sm btn-outline-secondary mb-1']);
echo ' ';
echo html_writer::link(new moodle_url('/mod/quiz/report.php',
    ['id' => $cmid, 'mode' => 'overview']),
    $t('en_k_overview') . ' →', ['class' => 'btn btn-sm btn-outline-secondary mb-1']);
echo ' ';
echo html_writer::link(new moodle_url('/local/targetzenit/imtihon_baho.php',
    ['cmid' => $cmid]),
    $t('im_b_title') . ' →', ['class' => 'btn btn-sm btn-outline-secondary mb-1']);
echo html_writer::end_div();
echo html_writer::end_div();   // side
echo html_writer::end_div();   // cols

echo html_writer::end_div();   // wrap

$ajaxurl = (new moodle_url('/local/targetzenit/imtihon_en_ajax.php'))->out(false);
$labels = json_encode([
    'kirmagan' => $t('en_k_kirmagan'), 'ishlamoqda' => $t('en_k_ishlamoqda'),
    'topshirdi' => $t('en_k_topshirdi'), 'yangilandi' => $t('en_k_yangilandi'),
    'qulf' => $t('en_k_qulf'), 'ruxsat' => $t('en_k_ruxsat'),
], JSON_UNESCAPED_UNICODE | JSON_HEX_APOS);
$PAGE->requires->js_amd_inline("
require([], function() {
    var L = $labels;
    var body = document.getElementById('tz-kuzat-body');
    var vaqt = document.getElementById('tz-kuzat-vaqt');
    function esc(s) { var d = document.createElement('i');
        d.textContent = String(s); return d.innerHTML; }
    function yukla() {
        var fd = new FormData();
        fd.append('action', 'kuzat');
        fd.append('cmid', '" . (int) $cmid . "');
        fd.append('sesskey', M.cfg.sesskey);
        fetch('" . $ajaxurl . "', {method: 'POST', body: fd, credentials: 'same-origin'})
        .then(function(r) { return r.json(); })
        .then(function(j) {
            if (!j.ok) { return; }
            var h = '';
            j.rows.forEach(function(r) {
                var pill = r.holat === 'topshirdi'
                    ? '<span class=\"tz-pill tz-pill-a\">' + esc(L.topshirdi) + '</span>'
                    : r.holat === 'ishlamoqda'
                    ? '<span class=\"tz-pill\" style=\"background:#fef3c7\">' + esc(L.ishlamoqda) + '</span>'
                    : '<span class=\"tz-pill\">' + esc(L.kirmagan) + '</span>';
                if (r.qulf) {
                    pill = '<span class=\"tz-pill tz-pill-r\">🔒 ' + esc(L.qulf) + '</span> '
                        + '<button class=\"btn btn-sm btn-danger tz-ruxsat\" data-a=\"'
                        + r.attemptid + '\" data-u=\"' + r.userid + '\">'
                        + esc(L.ruxsat) + '</button>';
                }
                var buz = r.buzilish > 0
                    ? '<b style=\"color:#b91c1c\">' + r.buzilish + '</b>' : '0';
                h += '<tr' + (r.qulf ? ' style=\"background:#fdecec\"' : '') + '><td>'
                    + esc(r.ism) + '</td><td>' + pill + '</td><td>'
                    + (r.holat === 'ishlamoqda'
                        ? (r.javoblangan >= 0 ? r.javoblangan + ' / ' + r.jami : '…')
                        : (r.holat === 'topshirdi' ? r.jami + ' / ' + r.jami : '—'))
                    + '</td><td>' + buz + '</td><td>'
                    + (r.ball !== null
                        ? '<b>' + r.ball + '</b> / ' + r.maxball
                            + ' <span class=\"tz-pill tz-pill-a\">' + r.foiz + '%</span>'
                        : '—') + '</td></tr>';
            });
            body.innerHTML = h || '<tr><td colspan=\"5\">—</td></tr>';
            vaqt.textContent = L.yangilandi + ' ' + new Date().toLocaleTimeString();
        }).catch(function() {});
    }
    body.addEventListener('click', function(e) {
        var b = e.target.closest('.tz-ruxsat');
        if (!b) { return; }
        b.disabled = true;
        var fd = new FormData();
        fd.append('action', 'ruxsat');
        fd.append('cmid', '" . (int) $cmid . "');
        fd.append('sesskey', M.cfg.sesskey);
        fd.append('attempt', b.getAttribute('data-a'));
        fd.append('userid', b.getAttribute('data-u'));
        fetch('" . $ajaxurl . "', {method: 'POST', body: fd, credentials: 'same-origin'})
            .then(function() { yukla(); });
    });
    var kbtn = document.getElementById('tz-kech-saqla');
    kbtn.addEventListener('click', function() {
        kbtn.disabled = true;
        var fd = new FormData();
        fd.append('action', 'kechoyna');
        fd.append('cmid', '" . (int) $cmid . "');
        fd.append('sesskey', M.cfg.sesskey);
        fd.append('min', document.getElementById('tz-kech').value || 0);
        fetch('" . $ajaxurl . "', {method: 'POST', body: fd, credentials: 'same-origin'})
            .then(function(r) { return r.json(); })
            .then(function(j) {
                kbtn.disabled = false;
                kbtn.textContent = (j && j.ok) ? '✓' : '✗';
                setTimeout(function() { kbtn.textContent = " . json_encode($t('en_e_saqla')) . "; }, 2000);
            });
    });
    yukla();
    setInterval(yukla, 10000);
});");

maket::tugat();
