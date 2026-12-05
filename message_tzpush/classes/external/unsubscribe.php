<?php
namespace message_tzpush\external;

defined('MOODLE_INTERNAL') || die();

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use message_tzpush\subscriptions;

class unsubscribe extends external_api {

    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'endpoint' => new external_value(PARAM_URL, 'Push endpoint'),
        ]);
    }

    public static function execute(string $endpoint): array {
        global $USER;
        $p = self::validate_parameters(self::execute_parameters(), compact('endpoint'));
        self::validate_context(\context_user::instance($USER->id));
        return ['removed' => subscriptions::remove((int) $USER->id, $p['endpoint'])];
    }

    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'removed' => new external_value(PARAM_BOOL, 'O\'chirildimi'),
        ]);
    }
}
