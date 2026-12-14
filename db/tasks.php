<?php
// Rejali vazifalar.

defined('MOODLE_INTERNAL') || die();

$tasks = [
    [
        // Har kuni 03:30 — muddati o'tgan audiolarni o'chirish
        'classname' => 'local_targetzenit\task\cleanup_audio',
        'blocking' => 0,
        'minute' => '30',
        'hour' => '3',
        'day' => '*',
        'month' => '*',
        'dayofweek' => '*',
    ],
    [
        // Har 10 daqiqada — tashlab ketilgan dars yozuvlarini yakunlash.
        // Kunlik `cleanup_audio` ni kutib turmaydi: yozuv tez fayl bo'lishi
        // kerak, aks holda AI tahlili ham kechgacha kutib qolardi.
        'classname' => 'local_targetzenit\\task\\finalize_audio',
        'blocking' => 0,
        'minute' => '*/10',
        'hour' => '*',
        'day' => '*',
        'month' => '*',
        'dayofweek' => '*',
    ],
    [
        // HAR DAQIQADA — yozuv oynasi muzlab bo'lak kelmay qolsa o'qituvchiga
        // push. Tez bo'lishi SHART: maqsad darsni yo'qotmasdan oynani
        // qaytartirish (dars 497 saboqi). Yengil: faqat `recording` yozuvlar.
        'classname' => 'local_targetzenit\\task\\warn_stalled',
        'blocking' => 0,
        'minute' => '*',
        'hour' => '*',
        'day' => '*',
        'month' => '*',
        'dayofweek' => '*',
    ],
    [
        // Har 15 daqiqada — yozib olingan darslarni AI bilan tahlil qilish
        'classname' => 'local_targetzenit\task\analyse_audio',
        'blocking' => 0,
        'minute' => '*/15',
        'hour' => '*',
        'day' => '*',
        'month' => '*',
        'dayofweek' => '*',
    ],
    [
        // Har kuni 04:00 — o'qituvchilar ro'yxati va dars rejasi (slot)
        'classname' => 'local_targetzenit\\task\\slot_build',
        'blocking' => 0,
        'minute' => '0',
        'hour' => '4',
        'day' => '*',
        'month' => '*',
        'dayofweek' => '*',
    ],
    [
        // Har 15 daqiqada — oxirgi hafta faktini yangilash
        'classname' => 'local_targetzenit\\task\\fact_refresh',
        'blocking' => 0,
        'minute' => '*/15',
        'hour' => '*',
        'day' => '*',
        'month' => '*',
        'dayofweek' => '*',
    ],
    [
        // Har 30 daqiqada (06:00-20:00) — davriy majburiyatlar: ochish,
        // avto-tekshirib yopish, 1 soat qolganda eslatma, kechikdi pushlari.
        'classname' => 'local_targetzenit\\task\\majburiyat_cron',
        'blocking' => 0,
        'minute' => '*/30',
        'hour' => '6-20',
        'day' => '*',
        'month' => '*',
        'dayofweek' => '*',
    ],
    [
        // Har kuni 08:10 — xavotir ishlari eskalatsiyasi: muddat o'tgan ish
        // zavuchga, yana SLA o'tsa direktorga (bir martadan).
        'classname' => 'local_targetzenit\\task\\xavotir_cron',
        'blocking' => 0,
        'minute' => '10',
        'hour' => '8',
        'day' => '*',
        'month' => '*',
        'dayofweek' => '*',
    ],
    [
        // Har kuni 08:00 (server vaqti) — ichki CRM ish eslatmalari:
        // kechikdi/o'qilmadi bir martalik pushlar + kunlik jamlama.
        'classname' => 'local_targetzenit\\task\\ish_digest',
        'blocking' => 0,
        'minute' => '0',
        'hour' => '8',
        'day' => '*',
        'month' => '*',
        'dayofweek' => '*',
    ],
    [
        // Har kuni 04:30 — butun o'quv yili faktini qayta hisoblash.
        // slot_build'dan KEYIN: fakt slotlarga tayanadi.
        'classname' => 'local_targetzenit\\task\\fact_rebuild',
        'blocking' => 0,
        'minute' => '30',
        'hour' => '4',
        'day' => '*',
        'month' => '*',
        'dayofweek' => '*',
    ],
];
