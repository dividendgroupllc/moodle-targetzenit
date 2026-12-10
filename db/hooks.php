<?php
// Ilgaklar (hooks) ro'yxati.

defined('MOODLE_INTERNAL') || die();

$callbacks = [
    [
        // Yuqoridagi asosiy menyuga "Dars jadvali" havolasini qo'shadi —
        // har sahifada ko'rinib turadi, boshqaruv panelidan ham bir bosishda.
        'hook' => core\hook\navigation\primary_extend::class,
        'callback' => 'local_targetzenit\hook_callbacks::primary_extend',
    ],
    [
        // Avatar menyusiga (yuqori o'ngda) "Mening oyligim" — odam shaxsiy
        // narsani aynan shu ro'yxatdan qidiradi. Faqat oylik ma'lumoti bor
        // xodimga ko'rinadi.
        'hook' => core_user\hook\extend_user_menu::class,
        'callback' => 'local_targetzenit\hook_callbacks::extend_user_menu',
    ],
    [
        // Avatar menyusiga "Kirdi-chiqdilarim" — HAMMAGA (xodim ham,
        // o'quvchi ham o'z turniket tarixini shu yerdan topadi).
        'hook' => core_user\hook\extend_user_menu::class,
        'callback' => 'local_targetzenit\hook_callbacks::extend_user_menu_kc',
    ],
    [
        // O'qituvchi /my ga tushsa → portal bosh sahifasiga (bosh.php).
        // Yakuniy model: o'qituvchi faqat maket qobig'ini ko'radi.
        'hook' => core\hook\output\before_http_headers::class,
        'callback' => 'local_targetzenit\hook_callbacks::before_http_headers',
    ],
    [
        // PWA: manifest + iOS meta + js/pwa.js har sahifa <head>'ida —
        // «Bosh ekranga qo'shish» va push obunasi (PWA_ARXITEKTURA.md).
        'hook' => core\hook\output\before_standard_head_html_generation::class,
        'callback' => 'local_targetzenit\hook_callbacks::head_pwa',
    ],
];
