<?php
namespace message_tzpush\external;

defined('MOODLE_INTERNAL') || die();

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use message_tzpush\subscriptions;

class subscribe extends external_api {

    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'endpoint'  => new external_value(PARAM_URL, 'Push endpoint'),
            'p256dh'    => new external_value(PARAM_RAW, 'Brauzer public kaliti, base64url'),
            'auth'      => new external_value(PARAM_RAW, 'Auth secret, base64url'),
            'useragent' => new external_value(PARAM_TEXT, 'User agent', VALUE_DEFAULT, ''),
        ]);
    }

    public static function execute(string $endpoint, string $p256dh, string $auth, string $useragent = ''): array {
        global $USER;
        $p = self::validate_parameters(self::execute_parameters(), compact('endpoint', 'p256dh', 'auth', 'useragent'));
        self::validate_context(\context_user::instance($USER->id));

        if (!str_starts_with($p['endpoint'], 'https://')
                || !preg_match('/^[A-Za-z0-9_-]{80,100}$/', $p['p256dh'])
                || !preg_match('/^[A-Za-z0-9_-]{16,32}$/', $p['auth'])) {
            throw new \invalid_parameter_exception('Web Push obuna maydonlari noto\'g\'ri');
        }
        return ['id' => subscriptions::save((int) $USER->id, $p['endpoint'], $p['p256dh'], $p['auth'], $p['useragent'])];
    }

    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'id' => new external_value(PARAM_INT, 'Obuna id'),
        ]);
    }
}
