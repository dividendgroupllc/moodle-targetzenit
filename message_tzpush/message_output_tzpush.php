<?php
// Telefon bildirishnomasi (Web Push) — message output.
//
// Moodle har bildirishnomani shu klassga uzatadi. Bu yerda HTTP so'rov YO'Q:
// faqat navbatga (adhoc task) qo'yiladi, shunda baho qo'yayotgan o'qituvchining
// sahifasi push xizmatini kutib qolmaydi.

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/message/output/lib.php');

class message_output_tzpush extends message_output {

    public function send_message($eventdata) {
        $userid = (int) ($eventdata->userto->id ?? 0);
        if (!$userid || \message_tzpush\subscriptions::for_user($userid) === []) {
            return true;   // obunasi yo'q — yuboriladigan joy yo'q
        }
        $task = new \message_tzpush\task\send_push();
        $task->set_custom_data(['userid' => $userid,
            'payload' => \message_tzpush\sender::build_payload($eventdata)]);
        $task->set_userid($userid);
        \core\task\manager::queue_adhoc_task($task);
        return true;
    }

    /** Obunasi yo'q foydalanuvchiga processor umuman chaqirilmaydi. */
    public function is_user_configured($user = null) {
        global $USER;
        $user = $user ?? $USER;
        return !empty($user->id) && \message_tzpush\subscriptions::for_user((int) $user->id) !== [];
    }

    public function config_form($preferences) {
        return '';
    }

    public function process_form($form, &$preferences) {
        return true;
    }

    public function load_data(&$preferences, $userid) {
        return true;
    }

    public function has_message_preferences() {
        return false;
    }
}
