<?php
// PWA MANIFEST — «Bosh ekranga qo'shish» uchun ilova pasporti.
//
// LOGIN YO'Q (ataylab): brauzer manifestni sessiyasiz so'raydi. Ichida
// shaxsiy ma'lumot yo'q — faqat nom, ranglar va ikonkalar.
// NO_MOODLE_COOKIES: sessiya ochilmaydi, config faqat $CFG->wwwroot uchun.

define('NO_MOODLE_COOKIES', true);
// @codingStandardsIgnoreLine
require(__DIR__ . '/../../config.php');

header('Content-Type: application/manifest+json; charset=utf-8');
// Manifest kam o'zgaradi — bir kunlik kesh yetarli (versiya o'zgarsa ham
// nom/ikonka odatda o'sha; kerak bo'lsa ?v= bilan yangilanadi).
header('Cache-Control: public, max-age=86400');

$p = $CFG->wwwroot . '/local/targetzenit';

echo json_encode([
    'name' => 'Target International School',
    'short_name' => 'Target IS',
    // `id` doimiy qoladi — keyin start_url o'zgarsa ham brauzer buni
    // o'sha ilova deb biladi.
    'id' => '/local/targetzenit/kirish.php',
    'start_url' => $p . '/kirish.php',
    'scope' => $CFG->wwwroot . '/',
    'display' => 'standalone',
    'orientation' => 'portrait',
    'background_color' => '#f3f5f4',
    'theme_color' => '#002048',
    'icons' => [
        ['src' => $p . '/pix/pwa/icon-192.png?v=2', 'sizes' => '192x192',
         'type' => 'image/png', 'purpose' => 'any'],
        ['src' => $p . '/pix/pwa/icon-512.png?v=2', 'sizes' => '512x512',
         'type' => 'image/png', 'purpose' => 'any'],
        ['src' => $p . '/pix/pwa/icon-maskable-512.png?v=2', 'sizes' => '512x512',
         'type' => 'image/png', 'purpose' => 'maskable'],
    ],
], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
