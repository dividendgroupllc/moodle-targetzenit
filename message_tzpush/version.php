<?php
// Telefon bildirishnomasi (Web Push) — Moodle message output plagini.
// Manba: moodle-targetzenit repo'si, message_tzpush/. deploy.sh uni
// public/message/output/tzpush ga ko'chiradi (bitta repo, bitta CI).

defined('MOODLE_INTERNAL') || die();

$plugin->component = 'message_tzpush';
$plugin->version   = 2026120403;   // YYYYMMDDXX — har o'zgarishda oshiriladi
$plugin->requires  = 2026100500;   // Moodle 5.3
$plugin->maturity  = MATURITY_ALPHA;
$plugin->release   = '0.1.0';
