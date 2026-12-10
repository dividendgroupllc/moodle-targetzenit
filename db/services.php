<?php
// Frappe uchun maxsus web service funksiyalari.
//
// DIQQAT: bu yerda `services` ro'yxati ataylab bo'sh — funksiya avtomatik
// biror servisga qo'shilmaydi. Mavjud "Frappe Sync" servisi qo'lda yaratilgan,
// unga bu funksiya ham qo'lda qo'shiladi (Server -> Web services ->
// External services -> Frappe Sync -> Functions).

defined('MOODLE_INTERNAL') || die();

$functions = [
    'local_targetzenit_push_timetable' => [
        'classname'   => 'local_targetzenit\external\push_timetable',
        'methodname'  => 'execute',
        'description' => "Frappe'dan dars jadvali va o'quv kalendarini qabul qiladi",
        'type'        => 'write',
        'capabilities' => 'local/targetzenit:push',
        'ajax'        => false,
    ],
    'local_targetzenit_push_payroll' => [
        'classname'   => 'local_targetzenit\\external\\push_payroll',
        'methodname'  => 'execute',
        'description' => "Frappe'dan oylik tabel ma'lumotini qabul qiladi",
        'type'        => 'write',
        'capabilities' => 'local/targetzenit:push',
        'ajax'        => false,
    ],
    'local_targetzenit_push_settlement' => [
        'classname'   => 'local_targetzenit\\external\\push_settlement',
        'methodname'  => 'execute',
        'description' => "Frappe'dan xodim bilan hisob-kitobni (oy kesimida) qabul qiladi",
        'type'        => 'write',
        'capabilities' => 'local/targetzenit:push',
        'ajax'        => false,
    ],
    'local_targetzenit_push_norms' => [
        'classname'   => 'local_targetzenit\\external\\push_norms',
        'methodname'  => 'execute',
        'description' => "Frappe'dan baholash normalarini qabul qiladi",
        'type'        => 'write',
        'capabilities' => 'local/targetzenit:push',
        'ajax'        => false,
    ],
    // O'quv reja (KTP) push'i YO'Q (2026-12-08 da o'chirilgan): rejani endi
    // o'qituvchining o'zi reja.php da kiritadi — Frappe reja yubormaydi
    // (KTP_OQITUVCHI_ARXITEKTURA.md).
    // Turniket kirdi-chiqdi — Frappe webhook'idan real vaqtda keladi,
    // egasiga standart bildirishnoma ketadi (classes/turniket.php).
    // Yo'qlama sabab qaydlari (Davomat Sabab) — kun bo'yicha to'liq almashtirish.
    'local_targetzenit_push_sabab' => [
        'classname'   => 'local_targetzenit\\external\\push_sabab',
        'methodname'  => 'execute',
        'description' => "Frappe'dan yo'qlama sabab qaydlarini (kun bo'yicha) qabul qiladi",
        'type'        => 'write',
        'capabilities' => 'local/targetzenit:push',
        'ajax'        => false,
    ],
    'local_targetzenit_push_checkin' => [
        'classname'   => 'local_targetzenit\\external\\push_checkin',
        'methodname'  => 'execute',
        'description' => "Frappe'dan turniket kirdi-chiqdi hodisalarini qabul qiladi va egasiga bildirishnoma yuboradi",
        'type'        => 'write',
        'capabilities' => 'local/targetzenit:push',
        'ajax'        => false,
    ],
    // Lavozimdan tizim rollari: Frappe Employee.designation bo'yicha
    // tzdirektor/tzceo/tzpsixolog beriladi/olinadi (classes/rollar.php).
    'local_targetzenit_push_roles' => [
        'classname'   => 'local_targetzenit\\external\\push_roles',
        'methodname'  => 'execute',
        'description' => "Frappe lavozimiga qarab Moodle tizim rollarini beradi/oladi",
        'type'        => 'write',
        'capabilities' => 'local/targetzenit:push',
        'ajax'        => false,
    ],
    'local_targetzenit_push_murojaat' => [
        'classname'   => 'local_targetzenit\\external\\push_murojaat',
        'methodname'  => 'execute',
        'description' => "Frappe'dan ota-ona murojaatlarini (shikoyat/taklif) qabul qiladi",
        'type'        => 'write',
        'capabilities' => 'local/targetzenit:push',
        'ajax'        => false,
    ],
    // Moodle -> Frappe: rahbar qarorlarini Frappe SO'RAB OLADI (investor
    // paneli, sotuv nazorati va qarzdorlik panelida ko'rsatish uchun).
    'local_targetzenit_get_murojaat' => [
        'classname'   => 'local_targetzenit\\external\\get_murojaat',
        'methodname'  => 'execute',
        'description' => "Murojaat holati va rahbar qarorlarini Frappega beradi",
        'type'        => 'read',
        'capabilities' => 'local/targetzenit:push',
        'ajax'        => false,
    ],
    // Frappe -> Moodle: o'quvchi to'lov hisoboti (tayyor HTML + rasmiy PDF) —
    // ota-ona portalning «To'lovlar» bo'limida ko'radi va PDF yuklab oladi.
    'local_targetzenit_push_tolov' => [
        'classname'   => 'local_targetzenit\\external\\push_tolov',
        'methodname'  => 'execute',
        'description' => "Frappe'dan o'quvchi to'lov hisobotlarini qabul qiladi",
        'type'        => 'write',
        'capabilities' => 'local/targetzenit:push',
        'ajax'        => false,
    ],
    // Frappe -> Moodle: ota-ona ↔ farzand bog'lanishlari (Guardian).
    'local_targetzenit_push_ota' => [
        'classname'   => 'local_targetzenit\\external\\push_ota',
        'methodname'  => 'execute',
        'description' => "Frappe'dan ota-ona/farzand bog'lanishlarini qabul qiladi",
        'type'        => 'write',
        'capabilities' => 'local/targetzenit:push',
        'ajax'        => false,
    ],
];
