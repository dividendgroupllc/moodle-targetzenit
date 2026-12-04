<?php
// O'rnatish: processor ro'yxatga, VAPID kalitlari, hamma uchun yoqish.

defined('MOODLE_INTERNAL') || die();

function xmldb_message_tzpush_install() {
    global $DB;

    $DB->insert_record('message_processors', (object) ['name' => 'tzpush']);

    $keys = \message_tzpush\webpush::generate_vapid_keys();
    set_config('vapidpublic', $keys['public'], 'message_tzpush');
    set_config('vapidprivate', $keys['private'], 'message_tzpush');

    // "Hamma uchun": default'ga ham, sozlamasini o'zgartirganlarga ham.
    \message_tzpush\subscriptions::enable_for_existing_prefs();
    return true;
}
