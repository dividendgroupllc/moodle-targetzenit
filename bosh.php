<?php
// ISH STOLI — o'qituvchi portalining bosh sahifasi (TO'LIQ MAKET QOBIG'IDA).
//
// QAROR TARIXI (2026-11-18, uch bosqich): (1) alohida sahifa → menyuda ikkita
// dashboard chalg'itdi; (2) /my ichiga qo'shish → Moodle qobig'i baribir
// ko'rinib turdi; (3) YAKUNIY: o'qituvchi Moodle UIni UMUMAN ko'rmaydi —
// embedded layout + maket qobig'i (output\maket), /my dan o'qituvchi shu
// yerga yo'naltiriladi (hook_callbacks::before_http_headers). Moodle orqada:
// sessiya, ruxsat, gradebook, assign — hammasi o'zinikida ishlayveradi.

require(__DIR__ . '/../../config.php');

use local_targetzenit\output\ishstoli;
use local_targetzenit\output\maket;
use local_targetzenit\teacher;

require_login();
$context = context_system::instance();
$PAGE->set_context($context);

// SOF TUTOR (jadvalda o'z darsi yo'q) — bu portal emas, o'z ish joyiga.
// DIQQAT: teacher::has_any() unga true beradi (vakant darslar hisoboti unga
// yoziladi), shuning uchun bu tekshiruv has_any'dan OLDIN turadi (2026-12-11).
if (\local_targetzenit\tutorpanel::sof_tutormi((int) $USER->id)) {
    redirect(new moodle_url('/local/targetzenit/tutor.php'));
}

// IMTIHONLARGA MAS'UL (koordinator REJIMIda) — o'qituvchi ish stoli unga
// chizilmaydi: ish joyi — imtihonlar (2026-12-24). Ikki rolli xodim
// «o'qituvchi» rejimini tanlagan bo'lsa, bu sahifa unga ochiq qoladi.
if (maket::rejim() === 'koordinator') {
    redirect(new moodle_url('/local/targetzenit/imtihonlar.php'));
}

if (!teacher::has_any((int) $USER->id)) {
    // Dars o'tmaydiganga bu portal emas — Moodle dashboard'iga
    // (/my dagi hook roliga qarab o'zi taqsimlaydi).
    redirect(new moodle_url('/my/'));
}

$PAGE->set_url(new moodle_url('/local/targetzenit/bosh.php'));
$PAGE->set_pagelayout('embedded');
$PAGE->set_title(get_string('bosh_nav', 'local_targetzenit'));
$PAGE->requires->css('/local/targetzenit/styles.css');

maket::boshla('bosh');
echo ishstoli::render();
maket::tugat();
