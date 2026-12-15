<?php
// INGLIZ TILI IMTIHONI — O'QUVCHI PLEYERI (IELTS computer-delivered uslubi).
//
// Mustaqil to'liq-ekran sahifa (portal maketisiz): tepa panelda taymer va
// holat, pastda savol navigatori, o'rtada part mazmuni. Reading: chapda matn,
// o'ngda savollar (mustaqil skroll, suriladigan chiziq). Listening: audio BIR
// MARTA. Writing: jonli so'z hisobi. Hamma javob yadro quiz urinishiga
// imtihon_en_ajax orqali yoziladi (avtosaqlash 4 soniyada).
//
// Nazorat: to'liq ekran majburiy (chiqsa parda tushadi), fokus yo'qolishi
// log'ga yoziladi — o'qituvchi jonli kuzatuvda ko'radi. Bu "qulflamaydi,
// lekin ushlaydi" modeli; haqiqiy qulf faqat SEB'da bor.

require(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

use local_targetzenit\imtihon_en;

$cmid = required_param('cmid', PARAM_INT);
$cm = get_coursemodule_from_id('quiz', $cmid, 0, false, MUST_EXIST);
require_login($cm->course, false, $cm);
$modcontext = context_module::instance($cm->id);
require_capability('mod/quiz:attempt', $modcontext);

$ex = imtihon_en::by_cmid($cmid);
if (!$ex || $ex->holat !== 'tayyor') {
    throw new moodle_exception('invalidrecord', 'error');
}

$t = fn(string $k, $a = null) => get_string($k, 'local_targetzenit', $a);

$quizobj = imtihon_en::quizobj($ex);
$quiz = $quizobj->get_quiz();
$config = imtihon_en::player_config($ex);
$holat = imtihon_en::holat($ex, (int) $USER->id);

$parolkerak = (string) (imtihon_en::config($ex)['sozlama']['parol'] ?? '') !== ''
    && !has_capability('mod/quiz:preview', $modcontext);

$jamisavol = 0;
foreach ($config['parts'] as $p) {
    $jamisavol += count(array_filter($p['questions'], fn($q) => $q['w'] !== 'info'));
}

$boot = [
    'cmid' => $cmid,
    'sesskey' => sesskey(),
    'ajax' => (new moodle_url('/local/targetzenit/imtihon_en_ajax.php'))->out(false),
    'name' => format_string($quiz->name),
    'course' => format_string(get_course($cm->course)->fullname),
    'student' => fullname($USER),
    'durationmin' => (int) round(((int) $quiz->timelimit) / 60),
    'parolkerak' => $parolkerak,
    'config' => $config,
    'holat' => $holat,
    'jamisavol' => $jamisavol,
];

$L = [];
foreach (['en_p_start', 'en_p_resume', 'en_p_parol', 'en_p_parol_err', 'en_p_rules_t',
          'en_p_rule1', 'en_p_rule2', 'en_p_rule3', 'en_p_rule4', 'en_p_dur',
          'en_p_parts', 'en_p_qs', 'en_p_closed', 'en_p_early', 'en_p_done_t',
          'en_p_done', 'en_p_submit', 'en_p_submit_q', 'en_p_unans', 'en_p_cancel',
          'en_p_confirm', 'en_p_saving', 'en_p_saved', 'en_p_saveerr', 'en_p_fs_t',
          'en_p_fs', 'en_p_timeup', 'en_p_audio_play', 'en_p_audio_resume',
          'en_p_audio_done', 'en_p_audio_once', 'en_p_flag', 'en_p_words',
          'en_p_choose', 'en_p_tfng_i', 'en_p_gap_i', 'en_p_essay_i',
          'en_p_already', 'en_p_err', 'en_p_min'] as $k) {
    $L[$k] = $t($k);
}
$bootjson = json_encode($boot, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS);
$ljson = json_encode($L, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS);

header('Content-Type: text/html; charset=utf-8');
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php echo s($boot['name']); ?></title>
<style>
:root{
  --ink:#1c2433; --mut:#67738a; --line:#e3e7ef; --bg:#f2f4f8; --card:#fff;
  --acc:#2457d6; --accsoft:#e8eefc; --ok:#15803d; --oksoft:#e7f6ec;
  --warn:#b45309; --bad:#b91c1c; --badsoft:#fdecec; --flag:#d97706;
}
*{box-sizing:border-box; margin:0}
html,body{height:100%}
body{font:15px/1.55 -apple-system,"Segoe UI",Roboto,Arial,sans-serif;
  color:var(--ink); background:var(--bg); overflow:hidden}
button{font:inherit; cursor:pointer}
input,textarea{font:inherit; color:inherit}

/* ======================= umumiy qobiq ======================= */
#app{height:100vh; display:flex; flex-direction:column}
.hdr{display:flex; align-items:center; gap:14px; padding:10px 18px;
  background:var(--card); border-bottom:1px solid var(--line); flex:0 0 auto}
.hdr .who b{display:block; font-size:14px}
.hdr .who small{color:var(--mut)}
.timer{margin-left:auto; margin-right:auto; text-align:center}
.timer b{font-size:24px; font-variant-numeric:tabular-nums; letter-spacing:1px}
.timer.t-warn b{color:var(--warn)} .timer.t-bad b{color:var(--bad);
  animation:puls 1s infinite}
@keyframes puls{50%{opacity:.35}}
.hdr-right{display:flex; align-items:center; gap:12px}
.save-ind{font-size:12px; color:var(--mut); min-width:86px; text-align:right}
.save-ind.err{color:var(--bad)}
.btn{border:1px solid var(--line); background:var(--card); border-radius:9px;
  padding:8px 16px; font-weight:600}
.btn-pri{background:var(--acc); border-color:var(--acc); color:#fff}
.btn-pri:hover{filter:brightness(1.07)}
.btn-done{background:var(--ok); border-color:var(--ok); color:#fff}
.vol{display:none; align-items:center; gap:6px; color:var(--mut)}
.vol input{width:90px; accent-color:var(--acc)}

/* ======================= asosiy maydon ======================= */
.main{flex:1 1 auto; min-height:0; display:flex}
.pane{overflow-y:auto; padding:26px 30px 100px; min-width:0}
.pane-l{flex:0 0 50%; background:var(--card); border-right:1px solid var(--line)}
.pane-r{flex:1 1 auto}
.divider{flex:0 0 6px; cursor:col-resize; background:var(--line); position:relative}
.divider:hover,.divider.drag{background:var(--acc)}
.single .pane-r{max-width:860px; margin:0 auto}
.part-title{font-size:13px; font-weight:700; letter-spacing:.08em;
  text-transform:uppercase; color:var(--acc); margin-bottom:6px}
.passage{white-space:pre-wrap; font-size:16px; line-height:1.75}
.passage h1{font-size:19px; margin-bottom:10px}

/* savollar */
.grp-i{font-size:13px; font-weight:600; color:var(--mut); background:var(--accsoft);
  border-left:3px solid var(--acc); padding:8px 12px; border-radius:0 8px 8px 0;
  margin:26px 0 14px}
.grp-i:first-child{margin-top:0}
.q{background:var(--card); border:1px solid var(--line); border-radius:12px;
  padding:14px 16px; margin-bottom:12px; scroll-margin:90px}
.q.cur{border-color:var(--acc); box-shadow:0 0 0 3px var(--accsoft)}
.q-top{display:flex; gap:10px; align-items:flex-start}
.q-n{flex:0 0 auto; width:26px; height:26px; border-radius:8px; background:var(--accsoft);
  color:var(--acc); font-weight:700; font-size:13px; display:flex;
  align-items:center; justify-content:center}
.q-text{flex:1 1 auto; font-size:15px}
.q-flag{flex:0 0 auto; border:none; background:none; font-size:17px; opacity:.45;
  filter:grayscale(1); padding:2px}
.q-flag.on{opacity:1; filter:none}
.opts{margin:10px 0 0 36px; display:flex; flex-direction:column; gap:7px}
.opt{display:flex; gap:10px; align-items:center; border:1.5px solid var(--line);
  border-radius:10px; padding:8px 12px; cursor:pointer; background:var(--card);
  text-align:left; width:100%}
.opt:hover{border-color:#b9c6e8}
.opt .ol{flex:0 0 24px; height:24px; border-radius:50%; border:1.5px solid var(--line);
  display:flex; align-items:center; justify-content:center; font-size:12px; font-weight:700;
  color:var(--mut)}
.opt.sel{border-color:var(--acc); background:var(--accsoft)}
.opt.sel .ol{background:var(--acc); border-color:var(--acc); color:#fff}
.pills{margin:10px 0 0 36px; display:flex; gap:8px; flex-wrap:wrap}
.pill{border:1.5px solid var(--line); border-radius:999px; padding:6px 16px;
  font-weight:600; font-size:13px; background:var(--card)}
.pill.sel{border-color:var(--acc); background:var(--acc); color:#fff}
.gap-in{border:none; border-bottom:2px solid var(--acc); background:var(--accsoft);
  border-radius:6px 6px 0 0; padding:3px 10px; min-width:150px; font-size:15px}
.gap-in:focus{outline:none; background:#dbe6fb}
.essay-ta{width:100%; min-height:46vh; border:1px solid var(--line); border-radius:12px;
  padding:14px 16px; font-size:15px; line-height:1.7; resize:vertical}
.essay-ta:focus{outline:2px solid var(--accsoft); border-color:var(--acc)}
.wc{margin-top:6px; font-size:13px; color:var(--mut)}
.wc b{color:var(--ink)}
.wc.low b{color:var(--warn)}

/* audio kartasi */
.audio-card{background:var(--card); border:1px solid var(--line); border-radius:14px;
  padding:26px; text-align:center}
.audio-card .ic{font-size:40px}
.audio-note{color:var(--mut); font-size:13px; margin:10px 0 16px}
.audio-bar{height:7px; background:var(--line); border-radius:99px; overflow:hidden;
  margin-top:18px}
.audio-bar i{display:block; height:100%; width:0; background:var(--acc)}
.eq{display:none; gap:3px; justify-content:center; margin-top:14px; height:22px;
  align-items:flex-end}
.eq i{width:4px; background:var(--acc); border-radius:2px; animation:eq 1s infinite ease-in-out}
.eq i:nth-child(2){animation-delay:.2s}.eq i:nth-child(3){animation-delay:.4s}
.eq i:nth-child(4){animation-delay:.1s}.eq i:nth-child(5){animation-delay:.3s}
@keyframes eq{0%,100%{height:5px}50%{height:22px}}

/* ======================= pastki navigator ======================= */
.ftr{flex:0 0 auto; background:var(--card); border-top:1px solid var(--line);
  padding:8px 14px; display:flex; align-items:center; gap:14px; overflow-x:auto}
.ptab{border:1px solid var(--line); background:var(--bg); border-radius:9px;
  padding:6px 13px; font-weight:700; font-size:13px; white-space:nowrap}
.ptab small{display:block; font-weight:500; font-size:10px; color:var(--mut)}
.ptab.on{background:var(--acc); border-color:var(--acc); color:#fff}
.ptab.on small{color:#cdd9f7}
.nums{display:flex; gap:5px; align-items:center}
.nbox{width:30px; height:30px; border:1.5px solid var(--line); border-radius:7px;
  background:var(--card); font-size:12px; font-weight:600; color:var(--mut);
  position:relative; flex:0 0 auto}
.nbox.ans{background:var(--acc); border-color:var(--acc); color:#fff}
.nbox.flg::after{content:''; position:absolute; top:-4px; right:-4px; width:9px;
  height:9px; border-radius:50%; background:var(--flag); border:1.5px solid #fff}
.nbox.cur{outline:2px solid var(--acc); outline-offset:1px}
.nsep{width:1px; height:22px; background:var(--line); margin:0 4px; flex:0 0 auto}

/* ======================= ekranlar / pardalar ======================= */
.scr{position:fixed; inset:0; display:flex; align-items:center; justify-content:center;
  padding:20px; background:var(--bg); z-index:50; overflow:auto}
.scr-card{background:var(--card); border:1px solid var(--line); border-radius:18px;
  max-width:560px; width:100%; padding:34px 36px; box-shadow:0 18px 50px rgba(28,36,51,.10)}
.scr-card h1{font-size:22px; margin-bottom:4px}
.scr-card .crs{color:var(--mut); margin-bottom:18px}
.meta{display:flex; gap:10px; flex-wrap:wrap; margin-bottom:18px}
.chip{background:var(--accsoft); color:var(--acc); font-weight:700; font-size:13px;
  border-radius:999px; padding:6px 14px}
.rules{background:var(--bg); border-radius:12px; padding:14px 18px; margin-bottom:18px}
.rules b{display:block; margin-bottom:6px; font-size:13px; text-transform:uppercase;
  letter-spacing:.06em; color:var(--mut)}
.rules li{margin:5px 0 5px 18px; font-size:14px}
.parol-in{width:100%; border:1.5px solid var(--line); border-radius:10px;
  padding:10px 14px; margin-bottom:14px; font-size:16px; letter-spacing:2px}
.scr .err{color:var(--bad); font-size:13px; margin:-6px 0 12px; min-height:18px}
.big{width:100%; padding:13px; font-size:16px; border-radius:11px}
.overlay{position:fixed; inset:0; background:rgba(16,22,34,.93); z-index:90;
  display:none; align-items:center; justify-content:center; color:#fff; text-align:center}
.overlay .in{max-width:420px; padding:24px}
.overlay h2{margin-bottom:10px}
.overlay p{color:#aeb8cc; margin-bottom:22px}
.modal{position:fixed; inset:0; background:rgba(16,22,34,.5); z-index:80;
  display:none; align-items:center; justify-content:center}
.modal .in{background:var(--card); border-radius:16px; padding:28px 30px; max-width:420px;
  width:92%}
.modal h3{margin-bottom:8px}
.modal p{color:var(--mut); margin-bottom:20px}
.modal .row{display:flex; gap:10px; justify-content:flex-end}
.done-ic{width:74px; height:74px; border-radius:50%; background:var(--oksoft);
  color:var(--ok); font-size:36px; display:flex; align-items:center;
  justify-content:center; margin:0 auto 18px}
[hidden]{display:none!important}
@media (max-width:860px){
  .main{flex-direction:column}
  .pane-l{flex:0 0 42%; border-right:none; border-bottom:1px solid var(--line)}
  .divider{display:none}
  .hdr{padding:8px 10px; gap:8px} .timer b{font-size:19px}
}
</style>
</head>
<body>

<div id="app" hidden>
  <div class="hdr">
    <div class="who"><b id="h-name"></b><small id="h-student"></small></div>
    <div class="timer" id="timer"><b>--:--</b></div>
    <div class="hdr-right">
      <span class="vol" id="vol">🔊<input type="range" min="0" max="100" value="90" id="vol-in"></span>
      <span class="save-ind" id="save-ind"></span>
      <button class="btn btn-done" id="btn-submit"></button>
    </div>
  </div>
  <div class="main" id="main"></div>
  <div class="ftr" id="ftr"></div>
</div>

<div class="scr" id="scr-start">
  <div class="scr-card">
    <h1 id="s-name"></h1>
    <div class="crs" id="s-course"></div>
    <div class="meta" id="s-meta"></div>
    <div class="rules" id="s-rules"></div>
    <input class="parol-in" id="s-parol" type="password" autocomplete="off" hidden>
    <div class="err" id="s-err"></div>
    <button class="btn btn-pri big" id="s-btn"></button>
  </div>
</div>

<div class="overlay" id="fs-overlay">
  <div class="in">
    <h2 id="fs-t"></h2><p id="fs-p"></p>
    <button class="btn btn-pri big" id="fs-btn"></button>
  </div>
</div>

<div class="modal" id="submit-modal">
  <div class="in">
    <h3 id="m-t"></h3><p id="m-p"></p>
    <div class="row">
      <button class="btn" id="m-cancel"></button>
      <button class="btn btn-done" id="m-ok"></button>
    </div>
  </div>
</div>

<audio id="audio" preload="auto"></audio>

<script>
var BOOT = <?php echo $bootjson; ?>;
var L = <?php echo $ljson; ?>;

(function() {
'use strict';
var C = BOOT.config, parts = C.parts;
var answers = {};        // slot -> qiymat (lokal nusxa)
var dirty = {};          // saqlanmagan o'zgarishlar
var flags = {};          // slot -> belgilangan (faqat shu brauzerda)
var attemptid = 0, deadline = 0, skew = 0;   // skew = server - client
var curPart = 0, finished = false, saveTimer = null, saving = false;
var audioStart = 0, audioDone = false;

var $ = function(id) { return document.getElementById(id); };
function el(tag, cls, html) {
    var e = document.createElement(tag);
    if (cls) { e.className = cls; }
    if (html !== undefined) { e.innerHTML = html; }
    return e;
}
function esc(s) {
    return String(s).replace(/[&<>"']/g, function(c) {
        return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];
    });
}
function post(action, data, cb) {
    var fd = new FormData();
    fd.append('action', action);
    fd.append('cmid', BOOT.cmid);
    fd.append('sesskey', BOOT.sesskey);
    Object.keys(data || {}).forEach(function(k) { fd.append(k, data[k]); });
    fetch(BOOT.ajax, {method: 'POST', body: fd, credentials: 'same-origin'})
        .then(function(r) { return r.json(); })
        .then(function(j) { cb(null, j); })
        .catch(function(e) { cb(e); });
}

/* =================== KIRISH EKRANI =================== */
function startScreen() {
    $('s-name').textContent = BOOT.name;
    $('s-course').textContent = BOOT.course + ' · ' + BOOT.student;
    var qn = 0;
    parts.forEach(function(p) { qn += realQs(p).length; });
    $('s-meta').innerHTML =
        '<span class="chip">⏱ ' + BOOT.durationmin + ' min</span>' +
        '<span class="chip">' + parts.length + ' ' + esc(L.en_p_parts) + '</span>' +
        '<span class="chip">' + qn + ' ' + esc(L.en_p_qs) + '</span>';
    $('s-rules').innerHTML = '<b>' + esc(L.en_p_rules_t) + '</b><ul>' +
        [L.en_p_rule1, L.en_p_rule2, L.en_p_rule3, L.en_p_rule4]
            .map(function(r) { return '<li>' + esc(r) + '</li>'; }).join('') + '</ul>';

    var davom = BOOT.holat.attemptid > 0;
    if (BOOT.holat.finished && !davom) {
        $('s-btn').textContent = L.en_p_already;
        $('s-btn').disabled = true;
        return;
    }
    if (BOOT.parolkerak && !davom) { $('s-parol').hidden = false;
        $('s-parol').placeholder = L.en_p_parol; }
    $('s-btn').textContent = davom ? L.en_p_resume : L.en_p_start;
    $('s-btn').addEventListener('click', function() {
        $('s-btn').disabled = true;
        $('s-err').textContent = '';
        reqFullscreen();
        post('boshla', {parol: $('s-parol').value || ''}, function(err, j) {
            $('s-btn').disabled = false;
            if (err || !j) { $('s-err').textContent = L.en_p_err; return; }
            if (!j.ok) {
                $('s-err').textContent =
                    j.kod === 'parol' ? L.en_p_parol_err :
                    j.kod === 'erta' ? L.en_p_early :
                    j.kod === 'kech' || j.kod === 'yopiq' ? L.en_p_closed :
                    j.kod === 'topshirilgan' ? L.en_p_already : L.en_p_err;
                return;
            }
            attemptid = j.attemptid;
            deadline = j.deadline;
            // davom etishda saqlangan javoblarni yuklaymiz
            post('holat', {}, function(e2, h) {
                if (!e2 && h && h.ok) {
                    answers = h.answers || {};
                    audioStart = h.audiostart || 0;
                    skew = h.now - Math.round(Date.now() / 1000);
                }
                examStart();
            });
        });
    });
}

/* =================== IMTIHON =================== */
function examStart() {
    try { flags = JSON.parse(localStorage.getItem('tzen_flags_' + attemptid)) || {}; }
    catch (e) { flags = {}; }
    $('scr-start').remove();
    $('app').hidden = false;
    $('h-name').textContent = BOOT.name;
    $('h-student').textContent = BOOT.student;
    $('btn-submit').textContent = L.en_p_submit;
    $('btn-submit').addEventListener('click', submitAsk);
    buildFooter();
    showPart(0);
    setInterval(tick, 1000);
    tick();
    saveTimer = setInterval(flush, 4000);
    guards();
}

function now() { return Math.round(Date.now() / 1000) + skew; }

function tick() {
    if (!deadline || finished) { return; }
    var left = deadline - now();
    if (left <= 0) { timeUp(); return; }
    var m = Math.floor(left / 60), s = left % 60;
    var tt = $('timer');
    tt.firstElementChild.textContent =
        (m < 10 ? '0' : '') + m + ':' + (s < 10 ? '0' : '') + s;
    tt.className = 'timer' + (left <= 300 ? ' t-bad' : (left <= 600 ? ' t-warn' : ''));
}

/* ---------- partni chizish ---------- */
function showPart(pi) {
    curPart = pi;
    var p = parts[pi];
    var main = $('main');
    main.innerHTML = '';
    main.classList.remove('single');

    var left = null;
    if (p.type === 'reading' && p.passage) {
        left = el('div', 'pane pane-l');
        left.appendChild(el('div', 'part-title', esc(p.title)));
        var pg = el('div', 'passage');
        pg.textContent = p.passage;
        left.appendChild(pg);
    } else if (p.type === 'listening') {
        left = el('div', 'pane pane-l');
        left.appendChild(el('div', 'part-title', esc(p.title)));
        left.appendChild(audioCard());
    } else if (p.type === 'writing') {
        var wreal = realQs(p);
        var wtask = wreal.length === 1 ? wreal[0].text : '';
        if (wtask) {
            left = el('div', 'pane pane-l');
            left.appendChild(el('div', 'part-title', esc(p.title)));
            var tk = el('div', 'passage');
            tk.textContent = wtask;
            left.appendChild(tk);
        }
    }

    var right = el('div', 'pane pane-r');
    if (!left) {
        main.classList.add('single');
        right.appendChild(el('div', 'part-title', esc(p.title)));
    }
    renderQuestions(p, right, !!left);

    if (left) {
        main.appendChild(left);
        var dv = el('div', 'divider');
        main.appendChild(dv);
        dragDivider(dv, left);
    }
    main.appendChild(right);
    $('vol').style.display = (p.type === 'listening') ? 'flex' : 'none';
    buildFooter();
}

function grpLabel(w) {
    return w === 'test' ? L.en_p_choose : w === 'tfng' ? L.en_p_tfng_i :
           w === 'gap' ? L.en_p_gap_i : L.en_p_essay_i;
}

function realQs(p) {
    return p.questions.filter(function(q) { return q.w !== 'info'; });
}

function renderQuestions(p, box, haveLeft) {
    // INSTR qatorlari bo'lsa — ko'rsatmalarni o'qituvchi yozgan, avtomatik
    // guruh yorlig'i chizilmaydi (ikki banner ustma-ust tushmasin).
    var hasInfo = p.questions.some(function(q) { return q.w === 'info'; });
    var lastw = null;
    p.questions.forEach(function(q) {
        if (q.w === 'info') {
            box.appendChild(el('div', 'grp-i',
                esc(q.text).replace(/\n/g, '<br>')));
            return;
        }
        if (!hasInfo && q.w !== lastw) {
            box.appendChild(el('div', 'grp-i', esc(grpLabel(q.w))));
            lastw = q.w;
        }
        box.appendChild(questionEl(p, q, haveLeft));
    });
}

function questionEl(p, q, haveLeft) {
    var card = el('div', 'q');
    card.id = 'q-' + q.slot;
    var top = el('div', 'q-top');
    top.appendChild(el('span', 'q-n', q.slot));
    var qt = el('div', 'q-text');
    // Writing chap panelda ko'rsatilgan bo'lsa matnni takrorlamaymiz.
    var showtext = !(p.type === 'writing' && haveLeft && realQs(p).length === 1);
    if (q.w === 'gap') {
        qt.appendChild(gapText(q));
    } else if (showtext) {
        qt.textContent = q.text;
    } else {
        qt.innerHTML = '<i style="color:var(--mut)">' + esc(L.en_p_essay_i) + '</i>';
    }
    top.appendChild(qt);
    var fl = el('button', 'q-flag' + (flags[q.slot] ? ' on' : ''), '🚩');
    fl.title = L.en_p_flag;
    fl.addEventListener('click', function() {
        flags[q.slot] = !flags[q.slot];
        fl.classList.toggle('on', !!flags[q.slot]);
        try { localStorage.setItem('tzen_flags_' + attemptid, JSON.stringify(flags)); }
        catch (e) {}
        buildFooter();
    });
    top.appendChild(fl);
    card.appendChild(top);

    if (q.w === 'test') {
        var opts = el('div', 'opts');
        q.opts.forEach(function(o, i) {
            var b = el('button', 'opt' + (answers[q.slot] === i ? ' sel' : ''));
            b.type = 'button';
            b.innerHTML = '<span class="ol">' + 'ABCD'[i] + '</span><span>' + esc(o) + '</span>';
            b.addEventListener('click', function() {
                setAns(q.slot, i);
                opts.querySelectorAll('.opt').forEach(function(x, xi) {
                    x.classList.toggle('sel', xi === i);
                });
            });
            opts.appendChild(b);
        });
        card.appendChild(opts);
    } else if (q.w === 'tfng') {
        var pl = el('div', 'pills');
        q.opts.forEach(function(o, i) {
            var b = el('button', 'pill' + (answers[q.slot] === i ? ' sel' : ''), esc(o));
            b.type = 'button';
            b.addEventListener('click', function() {
                setAns(q.slot, i);
                pl.querySelectorAll('.pill').forEach(function(x, xi) {
                    x.classList.toggle('sel', xi === i);
                });
            });
            pl.appendChild(b);
        });
        card.appendChild(pl);
    } else if (q.w === 'essay') {
        var ta = el('textarea', 'essay-ta');
        ta.value = answers[q.slot] || '';
        ta.spellcheck = false;   // IELTS'dagidek: imlo tekshiruvi yo'q
        var wc = el('div', 'wc');
        var updWc = function() {
            var n = (ta.value.trim().match(/\S+/g) || []).length;
            wc.innerHTML = esc(L.en_p_words) + ': <b>' + n + '</b>' +
                (q.minword ? ' · ' + esc(L.en_p_min) + ' ' + q.minword : '');
            wc.className = 'wc' + (q.minword && n < q.minword ? ' low' : '');
        };
        ta.addEventListener('input', function() { setAns(q.slot, ta.value); updWc(); });
        updWc();
        card.appendChild(ta);
        card.appendChild(wc);
    }
    card.addEventListener('focusin', function() { markCur(q.slot); });
    card.addEventListener('click', function() { markCur(q.slot); });
    return card;
}

function gapText(q) {
    // ___ o'rniga input; topilmasa — matn + oxirida input.
    var frag = document.createDocumentFragment();
    var m = q.text.match(/_{2,}/);
    var mk = function() {
        var inp = document.createElement('input');
        inp.className = 'gap-in';
        inp.autocomplete = 'off';
        inp.value = answers[q.slot] || '';
        inp.addEventListener('input', function() { setAns(q.slot, inp.value); });
        return inp;
    };
    if (m) {
        frag.appendChild(document.createTextNode(q.text.slice(0, m.index)));
        frag.appendChild(mk());
        frag.appendChild(document.createTextNode(
            q.text.slice(m.index + m[0].length)));
    } else {
        frag.appendChild(document.createTextNode(q.text + '  '));
        frag.appendChild(mk());
    }
    return frag;
}

function markCur(slot) {
    document.querySelectorAll('.q.cur').forEach(function(x) {
        x.classList.remove('cur');
    });
    var c = $('q-' + slot);
    if (c) { c.classList.add('cur'); }
    document.querySelectorAll('.nbox').forEach(function(b) {
        b.classList.toggle('cur', +b.dataset.slot === slot);
    });
}

/* ---------- javob saqlash ---------- */
function setAns(slot, v) {
    answers[slot] = v;
    dirty[slot] = v;
    $('save-ind').textContent = L.en_p_saving;
    $('save-ind').className = 'save-ind';
    buildFooter();
}

function flush(cb) {
    var keys = Object.keys(dirty);
    if (!keys.length || saving || finished) { if (cb) { cb(); } return; }
    var batch = dirty;
    dirty = {};
    saving = true;
    post('saqla', {attempt: attemptid, javoblar: JSON.stringify(batch)},
        function(err, j) {
            saving = false;
            if (err || !j || !j.ok) {
                // qaytaramiz — keyingi flush yana urinadi
                Object.keys(batch).forEach(function(k) {
                    if (!(k in dirty)) { dirty[k] = batch[k]; }
                });
                $('save-ind').textContent = L.en_p_saveerr;
                $('save-ind').className = 'save-ind err';
            } else {
                $('save-ind').textContent = Object.keys(dirty).length
                    ? L.en_p_saving : L.en_p_saved;
                $('save-ind').className = 'save-ind';
            }
            if (cb) { cb(); }
        });
}

/* ---------- pastki navigator ---------- */
function buildFooter() {
    var f = $('ftr');
    f.innerHTML = '';
    parts.forEach(function(p, pi) {
        var tb = el('button', 'ptab' + (pi === curPart ? ' on' : ''),
            'Part ' + p.n + '<small>' + esc(p.type) + '</small>');
        tb.addEventListener('click', function() { showPart(pi); });
        f.appendChild(tb);
        var nn = el('div', 'nums');
        realQs(p).forEach(function(q) {
            var has = answers[q.slot] !== undefined && answers[q.slot] !== '';
            var b = el('button', 'nbox' + (has ? ' ans' : '') +
                (flags[q.slot] ? ' flg' : ''), q.slot);
            b.dataset.slot = q.slot;
            b.addEventListener('click', function() {
                if (pi !== curPart) { showPart(pi); }
                var c = $('q-' + q.slot);
                if (c) { c.scrollIntoView({behavior: 'smooth', block: 'center'}); }
                markCur(q.slot);
            });
            nn.appendChild(b);
        });
        f.appendChild(nn);
        if (pi < parts.length - 1) { f.appendChild(el('span', 'nsep')); }
    });
}

/* ---------- divider ---------- */
function dragDivider(dv, left) {
    var startX = 0, startW = 0;
    dv.addEventListener('pointerdown', function(e) {
        startX = e.clientX;
        startW = left.getBoundingClientRect().width;
        dv.classList.add('drag');
        dv.setPointerCapture(e.pointerId);
    });
    dv.addEventListener('pointermove', function(e) {
        if (!dv.classList.contains('drag')) { return; }
        var w = Math.min(Math.max(startW + e.clientX - startX, 260),
            window.innerWidth - 340);
        left.style.flex = '0 0 ' + w + 'px';
    });
    dv.addEventListener('pointerup', function() { dv.classList.remove('drag'); });
}

/* ---------- audio (listening) ---------- */
function audioCard() {
    var card = el('div', 'audio-card');
    var audio = $('audio');
    card.innerHTML = '<div class="ic">🎧</div>' +
        '<div class="audio-note">' + esc(L.en_p_audio_once) + '</div>';
    var btn = el('button', 'btn btn-pri big');
    var eq = el('div', 'eq', '<i></i><i></i><i></i><i></i><i></i>');
    var bar = el('div', 'audio-bar', '<i></i>');
    card.appendChild(btn);
    card.appendChild(eq);
    card.appendChild(bar);

    var play = function(offset) {
        post('audio', {attempt: attemptid}, function(err, j) {
            if (err || !j || !j.ok) { return; }
            audioStart = j.start;
            audio.src = C.audio;
            audio.volume = (+$('vol-in').value) / 100;
            var go = function() {
                if (offset > 0 && audio.duration && offset < audio.duration) {
                    audio.currentTime = offset;
                }
                audio.play();
                btn.hidden = true;
                eq.style.display = 'flex';
            };
            if (audio.readyState >= 1) { go(); }
            else { audio.addEventListener('loadedmetadata', go, {once: true}); }
        });
    };

    audio.addEventListener('timeupdate', function() {
        if (audio.duration) {
            bar.firstElementChild.style.width =
                (audio.currentTime / audio.duration * 100) + '%';
        }
    });
    audio.addEventListener('ended', function() {
        audioDone = true;
        eq.style.display = 'none';
        btn.hidden = false;
        btn.disabled = true;
        btn.textContent = L.en_p_audio_done;
    });
    $('vol-in').addEventListener('input', function() {
        audio.volume = (+this.value) / 100;
    });

    if (!C.audio) {
        btn.disabled = true;
        btn.textContent = L.en_p_audio_done;
        return card;
    }
    if (audioDone) {
        btn.disabled = true;
        btn.textContent = L.en_p_audio_done;
    } else if (!audio.paused && audio.src) {
        btn.hidden = true;                     // boshqa partdan qaytib keldi
        eq.style.display = 'flex';
    } else if (audioStart > 0) {
        // Sahifa yangilangan — real vaqtdan davom etadi (orqaga qaytarib bo'lmaydi).
        btn.textContent = L.en_p_audio_resume;
        btn.addEventListener('click', function() { play(now() - audioStart); });
    } else {
        btn.textContent = L.en_p_audio_play;
        btn.addEventListener('click', function() { play(0); });
    }
    return card;
}

/* ---------- topshirish ---------- */
function submitAsk() {
    var unans = 0, total = 0;
    parts.forEach(function(p) {
        realQs(p).forEach(function(q) {
            total++;
            if (answers[q.slot] === undefined || answers[q.slot] === '') { unans++; }
        });
    });
    $('m-t').textContent = L.en_p_submit_q;
    $('m-p').textContent = L.en_p_unans + ': ' + unans + ' / ' + total;
    $('m-cancel').textContent = L.en_p_cancel;
    $('m-ok').textContent = L.en_p_confirm;
    $('submit-modal').style.display = 'flex';
}
$('m-cancel').addEventListener('click', function() {
    $('submit-modal').style.display = 'none';
});
$('m-ok').addEventListener('click', function() {
    $('submit-modal').style.display = 'none';
    doSubmit(false);
});

function timeUp() {
    if (finished) { return; }
    doSubmit(true);
}

function doSubmit(timeup) {
    if (finished) { return; }
    finished = true;
    clearInterval(saveTimer);
    var fin = function() {
        post('topshir', {attempt: attemptid}, function() { doneScreen(timeup); });
    };
    // oldin qolgan javoblarni yuboramiz
    flush(fin);
}

function doneScreen(timeup) {
    try { $('audio').pause(); } catch (e) {}
    try {
        if (document.fullscreenElement) { document.exitFullscreen(); }
    } catch (e) {}
    document.body.innerHTML =
        '<div class="scr"><div class="scr-card" style="text-align:center">' +
        '<div class="done-ic">✓</div>' +
        '<h1>' + esc(L.en_p_done_t) + '</h1>' +
        '<p style="color:var(--mut);margin-top:8px">' +
        esc(timeup ? L.en_p_timeup : L.en_p_done) + '</p></div></div>';
}

/* ---------- nazorat (fullscreen + fokus) ---------- */
function reqFullscreen() {
    var d = document.documentElement;
    try {
        if (d.requestFullscreen) { d.requestFullscreen({navigationUI: 'hide'}); }
    } catch (e) {}
}
function guards() {
    $('fs-t').textContent = L.en_p_fs_t;
    $('fs-p').textContent = L.en_p_fs;
    $('fs-btn').textContent = L.en_p_fs_t;
    $('fs-btn').addEventListener('click', function() {
        reqFullscreen();
        $('fs-overlay').style.display = 'none';
    });
    document.addEventListener('fullscreenchange', function() {
        if (finished) { return; }
        if (!document.fullscreenElement) {
            $('fs-overlay').style.display = 'flex';
            post('log', {attempt: attemptid, turi: 'fsexit'}, function() {});
        } else {
            $('fs-overlay').style.display = 'none';
            post('log', {attempt: attemptid, turi: 'fsenter'}, function() {});
        }
    });
    document.addEventListener('visibilitychange', function() {
        if (finished) { return; }
        post('log', {attempt: attemptid,
            turi: document.hidden ? 'blur' : 'focus'}, function() {});
    });
    window.addEventListener('beforeunload', function() {
        // oxirgi o'zgarishlar yo'qolmasin
        var keys = Object.keys(dirty);
        if (!keys.length || finished) { return; }
        var fd = new FormData();
        fd.append('action', 'saqla');
        fd.append('cmid', BOOT.cmid);
        fd.append('sesskey', BOOT.sesskey);
        fd.append('attempt', attemptid);
        fd.append('javoblar', JSON.stringify(dirty));
        navigator.sendBeacon(BOOT.ajax, fd);
    });
}

startScreen();
})();
</script>
</body>
</html>
