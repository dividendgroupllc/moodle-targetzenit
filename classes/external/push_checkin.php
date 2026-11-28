<?php
// Frappe -> Moodle: turniket kirdi-chiqdi hodisalari (real vaqt).
//
// Frappe `turniket` app webhook'i hodisani qayta ishlab (odamga bog'lab)
// SHU funksiyaga uzatadi — odatda bittadan (hodisa kelgan zahoti), zaxira
// cron'da esa to'plab. Mantiq classes/turniket.php da: jadvalga yozish
// (checkinid bo'yicha dublikat eshigi) + egasiga standart bildirishnoma.

namespace local_targetzenit\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;

defined('MOODLE_INTERNAL') || die();

class push_checkin extends external_api {

    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'events' => new external_multiple_structure(
                new external_single_structure([
                    'checkinid' => new external_value(PARAM_TEXT,
                        'Frappe Turniket Checkin.name — dublikat kaliti'),
                    'useridnumber' => new external_value(PARAM_TEXT,
                        'Student.name yoki Employee.name (= user.idnumber)'),
                    'yonalish' => new external_value(PARAM_ALPHA,
                        'kirdi / chiqdi / otdi'),
                    'vaqt' => new external_value(PARAM_INT,
                        'Hodisa vaqti — Unix epoch (Frappe Asia/Tashkent '
                        . 'bo\'yicha hisoblab yuboradi)'),
                    'terminal' => new external_value(PARAM_TEXT,
                        'Terminal nomi (Kirish-1 ...)', VALUE_DEFAULT, ''),
                ]),
                'Turniket hodisalari', VALUE_DEFAULT, []
            ),
        ]);
    }

    public static function execute(array $events = []): array {
        $params = self::validate_parameters(self::execute_parameters(),
            ['events' => $events]);

        $context = \context_system::instance();
        self::validate_context($context);
        require_capability('local/targetzenit:push', $context);

        return \local_targetzenit\turniket::qabul($params['events']);
    }

    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'yangi' => new external_value(PARAM_INT, 'Yangi yozilgan hodisalar'),
            'takror' => new external_value(PARAM_INT,
                'Dublikat (avval kelgan) — o\'tkazib yuborildi'),
            'topilmadi' => new external_value(PARAM_INT,
                'idnumber bo\'yicha Moodle akkaunti topilmaganlar'),
            'xabar' => new external_value(PARAM_INT, 'Yuborilgan bildirishnomalar'),
        ]);
    }
}
