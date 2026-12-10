<?php
// TUTOR ISH JOYI — ma'lumot qatlami (tutor.php sahifasi uchun).
//
// Uch jadval:
//   * tutor_yoq    — tutorning KUNLIK yo'qlamasi (dars davomatidan alohida
//                    qatlam: ertalabki umumiy yo'qlama, turniket = dalil);
//   * tutor_kun    — kunlik HISOBOT (sana+guruh bo'yicha bitta matn, tutor
//                    "topshirdi" bosganda yoziladi);
//   * tutor_suhbat — OTA-ONA bilan aloqa jurnali (qanday gaplashildi, xulosa,
//                    natija, ota-onaning munosabati). FAQAT QO'SHILADI —
//                    tahrir/o'chirish yo'q (ichki CRM xronologiya printsipi,
//                    keyin case'larga ulanadi).
//
// Identifikatsiya: o'quvchi Moodle userid + idnumber (Frappe Student.name).

namespace local_targetzenit;

defined('MOODLE_INTERNAL') || die();

class tutorpanel {

    /** Kunlik yo'qlama holatlari (bazada o'zbekcha kalit saqlanadi). */
    const HOLATLAR = ['keldi', 'kechikdi', 'kelmadi', 'sababli'];

    /** Ota-ona suhbat turlari. */
    const SUHBAT_TURLARI = ['uchrashuv', 'telefon', 'xabar', 'boshqa'];

    /** Ota-ona munosabati. */
    const MUNOSABATLAR = ['ijobiy', 'neytral', 'salbiy'];

    // ================================================== TUTOR GURUHLARI

    /** Shu odam tutor bo'lgan guruhlar: [groupkey => groupname]. */
    public static function guruhlarim(int $userid, string $year): array {
        global $DB;
        $rows = $DB->get_records('local_targetzenit_tutor',
            ['academicyear' => $year, 'userid' => $userid], 'groupname ASC',
            'id, groupkey, groupname');
        $out = [];
        foreach ($rows as $r) {
            $out[(string) $r->groupkey] = (string) ($r->groupname ?: $r->groupkey);
        }
        return $out;
    }

    /**
     * SOF TUTORMI — guruh biriktirilgan, lekin jadvalda O'Z darsi yo'q odam.
     *
     * NEGA KERAK (2026-12-11): vakant darslar hisoboti tutorga yozilgani uchun
     * `teacher::has_any()` unga true qaytaradi va login uni O'QITUVCHI
     * portaliga olib ketardi (jurnal/KTP/darslarim — unga taalluqsiz).
     * Haqiqiy o'qituvchilik belgisi — jadval kaliti (staff::by_user), fakt emas.
     */
    public static function sof_tutormi(int $userid): bool {
        $yil = timetable::current_year();
        if (!$yil || !self::guruhlarim($userid, $yil)) {
            return false;
        }
        return staff::by_user($userid, $yil) === null;
    }

    /** Shu yil tutorlari: [userid => ism] (rahbariyat selektori uchun). */
    public static function tutorlar(string $year): array {
        global $DB;
        // fullname() EMAS: u barcha name-maydonlarini kutadi, bu yerda esa
        // faqat ikkitasi tanlanadi — notice o'rniga oddiy birikma yetadi.
        $rows = $DB->get_records_sql("
            SELECT DISTINCT t.userid, u.firstname, u.lastname
              FROM {local_targetzenit_tutor} t
              JOIN {user} u ON u.id = t.userid AND u.deleted = 0
             WHERE t.academicyear = :y
          ORDER BY u.lastname, u.firstname", ['y' => $year]);
        $out = [];
        foreach ($rows as $r) {
            $out[(int) $r->userid] = trim($r->lastname . ' ' . $r->firstname);
        }
        return $out;
    }

    /**
     * Guruh o'quvchilari (faol yozilganlar) — guruh kurslari orqali.
     *
     * Kurs idnumber formati: `<yil>::<guruh>::<fan>` (moodle_kurs sinxroni) —
     * har fanga alohida kurs, sinf o'quvchilari sinf darajasidagi fan
     * kurslariga yozilgan. Shu guruhning BARCHA kurslaridagi faol yozilganlar
     * BIRLASHTIRILADI (bitta kursda suspend bo'lsa ham boshqasidan chiqadi).
     *
     * @return array [userid => user] (idnumber bilan), familiya tartibida
     */
    public static function oquvchilar(string $groupkey): array {
        global $DB;
        $yil = timetable::current_year();
        if (!$yil) {
            return [];
        }
        $kurslar = $DB->get_records_select('course',
            $DB->sql_like('idnumber', ':idn'),
            ['idn' => $DB->sql_like_escape($yil . '::' . $groupkey . '::') . '%'],
            'id', 'id', 0, 30);
        $out = [];
        foreach ($kurslar as $k) {
            foreach (lesson::students(\context_course::instance((int) $k->id)) as $uid => $u) {
                $out[(int) $uid] = $u;
            }
        }
        uasort($out, fn($a, $b) =>
            [$a->lastname, $a->firstname] <=> [$b->lastname, $b->firstname]);
        return $out;
    }

    // ================================================== KUNLIK YO'QLAMA

    protected static function yoqkey(string $sana, int $studentuserid): string {
        return md5($sana . '|' . $studentuserid);
    }

    /** Shu kun + guruh yo'qlamasi: [studentuserid => record]. */
    public static function yoqlama(string $sana, string $groupkey): array {
        global $DB;
        $rows = $DB->get_records('local_targetzenit_tutor_yoq',
            ['sana' => $sana, 'groupkey' => $groupkey]);
        $out = [];
        foreach ($rows as $r) {
            $out[(int) $r->studentuserid] = $r;
        }
        return $out;
    }

    /** Bitta o'quvchining yo'qlamasini saqlaydi (bor bo'lsa yangilaydi). */
    public static function yoqlama_saqla(string $year, string $sana, string $groupkey,
            int $studentuserid, string $holat, string $izoh, int $tutorid): void {
        global $DB;
        if (!in_array($holat, self::HOLATLAR, true)) {
            return;
        }
        $kalit = self::yoqkey($sana, $studentuserid);
        $mavjud = $DB->get_record('local_targetzenit_tutor_yoq', ['yoqkey' => $kalit]);
        $qator = (object) [
            'yoqkey' => $kalit,
            'academicyear' => $year,
            'sana' => $sana,
            'groupkey' => \core_text::substr($groupkey, 0, 255),
            'studentuserid' => $studentuserid,
            'holat' => $holat,
            'izoh' => \core_text::substr(trim($izoh), 0, 255),
            'tutorid' => $tutorid,
            'timemodified' => time(),
        ];
        if ($mavjud) {
            $qator->id = $mavjud->id;
            $DB->update_record('local_targetzenit_tutor_yoq', $qator);
        } else {
            $DB->insert_record('local_targetzenit_tutor_yoq', $qator);
        }
    }

    // ================================================== KUNLIK HISOBOT

    protected static function kunkey(string $sana, string $groupkey): string {
        return md5($sana . '|' . $groupkey);
    }

    /** Shu kun + guruh hisoboti (bo'lmasa null). */
    public static function hisobot(string $sana, string $groupkey): ?\stdClass {
        global $DB;
        $r = $DB->get_record('local_targetzenit_tutor_kun',
            ['kunkey' => self::kunkey($sana, $groupkey)]);
        return $r ?: null;
    }

    /** Kunlik hisobotni topshiradi (qayta topshirsa yangilanadi). */
    public static function hisobot_saqla(string $year, string $sana, string $groupkey,
            string $matn, int $tutorid): void {
        global $DB;
        $mavjud = self::hisobot($sana, $groupkey);
        $qator = (object) [
            'kunkey' => self::kunkey($sana, $groupkey),
            'academicyear' => $year,
            'sana' => $sana,
            'groupkey' => \core_text::substr($groupkey, 0, 255),
            'tutorid' => $tutorid,
            'matn' => trim($matn),
            'timemodified' => time(),
        ];
        if ($mavjud) {
            $qator->id = $mavjud->id;
            $qator->timecreated = $mavjud->timecreated;
            $DB->update_record('local_targetzenit_tutor_kun', $qator);
        } else {
            $qator->timecreated = time();
            $DB->insert_record('local_targetzenit_tutor_kun', $qator);
        }
    }

    // ================================================== OTA-ONA SUHBATLARI

    /** Suhbat qaydini qo'shadi. FAQAT INSERT — tahrir yo'q. */
    public static function suhbat_qosh(int $studentuserid, string $idnumber,
            string $groupkey, int $tutorid, int $sana, string $turi,
            string $xulosa, string $natija, string $munosabat): int {
        global $DB;
        if (!in_array($turi, self::SUHBAT_TURLARI, true)) {
            $turi = 'boshqa';
        }
        if ($munosabat !== '' && !in_array($munosabat, self::MUNOSABATLAR, true)) {
            $munosabat = '';
        }
        return (int) $DB->insert_record('local_targetzenit_tutor_suhbat', (object) [
            'studentuserid' => $studentuserid,
            'studentidnumber' => \core_text::substr($idnumber, 0, 140),
            'groupkey' => \core_text::substr($groupkey, 0, 255),
            'tutorid' => $tutorid,
            'sana' => $sana,
            'turi' => $turi,
            'xulosa' => trim($xulosa),
            'natija' => trim($natija),
            'munosabat' => $munosabat,
            'timecreated' => time(),
        ]);
    }

    /** Bitta o'quvchining so'nggi suhbatlari (yangi birinchi). */
    public static function suhbatlar(int $studentuserid, int $limit = 10): array {
        global $DB;
        return array_values($DB->get_records('local_targetzenit_tutor_suhbat',
            ['studentuserid' => $studentuserid], 'sana DESC, id DESC', '*', 0, $limit));
    }

    /**
     * Suhbat xulosasi bir to'da o'quvchi uchun:
     * [userid => {oxirgi: row|null, oy_soni: int}] — "shu oy qamrovi" uchun.
     */
    public static function suhbat_xulosa(array $userids, int $oyboshi): array {
        global $DB;
        $out = [];
        foreach ($userids as $uid) {
            $out[(int) $uid] = (object) ['oxirgi' => null, 'oy_soni' => 0];
        }
        if (!$userids) {
            return $out;
        }
        list($in, $p) = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        $rows = $DB->get_records_select('local_targetzenit_tutor_suhbat',
            "studentuserid $in", $p, 'sana DESC, id DESC');
        foreach ($rows as $r) {
            $uid = (int) $r->studentuserid;
            if (!isset($out[$uid])) {
                continue;
            }
            if ($out[$uid]->oxirgi === null) {
                $out[$uid]->oxirgi = $r;       // eng yangi (tartib DESC)
            }
            if ((int) $r->sana >= $oyboshi) {
                $out[$uid]->oy_soni++;
            }
        }
        return $out;
    }

    // ================================================== TURNIKET / SABAB / DARS

    /**
     * Shu kunda turniketdan BIRINCHI o'tish vaqti: [idnumber => unix].
     * Yo'qlama uchun dalil — tutor tasdiqlaydi.
     */
    public static function turniket(array $idnumbers, string $sana): array {
        global $DB;
        $idnumbers = array_values(array_filter($idnumbers));
        if (!$idnumbers) {
            return [];
        }
        $tz = \core_date::get_server_timezone_object();
        $bosh = (new \DateTime($sana . ' 00:00:00', $tz))->getTimestamp();
        list($in, $p) = $DB->get_in_or_equal($idnumbers, SQL_PARAMS_NAMED);
        $p['b'] = $bosh;
        $p['t'] = $bosh + 86399;
        $rows = $DB->get_records_sql("
            SELECT useridnumber, MIN(vaqt) AS birinchi
              FROM {local_targetzenit_checkin}
             WHERE useridnumber $in AND vaqt BETWEEN :b AND :t
          GROUP BY useridnumber", $p);
        $out = [];
        foreach ($rows as $r) {
            $out[(string) $r->useridnumber] = (int) $r->birinchi;
        }
        return $out;
    }

    /** Shu kunga yozilgan Davomat Sabab (Frappe nusxasi): [idnumber => sabab]. */
    public static function sabablar(array $idnumbers, string $sana): array {
        global $DB;
        $idnumbers = array_values(array_filter($idnumbers));
        if (!$idnumbers) {
            return [];
        }
        list($in, $p) = $DB->get_in_or_equal($idnumbers, SQL_PARAMS_NAMED);
        $p['sana'] = $sana;
        $rows = $DB->get_records_select('local_targetzenit_sabab',
            "sana = :sana AND useridnumber $in", $p);
        $out = [];
        foreach ($rows as $r) {
            $out[(string) $r->useridnumber] = (string) $r->sabab;
        }
        return $out;
    }

    /**
     * Shu kundagi DARS davomati (o'qituvchilar kokpitda belgilagani):
     * [userid => [lessonno => {attendance, latemin, fan}]].
     */
    public static function dars_davomat(array $userids, string $sana): array {
        global $DB;
        if (!$userids) {
            return [];
        }
        list($in, $p) = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        $p['sana'] = $sana;
        $rows = $DB->get_records_sql("
            SELECT r.id, r.userid, l.lessonno, r.attendance, r.latemin,
                   c.fullname AS fan
              FROM {local_targetzenit_record} r
              JOIN {local_targetzenit_lesson} l ON l.id = r.lessonid
              JOIN {course} c ON c.id = l.courseid
             WHERE l.lessondate = :sana AND r.userid $in
          ORDER BY l.lessonno", $p);
        $out = [];
        foreach ($rows as $r) {
            $out[(int) $r->userid][(int) $r->lessonno] = $r;
        }
        return $out;
    }

    /**
     * So'nggi N kunlik dars davomati yig'indisi:
     * [userid => {absent: int, late: int}].
     */
    public static function dars_statistika(array $userids, string $sanagacha,
            int $kun = 7): array {
        global $DB;
        $out = [];
        foreach ($userids as $uid) {
            $out[(int) $uid] = (object) ['absent' => 0, 'late' => 0];
        }
        if (!$userids) {
            return $out;
        }
        $dan = date('Y-m-d', strtotime($sanagacha) - ($kun - 1) * 86400);
        list($in, $p) = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        $p['dan'] = $dan;
        $p['gacha'] = $sanagacha;
        $rows = $DB->get_records_sql("
            SELECT r.userid,
                   SUM(CASE WHEN r.attendance = 'absent' THEN 1 ELSE 0 END) AS yoq,
                   SUM(CASE WHEN r.attendance = 'late' THEN 1 ELSE 0 END) AS kech
              FROM {local_targetzenit_record} r
              JOIN {local_targetzenit_lesson} l ON l.id = r.lessonid
             WHERE l.lessondate >= :dan AND l.lessondate <= :gacha AND r.userid $in
          GROUP BY r.userid", $p);
        foreach ($rows as $r) {
            if (isset($out[(int) $r->userid])) {
                $out[(int) $r->userid]->absent = (int) $r->yoq;
                $out[(int) $r->userid]->late = (int) $r->kech;
            }
        }
        return $out;
    }
}
