<?php
// Frappe -> Moodle: o'quvchi to'lov hisoboti (tayyor HTML + rasmiy PDF).
//
// Frappe `integrations/moodle_tolov.py` yuboradi: to'lov/nachisleniya
// submit zahoti bittadan, kunlik 06:30 sinxronida 5 tadan partiya bilan
// (har qatorda base64 PDF bor — partiya ataylab kichik). Saqlash mantiqi
// classes/tolov.php da.

namespace local_targetzenit\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;

defined('MOODLE_INTERNAL') || die();

class push_tolov extends external_api {

    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'rows' => new external_multiple_structure(
                new external_single_structure([
                    'idnumber' => new external_value(PARAM_TEXT,
                        'Student.name (= user.idnumber)'),
                    'html' => new external_value(PARAM_RAW,
                        'Hisobotning ekran bo\'lagi (qamalgan style + body)'),
                    'pdf' => new external_value(PARAM_RAW,
                        'Rasmiy PDF, base64', VALUE_DEFAULT, ''),
                    'hash' => new external_value(PARAM_ALPHANUMEXT,
                        'Mazmun hash\'i (Frappe o\'zgarishni aniqlashi uchun)',
                        VALUE_DEFAULT, ''),
                ]),
                'O\'quvchi hisobotlari', VALUE_DEFAULT, []
            ),
        ]);
    }

    public static function execute(array $rows = []): array {
        $params = self::validate_parameters(self::execute_parameters(),
            ['rows' => $rows]);

        $context = \context_system::instance();
        self::validate_context($context);
        require_capability('local/targetzenit:push', $context);

        return \local_targetzenit\tolov::qabul($params['rows']);
    }

    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'yangilandi' => new external_value(PARAM_INT, 'Saqlangan qatorlar'),
            'topilmadi' => new external_value(PARAM_INT,
                'idnumber bo\'yicha akkaunt topilmaganlar (qator baribir saqlanadi)'),
        ]);
    }
}
