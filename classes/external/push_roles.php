<?php
// Copyright (c) 2026, Target Zenit
//
// Frappe -> Moodle: lavozimdan tizim rollari (direktor/CEO/psixolog).
//
// Frappe 07:00 sinxroni (yoki qo'lda «Hozir sinxronlash») tabeldagi HAR
// xodim uchun bitta qator yuboradi: idnumber + tegishi kerak bo'lgan rol
// (Moodle Settings'dagi «Lavozim -> Moodle rol» xaritasidan). Mantiq
// classes/rollar.php da — faqat boshqariladigan 3 rolga tegiladi.

namespace local_targetzenit\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;

defined('MOODLE_INTERNAL') || die();

class push_roles extends external_api {

    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'rows' => new external_multiple_structure(
                new external_single_structure([
                    'idnumber' => new external_value(PARAM_TEXT,
                        'Employee ID (= user.idnumber)'),
                    'rol' => new external_value(PARAM_ALPHANUMEXT,
                        "Tizim roli shortname (rollar::BOSHQARILADIGAN) "
                        . "yoki '' — boshqariladigan rollar olinsin",
                        VALUE_DEFAULT, ''),
                ]),
                'Xodim-rol qatorlari', VALUE_DEFAULT, []
            ),
        ]);
    }

    public static function execute(array $rows = []): array {
        $params = self::validate_parameters(self::execute_parameters(),
            ['rows' => $rows]);

        $context = \context_system::instance();
        self::validate_context($context);
        require_capability('local/targetzenit:push', $context);

        return \local_targetzenit\rollar::qabul($params['rows']);
    }

    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'berildi' => new external_value(PARAM_INT, 'Yangi berilgan rollar'),
            'olindi' => new external_value(PARAM_INT,
                'Olib tashlangan (lavozimga mos kelmay qolgan) rollar'),
            'ozgarmagan' => new external_value(PARAM_INT, "O'zgarishsiz qolganlar"),
            'topilmadi' => new external_value(PARAM_INT,
                "idnumber bo'yicha Moodle akkaunti topilmaganlar"),
            'xato' => new external_value(PARAM_INT,
                "Xatolar (masalan rol Moodle'da hali yaratilmagan)"),
            'log' => new external_value(PARAM_RAW, "O'zgarishlar ro'yxati (qisqartirilgan)"),
        ]);
    }
}
