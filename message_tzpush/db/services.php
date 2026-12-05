<?php
// Ilova (moodleapp, /app/) shu funksiyalarni o'z tokeni bilan chaqiradi —
// shuning uchun MOODLE_OFFICIAL_MOBILE_SERVICE ga qo'shiladi.

defined('MOODLE_INTERNAL') || die();

$functions = [
    'message_tzpush_get_config' => [
        'classname'   => 'message_tzpush\\external\\get_config',
        'methodname'  => 'execute',
        'description' => 'Web Push uchun VAPID public kaliti',
        'type'        => 'read',
        'ajax'        => true,
        'services'    => [MOODLE_OFFICIAL_MOBILE_SERVICE],
    ],
    'message_tzpush_subscribe' => [
        'classname'   => 'message_tzpush\\external\\subscribe',
        'methodname'  => 'execute',
        'description' => 'Joriy foydalanuvchi uchun Web Push obunasini saqlaydi',
        'type'        => 'write',
        'ajax'        => true,
        'services'    => [MOODLE_OFFICIAL_MOBILE_SERVICE],
    ],
    'message_tzpush_unsubscribe' => [
        'classname'   => 'message_tzpush\\external\\unsubscribe',
        'methodname'  => 'execute',
        'description' => 'Joriy foydalanuvchining Web Push obunasini o\'chiradi',
        'type'        => 'write',
        'ajax'        => true,
        'services'    => [MOODLE_OFFICIAL_MOBILE_SERVICE],
    ],
];
