<?php
// Frappe -> Moodle: ota-ona ↔ farzand bog'lanishlari (Guardian jadvali).
//
// Kichik jadval (~600 juftlik) — birinchi bo'lak `replace` (eskisini butun
// almashtiradi), qolganlari `append` (max_input_vars qoidasi: bo'lib
// yuboriladi). Mantiq classes/ota.php da.

namespace local_targetzenit\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;

defined('MOODLE_INTERNAL') || die();

class push_ota extends external_api {

    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'mode' => new external_value(PARAM_ALPHA,
                "replace — jadval to'liq almashtiriladi, append — qo'shiladi",
                VALUE_DEFAULT, 'replace'),
            'rows' => new external_multiple_structure(
                new external_single_structure([
                    'ota' => new external_value(PARAM_TEXT,
                        'Guardian.name (= ota-ona user.idnumber)'),
                    'farzand' => new external_value(PARAM_TEXT,
                        'Student.name (= farzand user.idnumber)'),
                ]),
                "Ota-farzand juftliklari", VALUE_DEFAULT, []
            ),
        ]);
    }

    public static function execute(string $mode = 'replace', array $rows = []): array {
        $params = self::validate_parameters(self::execute_parameters(),
            ['mode' => $mode, 'rows' => $rows]);

        $context = \context_system::instance();
        self::validate_context($context);
        require_capability('local/targetzenit:push', $context);

        return \local_targetzenit\ota::qabul($params['rows'],
            $params['mode'] === 'append' ? 'append' : 'replace');
    }

    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'yangi' => new external_value(PARAM_INT, 'Yozilgan juftliklar'),
            'topilmadi' => new external_value(PARAM_INT,
                'Akkaunti hali ochilmagan tomoni bor juftliklar (yozildi, userid=0)'),
        ]);
    }
}
