<?php
// OTA-ONA ↔ FARZAND BOG'LANISHLARI (Frappe Guardian'dan).
//
// Qaror (2026-12-10, foydalanuvchi): ota-onaga ALOHIDA akkaunt — bitta
// login bilan BARCHA farzandlarini ko'radi (Frappe'da 41 ota-onada 2-5
// farzand). Akkauntlar odatdagi foydalanuvchi sinxronida ochiladi
// (moodle.py, person_type=Guardian, login=telefon), bog'lanishlar esa shu
// jadvalga push qilinadi (push_ota WS, to'liq almashtirish).
//
// Eski «ota-ona = farzand akkaunti» yo'li ham ISHLAYVERADI — ikkisi
// parallel: ba'zi oilalar farzand logini bilan kiraveradi.

namespace local_targetzenit;

defined('MOODLE_INTERNAL') || die();

class ota {

    /**
     * Frappe push'ini qabul qiladi.
     *
     * @param array $rows [{ota, farzand}, ...] — idnumber juftliklari
     * @param string $mode 'replace' — jadval to'liq almashtiriladi (birinchi
     *                     bo'lak), 'append' — qo'shiladi (keyingi bo'laklar)
     */
    public static function qabul(array $rows, string $mode): array {
        global $DB;

        if ($mode === 'replace') {
            $DB->delete_records('local_targetzenit_ota');
        }
        // userid'lar push paytida YECHIB olinadi (idnumber -> user.id) —
        // o'qish tez bo'lsin. Akkaunt hali yo'q bo'lsa 0: ertangi push to'ldiradi.
        $yangi = 0;
        $topilmadi = 0;
        foreach ($rows as $r) {
            $otaid = trim((string) $r['ota']);
            $farzandid = trim((string) $r['farzand']);
            if ($otaid === '' || $farzandid === '') {
                continue;
            }
            if ($DB->record_exists('local_targetzenit_ota',
                    ['otaidnumber' => $otaid, 'farzandidnumber' => $farzandid])) {
                continue;
            }
            $ota = $DB->get_record('user', ['idnumber' => $otaid, 'deleted' => 0],
                'id', IGNORE_MULTIPLE);
            $farzand = $DB->get_record('user', ['idnumber' => $farzandid, 'deleted' => 0],
                'id', IGNORE_MULTIPLE);
            if (!$ota || !$farzand) {
                $topilmadi++;
            }
            $DB->insert_record('local_targetzenit_ota', (object) [
                'otaidnumber' => $otaid,
                'farzandidnumber' => $farzandid,
                'otauserid' => $ota ? (int) $ota->id : 0,
                'farzanduserid' => $farzand ? (int) $farzand->id : 0,
                'timemodified' => time(),
            ]);
            $yangi++;
        }
        return ['yangi' => $yangi, 'topilmadi' => $topilmadi];
    }

    /** Joriy foydalanuvchi ota-onami? (sahifa davomida keshlanadi) */
    public static function otami(?int $userid = null): bool {
        global $DB, $USER;
        static $kesh = [];
        $userid = $userid ?? (int) $USER->id;
        if (!isset($kesh[$userid])) {
            $kesh[$userid] = $userid > 0
                && $DB->record_exists('local_targetzenit_ota', ['otauserid' => $userid]);
        }
        return $kesh[$userid];
    }

    /**
     * Ota-onaning farzandlari: [farzand userid => user yozuvi (+idnumber)].
     * Faqat akkaunti bor va suspend bo'lmagan farzandlar.
     */
    public static function farzandlar(int $otauserid): array {
        global $DB;
        return $DB->get_records_sql("
            SELECT u.id, u.firstname, u.lastname, u.idnumber,
                   u.firstnamephonetic, u.lastnamephonetic, u.middlename, u.alternatename
              FROM {local_targetzenit_ota} o
              JOIN {user} u ON u.id = o.farzanduserid AND u.deleted = 0 AND u.suspended = 0
             WHERE o.otauserid = :o
          ORDER BY u.firstname, u.lastname", ['o' => $otauserid]);
    }

    /** Shu ota-onaning farzandimi (sahifa ruxsatlari uchun). */
    public static function ruxsat(int $otauserid, int $farzanduserid): bool {
        global $DB;
        return $DB->record_exists('local_targetzenit_ota',
            ['otauserid' => $otauserid, 'farzanduserid' => $farzanduserid]);
    }

    /**
     * Tanlangan farzand (sessiyada turadi). `$yangi` berilsa — almashtiradi
     * (ruxsat tekshirilib). Farzand topilmasa 0.
     */
    public static function joriy(int $otauserid, int $yangi = 0): int {
        global $SESSION;
        $bolalar = self::farzandlar($otauserid);
        if (!$bolalar) {
            return 0;
        }
        if ($yangi && isset($bolalar[$yangi])) {
            $SESSION->tz_farzand = $yangi;
        }
        $tanlangan = (int) ($SESSION->tz_farzand ?? 0);
        if (!isset($bolalar[$tanlangan])) {
            $tanlangan = (int) array_key_first($bolalar);
            $SESSION->tz_farzand = $tanlangan;
        }
        return $tanlangan;
    }

    /** Farzand tanlagich chiplari (bir nechta farzand bo'lsa). */
    public static function tanlagich(int $otauserid, int $joriy,
            \moodle_url $url): string {
        $bolalar = self::farzandlar($otauserid);
        if (count($bolalar) < 2) {
            return '';
        }
        $chips = '';
        foreach ($bolalar as $b) {
            $chips .= \html_writer::link(new \moodle_url($url, ['farzand' => $b->id]),
                s(trim($b->firstname . ' ' . $b->lastname)),
                ['class' => 'tz-farzand-chip' . ((int) $b->id === $joriy ? ' tz-on' : '')]);
        }
        return \html_writer::div(
            \html_writer::div(get_string('ota_farzand', 'local_targetzenit'), 'tz-farzand-lab')
            . $chips, 'tz-farzand-bar');
    }
}
