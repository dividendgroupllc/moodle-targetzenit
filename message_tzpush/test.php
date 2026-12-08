<?php
// Admin sinov sahifasi: o'zingizga sinov bildirishnomasi yuborish.
// Yuborish SINXRON (navbatsiz) — natija darhol ko'rinadi. Faqat admin uchun.

require(__DIR__ . '/../../../config.php');

require_login();
require_capability('moodle/site:config', context_system::instance());

$url = new moodle_url('/message/output/tzpush/test.php');
$PAGE->set_url($url);
$PAGE->set_context(context_system::instance());
$PAGE->set_pagelayout('admin');
$PAGE->set_title(get_string('testpage', 'message_tzpush'));
$PAGE->set_heading(get_string('testpage', 'message_tzpush'));

$result = null;
if (optional_param('send', 0, PARAM_BOOL) && confirm_sesskey()) {
    $payload = \message_tzpush\sender::build_payload((object) [
        'subject' => get_string('testtitle', 'message_tzpush'),
        'smallmessage' => get_string('testbody', 'message_tzpush'),
        'contexturl' => '', 'component' => 'message_tzpush', 'name' => 'test',
    ]);
    // Har bir qurilma bo'yicha push xizmati javobi (tashxis uchun).
    $codes = [];
    $result = \message_tzpush\sender::send_to_user((int) $USER->id, $payload,
        function (string $endpoint, array $headers, string $body) use (&$codes): int {
            $code = \message_tzpush\sender::http_post($endpoint, $headers, $body);
            $codes[] = parse_url($endpoint, PHP_URL_HOST) . ' → HTTP ' . $code;
            return $code;
        });
}

$count = count(\message_tzpush\subscriptions::for_user((int) $USER->id));

echo $OUTPUT->header();
if ($result !== null) {
    echo $OUTPUT->notification(get_string('testsent', 'message_tzpush', (object) $result),
        $result['sent'] > 0 ? 'success' : 'warning');
}
if (!empty($codes)) {
    echo html_writer::alist(array_map('s', $codes), ['class' => 'small']);
}
if ($count === 0) {
    echo $OUTPUT->notification(get_string('nosubscriptions', 'message_tzpush'), 'info');
} else {
    echo html_writer::tag('p', get_string('subscriptions', 'message_tzpush', $count));
    $rows = [];
    foreach (\message_tzpush\subscriptions::for_user((int) $USER->id) as $sub) {
        $rows[] = s(parse_url($sub->endpoint, PHP_URL_HOST)) . ' · ' . s(core_text::substr($sub->useragent, 0, 60))
            . ' · ok: ' . ($sub->lastsuccess ? userdate($sub->lastsuccess, '%d.%m %H:%M:%S') : '—')
            . ' · fail: ' . (int) $sub->failcount;
    }
    echo html_writer::alist($rows, ['class' => 'small']);
    echo $OUTPUT->single_button(new moodle_url($url, ['send' => 1]),
        get_string('testsend', 'message_tzpush'), 'post');
}
echo html_writer::tag('p', 'VAPID: ' . html_writer::tag('code', s((string) get_config('message_tzpush', 'vapidpublic'))),
    ['class' => 'small text-muted', 'style' => 'word-break:break-all']);
echo $OUTPUT->footer();
