<?php
// Sozlamalar sahifasi: faqat sinov sahifasiga havola (sozlanadigan narsa yo'q —
// VAPID kalitlari o'rnatishda avtomatik yaratiladi).

defined('MOODLE_INTERNAL') || die();

if ($ADMIN->fulltree) {
    $settings->add(new admin_setting_heading('message_tzpush/testlink', '',
        html_writer::link(new moodle_url('/message/output/tzpush/test.php'),
            get_string('testpage', 'message_tzpush'))));
}
