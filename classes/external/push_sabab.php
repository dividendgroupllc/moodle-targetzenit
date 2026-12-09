<?php
// Frappe -> Moodle: yo'qlama sabab qaydlari (Davomat Sabab nusxasi).
//
// SEMANTIKA — KUN BO'YICHA TO'LIQ ALMASHTIRISH: har chaqiruv bitta sana
// uchun keladi va o'sha sananing BARCHA qaydlarini olib keladi; Moodle'da
// shu sananing eski qatorlari o'chirilib, kelganlari yoziladi. Shu tufayli
// zavuch sababni O'CHIRSA ham nusxa to'g'ri bo'ladi (bo'sh rows = kun toza).
//
// Direktorning turniket tahlili (turniket_tahlil.php) shu jadvaldan o'qiydi.

namespace local_targetzenit\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;

defined('MOODLE_INTERNAL') || die();

class push_sabab extends external_api {

    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'sana' => new external_value(PARAM_TEXT, 'YYYY-MM-DD — shu kunning qaydlari'),
            'rows' => new external_multiple_structure(
                new external_single_structure([
                    'useridnumber' => new external_value(PARAM_TEXT, 'Employee.name (= user.idnumber)'),
                    'sabab' => new external_value(PARAM_TEXT,
                        'Ruxsat olgan / Kasal / Xizmatda / Sababsiz'),
                    'tushuntirish' => new external_value(PARAM_TEXT,
                        'Sababsizda: Yozgan / Yozmagan', VALUE_DEFAULT, ''),
                ]),
                "Kunning BARCHA qaydlari (bo'sh = kun tozalanadi)", VALUE_DEFAULT, []
            ),
        ]);
    }

    public static function execute(string $sana, array $rows = []): array {
        global $DB;

        $params = self::validate_parameters(self::execute_parameters(),
            ['sana' => $sana, 'rows' => $rows]);

        $context = \context_system::instance();
        self::validate_context($context);
        require_capability('local/targetzenit:push', $context);

        $sana = trim($params['sana']);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $sana)) {
            throw new \invalid_parameter_exception('sana YYYY-MM-DD emas: ' . $sana);
        }

        $transaction = $DB->start_delegated_transaction();
        $DB->delete_records('local_targetzenit_sabab', ['sana' => $sana]);
        $yozildi = 0;
        foreach ($params['rows'] as $r) {
            $idn = trim($r['useridnumber']);
            if ($idn === '') {
                continue;
            }
            $DB->insert_record('local_targetzenit_sabab', (object) [
                'useridnumber' => $idn,
                'sana' => $sana,
                'sabab' => trim($r['sabab']),
                'tushuntirish' => trim($r['tushuntirish'] ?? ''),
                'timecreated' => time(),
            ]);
            $yozildi++;
        }
        $transaction->allow_commit();

        return ['yozildi' => $yozildi];
    }

    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'yozildi' => new external_value(PARAM_INT, 'Yozilgan qaydlar soni'),
        ]);
    }
}
