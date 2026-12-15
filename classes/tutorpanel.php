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
     * Shu kunning TO'LIQ turniket xulosasi:
     * [idnumber => {kirdi: birinchi kirish unix|0, oxirgi_vaqt: unix,
     *               oxirgi_yonalish: 'kirdi'|'chiqdi', soni: int}].
     *
     * «Maktabda / chiqib ketgan / umuman kelmagan» holati shu uchlikdan
     * chiqadi: kirdi>0 va oxirgi=kirdi — ichkarida; oxirgi=chiqdi — chiqib
     * ketgan; yozuv yo'q — bugun turniketdan o'tmagan.
     */
    public static function kirdi_chiqdi(array $idnumbers, string $sana): array {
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
        $rows = $DB->get_records_select('local_targetzenit_checkin',
            "useridnumber $in AND vaqt BETWEEN :b AND :t", $p, 'vaqt ASC',
            'id, useridnumber, yonalish, vaqt');
        $out = [];
        foreach ($rows as $r) {
            $idn = (string) $r->useridnumber;
            if (!isset($out[$idn])) {
                $out[$idn] = (object) ['kirdi' => 0, 'oxirgi_vaqt' => 0,
                    'oxirgi_yonalish' => '', 'soni' => 0];
            }
            $out[$idn]->soni++;
            if (!$out[$idn]->kirdi && $r->yonalish !== 'chiqdi') {
                $out[$idn]->kirdi = (int) $r->vaqt;      // birinchi kirish
            }
            $out[$idn]->oxirgi_vaqt = (int) $r->vaqt;    // tartib ASC — oxirgisi qoladi
            $out[$idn]->oxirgi_yonalish = (string) $r->yonalish;
        }
        return $out;
    }

    /**
     * O'qituvchi kokpiti uchun «bola maktabdami?» xulosasi — bitta chaqiruvda:
     * turniket (kirdi/chiqib ketgan/kelmagan) + tutor yo'qlamasi + sabab belgisi.
     *
     * @param array $students [userid => user] (idnumber bilan, lesson::students)
     * @return array [userid => {kirdi, oxirgi_vaqt, oxirgi_yonalish,
     *                           tutor_holat: ?string, sabab: ?string}]
     */
    public static function maktab_holati(array $students, string $sana): array {
        global $DB;
        $idnumbers = [];
        foreach ($students as $uid => $u) {
            $idnumbers[(int) $uid] = (string) ($u->idnumber ?? '');
        }
        $turniket = self::kirdi_chiqdi(array_values($idnumbers), $sana);
        $sabablar = self::sabablar(array_values($idnumbers), $sana);

        $tyoq = [];
        if ($students && $DB->get_manager()->table_exists('local_targetzenit_tutor_yoq')) {
            list($in, $p) = $DB->get_in_or_equal(array_keys($students), SQL_PARAMS_NAMED);
            $p['sana'] = $sana;
            foreach ($DB->get_records_select('local_targetzenit_tutor_yoq',
                    "sana = :sana AND studentuserid $in", $p) as $r) {
                $tyoq[(int) $r->studentuserid] = (string) $r->holat;
            }
        }

        $out = [];
        foreach ($idnumbers as $uid => $idn) {
            $tk = $turniket[$idn] ?? null;
            $out[$uid] = (object) [
                'kirdi' => $tk->kirdi ?? 0,
                'oxirgi_vaqt' => $tk->oxirgi_vaqt ?? 0,
                'oxirgi_yonalish' => $tk->oxirgi_yonalish ?? '',
                'tutor_holat' => $tyoq[$uid] ?? null,
                'sabab' => $sabablar[$idn] ?? null,
            ];
        }
        return $out;
    }

    /**
     * O'quvchining SINF guruhi tutori: [tutor userid|0, sinf nomi].
     * Sinf — o'quvchi yozilgan kurslarning guruh bo'lagi (<yil>::<guruh>::<fan>)
     * ichidan jadvaldagi SINFLAR ro'yxatiga mos kelgani.
     */
    public static function sinf_tutori(int $studentuserid): array {
        $yil = timetable::current_year();
        if (!$yil) {
            return [0, ''];
        }
        $sinflar = array_flip(timetable::sinflar($yil));
        $sinf = '';
        foreach (enrol_get_all_users_courses($studentuserid, true, 'idnumber') as $c) {
            $qism = explode('::', (string) $c->idnumber);
            if (count($qism) === 3 && $qism[0] === $yil && isset($sinflar[$qism[1]])) {
                $sinf = $qism[1];
                break;
            }
        }
        if ($sinf === '') {
            return [0, ''];
        }
        return [(int) (tutor::map($yil)[$sinf] ?? 0), $sinf];
    }

    /**
     * «Maktabda, lekin darsda yo'q» — tutorga avto-xabar.
     *
     * save_record holat absent'GA O'ZGARGANDA chaqiradi. Shartlar: dars BUGUNGI
     * (eski kunlarni to'ldirish xabar emas), bola BUGUN turniketdan KIRGAN
     * (umuman kelmagan bola — tutor yo'qlamasining o'z ishi), tutor topilgan
     * va o'zi belgilamagan.
     */
    public static function darsda_yoq_xabari(int $lessonid, int $studentuserid,
            int $actorid): void {
        global $DB;
        $dars = $DB->get_record('local_targetzenit_lesson', ['id' => $lessonid]);
        $tz = \core_date::get_server_timezone_object();
        $bugun = (new \DateTime('now', $tz))->format('Y-m-d');
        if (!$dars || (string) $dars->lessondate !== $bugun) {
            return;
        }
        [$tutorid, $sinf] = self::sinf_tutori($studentuserid);
        if (!$tutorid || $tutorid === $actorid) {
            return;
        }
        $student = \core_user::get_user($studentuserid);
        if (!$student) {
            return;
        }
        $tk = self::kirdi_chiqdi([(string) $student->idnumber], $bugun);
        $holat = $tk[(string) $student->idnumber] ?? null;
        if (!$holat || !$holat->kirdi) {
            return; // bugun turniketdan kirmagan — «maktabda» deb bo'lmaydi.
        }
        $fan = $DB->get_field('course', 'fullname', ['id' => $dars->courseid]) ?: '';
        bildirishnoma::tutor_darsda_yoq($tutorid, (object) [
            'ism' => fullname($student),
            'sinf' => $sinf,
            'fan' => format_string($fan),
            'dars' => (int) $dars->lessonno,
            'kirdi' => userdate($holat->kirdi, '%H:%M', $tz->getName()),
        ], $bugun, $sinf);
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

    // ============================================ ZAVUCH NAZORATI (2026-12-15)

    /**
     * BIR KUNLIK TUTOR HISOBOTI — zavuch/direktor uchun.
     *
     * Savollar (foydalanuvchi talabi): qaysi tutor yo'qlama qildi, qaysi
     * guruhda kim keldi/kelmadi, kunlik hisobot yozildimi, bugun nechta
     * ota-ona bilan gaplashdi.
     *
     * TEZLIK: har guruh uchun alohida so'rov QILINMAYDI (40+ guruh bo'lishi
     * mumkin) — o'quvchilar bitta so'rovda yig'iladi, yo'qlama/hisobot/suhbat
     * ham bittadan so'rov. Guruhda bugun dars bo'lmasa, u "kutilmagan"
     * deb belgilanadi (yolg'on "yo'qlama qilmadi" chiqmasin).
     *
     * @return array {kpi, tutorlar[], suhbatlar[]}
     */
    public static function zavuch_kun(string $sana, ?string $year = null): array {
        global $DB;
        $yil = $year ?: (string) timetable::current_year();
        $bosh = ['kpi' => [], 'tutorlar' => [], 'suhbatlar' => []];
        if ($yil === '') {
            return $bosh;
        }

        // 1) Tutor xaritasi: groupkey => userid; va tutor ismlari.
        $xarita = tutor::map($yil);
        if (!$xarita) {
            return $bosh;
        }
        $ismlar = self::tutorlar($yil);

        // 2) BARCHA guruhlarning faol o'quvchilari — bitta so'rovda.
        $studentrol = (int) $DB->get_field('role', 'id', ['shortname' => 'student']);
        $oquvchilar = [];      // groupkey => [userid => "Familiya Ism"]
        if ($studentrol) {
            $rows = $DB->get_records_sql("
                SELECT DISTINCT CONCAT(c.idnumber, '#', u.id) AS kalit,
                       c.idnumber, u.id AS uid, u.firstname, u.lastname
                  FROM {course} c
                  JOIN {context} cx ON cx.instanceid = c.id AND cx.contextlevel = 50
                  JOIN {role_assignments} ra ON ra.contextid = cx.id AND ra.roleid = :rol
                  JOIN {enrol} e ON e.courseid = c.id
                  JOIN {user_enrolments} ue ON ue.enrolid = e.id
                       AND ue.userid = ra.userid AND ue.status = 0
                  JOIN {user} u ON u.id = ra.userid AND u.deleted = 0 AND u.suspended = 0
                 WHERE c.idnumber LIKE :p", ['rol' => $studentrol, 'p' => $yil . '::%']);
            foreach ($rows as $r) {
                $q = explode('::', (string) $r->idnumber);
                $g = $q[1] ?? '';
                if ($g === '' || !isset($xarita[$g])) {
                    continue;   // tutorsiz guruh bu hisobotga kirmaydi
                }
                $oquvchilar[$g][(int) $r->uid] = trim($r->lastname . ' ' . $r->firstname);
            }
        }

        // 3) Shu kungi yo'qlama + kunlik hisobot + ota-ona suhbatlari.
        $yoq = $DB->get_records('local_targetzenit_tutor_yoq', ['sana' => $sana]);
        $kun = $DB->get_records('local_targetzenit_tutor_kun', ['sana' => $sana]);
        $hisobotli = [];
        foreach ($kun as $k) {
            $hisobotli[(string) $k->groupkey] = trim((string) $k->matn);
        }
        $b = strtotime($sana);
        $suhbatlar = $DB->get_records_select('local_targetzenit_tutor_suhbat',
            'sana >= :b AND sana < :o', ['b' => $b, 'o' => $b + DAYSECS], 'sana DESC');

        // 4) Tutorlar bo'yicha yig'ish.
        $t = [];
        foreach ($xarita as $g => $uid) {
            $uid = (int) $uid;
            if (!$uid) {
                continue;
            }
            if (!isset($t[$uid])) {
                $t[$uid] = (object) [
                    'userid' => $uid,
                    'nom' => $ismlar[$uid] ?? '—',
                    'guruhlar' => [],
                    'suhbat' => 0,
                    'kutilgan' => 0, 'belgilangan' => 0,
                    'keldi' => 0, 'kelmadi' => 0, 'kechikdi' => 0, 'sababli' => 0,
                    'hisobot_bor' => 0, 'hisobot_kerak' => 0,
                ];
            }
            $darsbor = majburiyat::guruh_darslari_bormi((string) $g, $sana);
            $royxat = $oquvchilar[$g] ?? [];
            $t[$uid]->guruhlar[(string) $g] = (object) [
                'nom' => (string) $g,
                'darsbor' => $darsbor,
                'jami' => count($royxat),
                'belgilangan' => 0,
                'keldi' => 0, 'kelmadi' => 0, 'kechikdi' => 0, 'sababli' => 0,
                'hisobot' => $hisobotli[(string) $g] ?? '',
                'yoq' => [],      // [ism => holat] — faqat "keldi" EMASlar
                'belgilanmagan' => [],
            ];
            if ($darsbor) {
                $t[$uid]->kutilgan += count($royxat);
                $t[$uid]->hisobot_kerak++;
                if (($hisobotli[(string) $g] ?? '') !== '') {
                    $t[$uid]->hisobot_bor++;
                }
            }
        }

        // Yo'qlama qatorlarini guruhlarga taqsimlash.
        foreach ($yoq as $r) {
            $g = (string) $r->groupkey;
            $uid = (int) ($xarita[$g] ?? 0);
            if (!$uid || !isset($t[$uid]->guruhlar[$g])) {
                continue;
            }
            $gr = $t[$uid]->guruhlar[$g];
            $holat = (string) $r->holat;
            $gr->belgilangan++;
            if (isset($gr->{$holat})) {
                $gr->{$holat}++;
            }
            if ($holat !== 'keldi') {
                $ism = $oquvchilar[$g][(int) $r->studentuserid] ?? '—';
                $gr->yoq[] = (object) ['ism' => $ism, 'holat' => $holat,
                    'izoh' => (string) $r->izoh, 'userid' => (int) $r->studentuserid];
            }
            if ($gr->darsbor) {
                $t[$uid]->belgilangan++;
                if (isset($t[$uid]->{$holat})) {
                    $t[$uid]->{$holat}++;
                }
            }
        }

        // Belgilanmagan o'quvchilar (kim qolib ketgan) + suhbat sonlari.
        foreach ($t as $uid => $tt) {
            foreach ($tt->guruhlar as $g => $gr) {
                if (!$gr->darsbor || $gr->belgilangan >= $gr->jami) {
                    continue;
                }
                $belgilangan = [];
                foreach ($yoq as $r) {
                    if ((string) $r->groupkey === $g) {
                        $belgilangan[(int) $r->studentuserid] = true;
                    }
                }
                foreach (($oquvchilar[$g] ?? []) as $sid => $ism) {
                    if (!isset($belgilangan[$sid])) {
                        $gr->belgilanmagan[] = $ism;
                    }
                }
            }
        }
        foreach ($suhbatlar as $sh) {
            $uid = (int) $sh->tutorid;
            if (isset($t[$uid])) {
                $t[$uid]->suhbat++;
            }
        }

        uasort($t, fn($a, $b) => [$a->kutilgan ? $a->belgilangan / max(1, $a->kutilgan) : 2,
            $a->nom] <=> [$b->kutilgan ? $b->belgilangan / max(1, $b->kutilgan) : 2, $b->nom]);

        // 5) Maktab bo'yicha KPI.
        $kpi = ['tutor' => count($t), 'toliq' => 0, 'kutilgan' => 0, 'belgilangan' => 0,
                'keldi' => 0, 'kelmadi' => 0, 'kechikdi' => 0, 'sababli' => 0,
                'suhbat' => count($suhbatlar), 'hisobot' => 0, 'hisobot_kerak' => 0];
        foreach ($t as $tt) {
            foreach (['kutilgan', 'belgilangan', 'keldi', 'kelmadi', 'kechikdi', 'sababli'] as $k) {
                $kpi[$k] += $tt->{$k};
            }
            $kpi['hisobot'] += $tt->hisobot_bor;
            $kpi['hisobot_kerak'] += $tt->hisobot_kerak;
            if ($tt->kutilgan > 0 && $tt->belgilangan >= $tt->kutilgan) {
                $kpi['toliq']++;
            }
        }

        return ['kpi' => $kpi, 'tutorlar' => array_values($t),
                'suhbatlar' => array_values($suhbatlar)];
    }
}
