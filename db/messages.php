<?php
// Bildirishnoma manbalari.
//
// Fidbek yozilganda o'qituvchi Moodle'ning STANDART bildirishnoma tizimi
// orqali xabar oladi — pochta, mobil ilova va qo'ng'iroqcha. Yangi kanal
// yozilmaydi: tamoyil bo'yicha avval Moodle'ning o'z vositasi.

// DIQQAT — KONSTANTALAR: `MESSAGE_DEFAULT_LOGGEDIN` va
// `MESSAGE_DEFAULT_LOGGEDOFF` Moodle 3.6 dan beri OLIB TASHLANGAN
// (lib/upgrade.txt 716-qator). Ularni ishlatish BUTUN saytning
// yangilanishini to'xtatadi: "Undefined constant" ->
// `message_update_providers()` yiqiladi va hech bir plagin yangilanmaydi
// (2026-11-06 da ikki deploy shu sababdan yiqildi). To'g'ri konstanta —
// `MESSAGE_DEFAULT_ENABLED`, yadro plaginlari ham shuni ishlatadi.

defined('MOODLE_INTERNAL') || die();

$messageproviders = [
    'feedback' => [
        'capability' => 'local/targetzenit:teach',
    ],
    // MUROJAAT JAVOBI — o'quvchining akkauntiga boradi (ota-ona bolasining
    // logini bilan kiradi; Moodle'da ota-ona akkaunti yo'q). `capability`
    // ATAYLAB YO'Q: o'quvchida hech qanday maxsus ruxsat bo'lmaydi, shart
    // qo'yilsa bildirishnoma hech kimga yetmasdi.
    // O'QUVCHI SHARHI — o'qituvchi yozgan izoh o'quvchining akkauntiga
    // boradi (ota-ona bolasining logini bilan kiradi). `capability` ATAYLAB
    // YO'Q: o'quvchida hech qanday maxsus ruxsat bo'lmaydi, shart qo'yilsa
    // bildirishnoma hech kimga yetmasdi (murojaat bilan bir xil sabab).
    'sharh' => [
        'defaults' => [
            'popup' => MESSAGE_PERMITTED + MESSAGE_DEFAULT_ENABLED,
            'email' => MESSAGE_PERMITTED + MESSAGE_DEFAULT_ENABLED,
        ],
    ],
    'murojaat' => [
        'defaults' => [
            'popup' => MESSAGE_PERMITTED + MESSAGE_DEFAULT_ENABLED,
            'email' => MESSAGE_PERMITTED + MESSAGE_DEFAULT_ENABLED,
        ],
    ],
    // E'LON — guruh/maktab e'loni o'quvchining akkauntiga (ota-ona farzand
    // logini bilan kiradi). `capability` ATAYLAB YO'Q (sharh/murojaat bilan
    // bir xil sabab: o'quvchida maxsus ruxsat yo'q).
    // TURNIKET — kirdi-chiqdi xabari egasining O'Z akkauntiga (xodim yoki
    // o'quvchi; ota-ona bolasining logini bilan kiradi). `capability` ATAYLAB
    // YO'Q — sharh/murojaat bilan bir xil sabab. Pochta ATAYLAB O'CHIQ:
    // har o'tishda xat yuborish pochta qutisini bosib tashlaydi, qo'ng'iroqcha
    // va mobil push yetarli (xohlagan foydalanuvchi o'zi yoqib oladi).
    'turniket' => [
        'defaults' => [
            'popup' => MESSAGE_PERMITTED + MESSAGE_DEFAULT_ENABLED,
            'email' => MESSAGE_PERMITTED,
        ],
    ],
    'elon' => [
        'defaults' => [
            'popup' => MESSAGE_PERMITTED + MESSAGE_DEFAULT_ENABLED,
            'email' => MESSAGE_PERMITTED + MESSAGE_DEFAULT_ENABLED,
        ],
    ],

    // --- HODISA BILDIRISHNOMALARI (2026-12-08, classes/bildirishnoma.php) ---
    // Telefon (tzpush) va qo'ng'iroqcha (popup) — yoqiq; email — o'chiq:
    // baho kabi hodisalar kuniga ko'p bo'ladi, pochta to'lib ketmasin.
    'baho' => [   // o'quvchiga (ota-ona shu akkaunt bilan kiradi) baho qo'yildi/o'zgardi
        'defaults' => [
            'popup' => MESSAGE_PERMITTED + MESSAGE_DEFAULT_ENABLED,
            'tzpush' => MESSAGE_PERMITTED + MESSAGE_DEFAULT_ENABLED,
            'email' => MESSAGE_PERMITTED,
        ],
    ],
    'imtihon' => [   // koordinatorga: imtihon natijalari kiritildi / yopildi
        'capability' => 'local/targetzenit:manageexams',
        'defaults' => [
            'popup' => MESSAGE_PERMITTED + MESSAGE_DEFAULT_ENABLED,
            'tzpush' => MESSAGE_PERMITTED + MESSAGE_DEFAULT_ENABLED,
            'email' => MESSAGE_PERMITTED,
        ],
    ],
    'tahlil' => [   // direktor va o'qituvchiga: AI dars tahlili tayyor
        'defaults' => [
            'popup' => MESSAGE_PERMITTED + MESSAGE_DEFAULT_ENABLED,
            'tzpush' => MESSAGE_PERMITTED + MESSAGE_DEFAULT_ENABLED,
            'email' => MESSAGE_PERMITTED,
        ],
    ],
    'murojaat_yangi' => [   // rahbariyatga: yangi ota-ona murojaati
        'defaults' => [
            'popup' => MESSAGE_PERMITTED + MESSAGE_DEFAULT_ENABLED,
            'tzpush' => MESSAGE_PERMITTED + MESSAGE_DEFAULT_ENABLED,
            'email' => MESSAGE_PERMITTED,
        ],
    ],
    'ish' => [   // ichki CRM topshirig'i (ishlarim): yangi ish, holat, muddat.
        // `capability` ATAYLAB YO'Q: ijrochi O'QUVCHI ham bo'ladi (sharh/
        // murojaat bilan bir xil sabab) — shart qo'yilsa unga yetmasdi.
        'defaults' => [
            'popup' => MESSAGE_PERMITTED + MESSAGE_DEFAULT_ENABLED,
            'tzpush' => MESSAGE_PERMITTED + MESSAGE_DEFAULT_ENABLED,
            'email' => MESSAGE_PERMITTED,
        ],
    ],
    'turniket_xodim' => [   // zam direktorga: xodim kirdi/chiqdi
        'defaults' => [
            'popup' => MESSAGE_PERMITTED + MESSAGE_DEFAULT_ENABLED,
            'tzpush' => MESSAGE_PERMITTED + MESSAGE_DEFAULT_ENABLED,
            'email' => MESSAGE_PERMITTED,
        ],
    ],
    'detention' => [   // o'quvchi va ota-onaga: kechki «Detention»ga qoldirildi.
        // `capability` ATAYLAB YO'Q: oluvchi o'quvchi yoki ota-ona (ularda
        // hech qanday maxsus ruxsat yo'q — sharh/murojaat bilan bir xil sabab).
        // Email YOQIQ (baho/turniketdan farqi): detention kunning rejasini
        // o'zgartiradi, ota-ona uni o'tkazib yuborishi mumkin emas.
        'defaults' => [
            'popup' => MESSAGE_PERMITTED + MESSAGE_DEFAULT_ENABLED,
            'tzpush' => MESSAGE_PERMITTED + MESSAGE_DEFAULT_ENABLED,
            'email' => MESSAGE_PERMITTED + MESSAGE_DEFAULT_ENABLED,
        ],
    ],
    'audio' => [   // o'qituvchiga: dars yozuvi to'xtab qolgan (server qo'riqchisi)
        // tzpush SHART: o'qituvchi aynan shu paytda brauzerni kichraytirib
        // qo'ygan bo'ladi — xabar telefonga borishi kerak.
        'defaults' => [
            'popup' => MESSAGE_PERMITTED + MESSAGE_DEFAULT_ENABLED,
            'tzpush' => MESSAGE_PERMITTED + MESSAGE_DEFAULT_ENABLED,
            'email' => MESSAGE_PERMITTED,
        ],
    ],
];
