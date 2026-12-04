<?php
namespace message_tzpush\external;

defined('MOODLE_INTERNAL') || die();

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;

class get_config extends external_api {

    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([]);
    }

    public static function execute(): array {
        self::validate_context(\context_system::instance());
        return ['vapidpublic' => (string) \get_config('message_tzpush', 'vapidpublic')];
    }

    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'vapidpublic' => new external_value(PARAM_RAW, 'VAPID public key, base64url'),
        ]);
    }
}
