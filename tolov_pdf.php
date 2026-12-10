<?php
// TO'LOV HISOBOTI PDF'INI YUKLAB OLISH.
//
// Fayl — Frappe'da wkhtmltopdf bilan chizilgan RASMIY hujjatning o'zi
// (push_tolov saqlagan), bu sahifa faqat ruxsatni tekshirib uzatadi.
//
// MAXFIYLIK: moliyaviy ma'lumot — faqat o'quvchining O'ZI (= ota-ona,
// farzand akkaunti bilan) va rahbariyat (`viewteachers`). O'qituvchiga
// ATAYLAB ochilmagan: to'lov o'qituvchining ishi emas.

require(__DIR__ . '/../../config.php');

require_login();

$userid = optional_param('userid', (int) $USER->id, PARAM_INT);
if ($userid !== (int) $USER->id
        && !\local_targetzenit\ota::ruxsat((int) $USER->id, $userid)) {
    require_capability('local/targetzenit:viewteachers', context_system::instance());
}

$fayl = \local_targetzenit\tolov::pdf_fayl($userid);
if (!$fayl) {
    throw new moodle_exception('filenotfound', 'error');
}

// Fayl nomi odam o'qiydigan bo'lsin: «Tolov_hisobot_EDU-STU-...pdf».
$idnumber = (string) ($DB->get_field('user', 'idnumber', ['id' => $userid]) ?: $userid);
$nom = 'Tolov_hisobot_' . clean_filename($idnumber) . '_' . date('d-m-Y') . '.pdf';

send_stored_file($fayl, 0, 0, true, ['filename' => $nom]);
