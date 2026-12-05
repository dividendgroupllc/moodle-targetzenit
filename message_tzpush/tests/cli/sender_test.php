<?php
// Yuborish testi (Moodle CLI, tarmoqqa chiqmaydi — soxta transport):
//   sudo -u moodle php /var/www/moodle/public/message/output/tzpush/tests/cli/sender_test.php

if (PHP_SAPI !== 'cli') {   // veb orqali ochilmasin
    http_response_code(404);
    exit;
}
define('CLI_SCRIPT', true);
require __DIR__ . '/../../../../../config.php';   // public/config.php
require_once($CFG->dirroot . '/user/lib.php');
require_once($CFG->dirroot . '/message/output/tzpush/message_output_tzpush.php');

use message_tzpush\sender;
use message_tzpush\subscriptions;
use message_tzpush\webpush;

function ok(bool $cond, string $name, string $detail = ''): void {
    if (!$cond) {
        throw new \Exception("FAIL $name $detail");
    }
    echo "OK $name\n";
}

/** Haqiqiy brauzer obunasiga o'xshash kalitlar (shifrlash ishlashi uchun). */
function fake_keys(): array {
    $k = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
    $ec = openssl_pkey_get_details($k)['ec'];
    $pub = "\x04" . str_pad($ec['x'], 32, "\x00", STR_PAD_LEFT) . str_pad($ec['y'], 32, "\x00", STR_PAD_LEFT);
    return [webpush::b64u_encode($pub), webpush::b64u_encode(random_bytes(16))];
}

$uid = null;
$endpoints = [];
$failed = false;
try {
    $uid = user_create_user((object) ['username' => 'tzpushsend_' . time(), 'password' => 'Tz-test-' . random_string(12) . '!1',
        'firstname' => 'Tz', 'lastname' => 'Send', 'email' => 'tzpushsend@example.invalid', 'auth' => 'manual',
        'confirmed' => 1, 'mnethostid' => $CFG->mnet_localhost_id], false, false);

    // --- payload ----------------------------------------------------------------
    $ev = (object) ['subject' => 'Yangi baho', 'smallmessage' => '',
        'fullmessage' => '', 'fullmessagehtml' => '<p>' . str_repeat('Algebra <b>5</b> ', 700) . '</p>',
        'contexturl' => 'https://lms.target.erpcontrol.uz/mod/assign/view.php?id=3',
        'component' => 'mod_assign', 'name' => 'assign_notification'];
    $json = sender::build_payload($ev);
    $p = json_decode($json, true);
    ok(strlen($json) <= 3000 && core_text::strlen($p['body']) <= 200 && !str_contains($p['body'], '<')
        && $p['title'] === 'Yangi baho' && $p['tag'] === 'mod_assign_assign_notification'
        && $p['url'] === $ev->contexturl, 'test_payload_truncated', $json);

    $ev2 = clone $ev;
    $ev2->smallmessage = 'Algebra: 5';
    $ev2->contexturl = '';
    $p2 = json_decode(sender::build_payload($ev2), true);
    ok($p2['body'] === 'Algebra: 5' && $p2['url'] === '/app/', 'test_payload_prefers_smallmessage');

    // --- 410 -> obuna o'chiriladi -------------------------------------------------
    [$pk, $au] = fake_keys();
    $endpoints[] = $e1 = 'https://fcm.googleapis.com/fcm/send/t410-' . random_string(12);
    subscriptions::save($uid, $e1, $pk, $au, 'UA');
    $seen = [];
    $r = sender::send_to_user($uid, '{"title":"x"}', function ($endpoint, $headers, $body) use (&$seen) {
        $seen[] = $headers;
        return 410;
    });
    ok($r === ['sent' => 0, 'removed' => 1, 'failed' => 0] && subscriptions::for_user($uid) === [],
        'test_410_removes_subscription', json_encode($r));
    $h = $seen[0];
    ok(($h['Content-Encoding'] ?? '') === 'aes128gcm' && ($h['TTL'] ?? '') === '86400'
        && ($h['Urgency'] ?? '') === 'normal' && str_starts_with($h['Authorization'] ?? '', 'vapid t='),
        'test_push_headers', json_encode($h));

    // --- bittasi yiqilsa ham qolganiga yuboriladi (Review Focus 5) ---------------
    [$pk1, $au1] = fake_keys();
    [$pk2, $au2] = fake_keys();
    $endpoints[] = $ea = 'https://fcm.googleapis.com/fcm/send/ta-' . random_string(12);
    $endpoints[] = $eb = 'https://fcm.googleapis.com/fcm/send/tb-' . random_string(12);
    $ida = subscriptions::save($uid, $ea, $pk1, $au1, 'UA');
    $idb = subscriptions::save($uid, $eb, $pk2, $au2, 'UA');
    $r = sender::send_to_user($uid, '{"title":"x"}', fn($endpoint) => $endpoint === $ea ? 0 : 201);
    ok($r === ['sent' => 1, 'removed' => 0, 'failed' => 1]
        && (int) $DB->get_field('message_tzpush_subs', 'failcount', ['id' => $ida]) === 1
        && (int) $DB->get_field('message_tzpush_subs', 'lastsuccess', ['id' => $idb]) > 0,
        'test_send_continues_after_failure', json_encode($r));

    // --- send_message navbatga qo'yadi, obunasizga qo'ymaydi ---------------------
    $count = fn() => $DB->count_records('task_adhoc', ['classname' => '\\message_tzpush\\task\\send_push']);
    $before = $count();
    $out = new message_output_tzpush();
    $ev3 = clone $ev2;
    $ev3->userto = $DB->get_record('user', ['id' => $uid]);
    ok($out->send_message($ev3) === true && $count() === $before + 1, 'test_send_message_queues_task');
    $DB->delete_records('message_tzpush_subs', ['userid' => $uid]);
    $out->send_message($ev3);
    ok($count() === $before + 1, 'test_send_message_skips_unsubscribed');
} catch (\Throwable $e) {
    fwrite(STDERR, ($e->getMessage() ?: get_class($e)) . (isset($e->debuginfo) ? ' | ' . $e->debuginfo : '') . "\n");
    $failed = true;
} finally {
    try {
        if ($uid) {
            $DB->delete_records('message_tzpush_subs', ['userid' => $uid]);
            $DB->delete_records_select('task_adhoc', "classname = ? AND " . $DB->sql_like('customdata', '?'),
                ['\\message_tzpush\\task\\send_push', '%"userid":' . $uid . '%']);
            delete_user($DB->get_record('user', ['id' => $uid]));
        }
    } catch (\Throwable $c) {
        fwrite(STDERR, 'WARN cleanup: ' . $c->getMessage() . "\n");
    }
}
exit($failed ? 1 : 0);
