<?php
// Navbatdagi push yuborish (cron bajaradi). customdata: {userid, payload}.

namespace message_tzpush\task;

defined('MOODLE_INTERNAL') || die();

class send_push extends \core\task\adhoc_task {

    public function get_name() {
        return get_string('task:sendpush', 'message_tzpush');
    }

    public function execute() {
        $data = $this->get_custom_data();
        if (empty($data->userid) || !isset($data->payload)) {
            return;
        }
        $r = \message_tzpush\sender::send_to_user((int) $data->userid, (string) $data->payload);
        mtrace("tzpush: user {$data->userid} sent={$r['sent']} removed={$r['removed']} failed={$r['failed']}");
    }
}
