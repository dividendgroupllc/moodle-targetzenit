<?php
// Obunalar va o'rnatish testi (Moodle CLI):
//   sudo -u moodle php /var/www/moodle/public/message/output/tzpush/tests/cli/subscriptions_test.php
// Ikki vaqtinchalik foydalanuvchi yaratadi va oxirida o'chiradi.

if (PHP_SAPI !== 'cli') {   // veb orqali ochilmasin
    http_response_code(404);
    exit;
}
define('CLI_SCRIPT', true);
require __DIR__ . '/../../../../../config.php';   // public/config.php
require_once($CFG->dirroot . '/user/lib.php');

use message_tzpush\subscriptions;

function ok(bool $cond, string $name, string $detail = ''): void {
    if (!$cond) {
        fwrite(STDERR, "FAIL $name $detail\n");
        exit(1);
    }
    echo "OK $name\n";
}

$mk = function (string $u) {
    return user_create_user((object) ['username' => $u, 'password' => 'Tz-test-' . random_string(12) . '!1',
        'firstname' => 'Tz', 'lastname' => 'Test', 'email' => "$u@example.invalid",
        'auth' => 'manual', 'confirmed' => 1, 'mnethostid' => $GLOBALS['CFG']->mnet_localhost_id], false, false);
};
$u1 = $u2 = null;
$e1 = 'https://fcm.googleapis.com/fcm/send/test-' . random_string(20);

try {
    $u1 = $mk('tzpushtest1_' . time());
    $u2 = $mk('tzpushtest2_' . time());
    // 1. Saqlash va ro'yxat.
    subscriptions::save($u1, $e1, 'P1', 'A1', 'UA');
    $l = subscriptions::for_user($u1);
    ok(count($l) === 1 && reset($l)->endpoint === $e1, 'test_save_and_list');

    // 2. Shu endpoint qayta — yangilanadi, ko'paymaydi.
    subscriptions::save($u1, $e1, 'P2', 'A2', 'UA');
    $l = subscriptions::for_user($u1);
    ok(count($l) === 1 && reset($l)->p256dh === 'P2', 'test_save_same_endpoint_updates');

    // 3. Bitta telefon, ikki akkaunt — endpoint oxirgi userga o'tadi (Review Focus 2).
    subscriptions::save($u2, $e1, 'P3', 'A3', 'UA');
    ok(count(subscriptions::for_user($u1)) === 0 && count(subscriptions::for_user($u2)) === 1,
        'test_subscribe_reassigns_endpoint');

    // 4. 6 marta xato — o'chiriladi.
    $l = subscriptions::for_user($u2);
    $id = reset($l)->id;
    for ($i = 0; $i < 6; $i++) {
        subscriptions::mark_failure($id);
    }
    ok(!$DB->record_exists('message_tzpush_subs', ['id' => $id]), 'test_mark_failure_deletes_after_5');

    // 5. VAPID kalitlari o'rnatishda yaratilgan.
    $pub = \message_tzpush\webpush::b64u_decode((string) get_config('message_tzpush', 'vapidpublic'));
    ok(strlen($pub) === 65 && $pub[0] === "\x04" && str_contains((string) get_config('message_tzpush', 'vapidprivate'),
        'PRIVATE KEY'), 'test_vapid_keys_installed');

    // 6. Mavjud sozlamalarga ham yoqiladi; 'none' ga tegilmaydi (Review Focus 1).
    set_user_preference('message_provider_moodle_instantmessage_enabled', 'popup', $u1);
    set_user_preference('message_provider_moodle_instantmessage_enabled', 'none', $u2);
    subscriptions::enable_for_existing_prefs();
    $def = (string) get_config('message', 'message_provider_moodle_instantmessage_enabled');
    $p1 = $DB->get_field('user_preferences', 'value', ['userid' => $u1, 'name' => 'message_provider_moodle_instantmessage_enabled']);
    $p2 = $DB->get_field('user_preferences', 'value', ['userid' => $u2, 'name' => 'message_provider_moodle_instantmessage_enabled']);
    ok(in_array('tzpush', explode(',', $def)) && $p1 === 'popup,tzpush' && $p2 === 'none',
        'test_install_enables_existing_user_prefs', "def=$def p1=$p1 p2=$p2");
    // Ikkinchi chaqiruv takrorlamaydi.
    subscriptions::enable_for_existing_prefs();
    $p1 = $DB->get_field('user_preferences', 'value', ['userid' => $u1, 'name' => 'message_provider_moodle_instantmessage_enabled']);
    ok($p1 === 'popup,tzpush', 'test_enable_idempotent', $p1);
} catch (\Throwable $e) {
    fwrite(STDERR, 'FAIL exception ' . get_class($e) . ': ' . $e->getMessage()
        . (isset($e->debuginfo) ? ' | ' . $e->debuginfo : '') . "\n");
    $failed = true;
} finally {
    // Tozalash asl xatoni yashirmasin.
    try {
        if ($DB->get_manager()->table_exists('message_tzpush_subs')) {
            $DB->delete_records('message_tzpush_subs', ['endpoint' => $e1]);
        }
        foreach (array_filter([$u1, $u2]) as $uid) {
            delete_user($DB->get_record('user', ['id' => $uid]));
        }
    } catch (\Throwable $c) {
        fwrite(STDERR, 'WARN cleanup: ' . $c->getMessage() . "\n");
    }
}
exit(empty($failed) ? 0 : 1);
