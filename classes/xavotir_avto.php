<?php
// ICHKI CRM: AVTO-BAYROQ QOIDALARI (Navigate360 modeli) — 4-bosqich.
//
// Tizim mavjud ma'lumotdan o'zi xavotir yozadi (xavotir::yoz, manba='avto',
// muallif=0) — undan keyin oqim qo'lda yozilgan xavotir bilan BIR XIL:
// marshrut, ish, SLA, eskalatsiya, xulosa. ICHKI_CRM_ARXITEKTURA.md 7-bo'lim.
//
// QOIDALAR (parametrlari admin sozlamasida, xv_* kalitlari):
//  dav  — ketma-ket N ta BELGILANGAN kunda "kelmadi" (tutor_yoq) va zavuch
//         sababi yo'q (sabab jadvali) → Davomat xavotiri (yuqori daraja);
//  baho — joriy chorak o'rtachasi avvalgisidan ≥X punktga tushgan
//         (term_score.total) → O'zlashtirish xavotiri (chorakda BIR marta);
//  uv   — so'nggi 2 haftada ≥M ta uy vazifasi bajarilmagan → O'zlashtirish.
//
// DUBLIKAT HIMOYA: shu avtokod bilan yaqin oynada yozilgan xavotir bo'lsa
// qayta yozilmaydi; kategoriyada "asossiz" deb yopilgan ish 14 kun tinchlik
// beradi (edge-case 7.1).

namespace local_targetzenit;

defined('MOODLE_INTERNAL') || die();

class xavotir_avto {

    /** Asossiz yopilgandan keyingi tinchlik (kun). */
    const ASOSSIZ_TINCHLIK = 14;

    /** Hammasini ishga tushiradi; [qoida => yozilgan soni] qaytaradi. */
    public static function run(): array {
        if (!get_config('local_targetzenit', 'xv_avto_faol')) {
            return [];
        }
        $out = [];
        foreach (['dav', 'baho', 'uv'] as $qoida) {
            try {
                $out[$qoida] = self::{'q_' . $qoida}();
            } catch (\Throwable $e) {
                // Bitta qoida yiqilsa qolganlari ishlayveradi.
                debugging("xavotir_avto $qoida: " . $e->getMessage(), DEBUG_DEVELOPER);
                $out[$qoida] = -1;
            }
        }
        return $out;
    }

    protected static function sozlama(string $kalit, int $default): int {
        $v = (int) get_config('local_targetzenit', $kalit);
        return $v > 0 ? $v : $default;
    }

    protected static function kategoriya_id(string $nom): int {
        global $DB;
        return (int) $DB->get_field('local_targetzenit_xkat', 'id',
            ['nom' => $nom, 'faol' => 1]);
    }

    /**
     * Yozish mumkinmi: shu avtokod yaqin $oyna kun ichida yozilmagan VA
     * kategoriyada yaqinda "asossiz" yopilgan ish yo'q.
     */
    protected static function mumkin(int $studentid, int $katid, string $avtokod,
                                      int $oyna): bool {
        global $DB;
        if ($DB->record_exists_select('local_targetzenit_xavotir',
                'studentuserid = :s AND avtokod = :k AND timecreated > :t',
                ['s' => $studentid, 'k' => $avtokod,
                 't' => time() - $oyna * DAYSECS])) {
            return false;
        }
        return !$DB->record_exists_select('local_targetzenit_xcase',
            "studentuserid = :s AND kategoriyaid = :k AND holat = 'yopiq'
             AND qarorturi = 'asossiz' AND yopilganvaqti > :t",
            ['s' => $studentid, 'k' => $katid,
             't' => time() - self::ASOSSIZ_TINCHLIK * DAYSECS]);
    }

    /** @return bool yozildimi (bitta o'quvchidagi xato qoidani to'xtatmaydi) */
    protected static function yoz(int $studentid, int $katid, string $daraja,
                                   string $matn, string $avtokod): bool {
        try {
            xavotir::yoz((object) [
                'studentuserid' => $studentid,
                'kategoriyaid' => $katid,
                'daraja' => $daraja,
                'matn' => $matn,
                'manba' => 'avto',
                'avtokod' => $avtokod,
                'muallifid' => 0,
            ]);
            return true;
        } catch (\Throwable $e) {
            debugging("xavotir_avto yoz($studentid, $avtokod): " . $e->getMessage(),
                DEBUG_DEVELOPER);
            return false;
        }
    }

    // ============================================== DAV: ketma-ket kelmadi

    protected static function q_dav(): int {
        global $DB;
        $n = self::sozlama('xv_dav_kun', 3);
        $katid = self::kategoriya_id('Davomat');
        if (!$katid) {
            return 0;
        }
        // So'nggi 14 kunlik tutor yo'qlamasi (bir o'quvchi+kun = bitta qator).
        $rows = $DB->get_records_sql("
            SELECT y.id, y.studentuserid, y.sana, y.holat, u.idnumber
              FROM {local_targetzenit_tutor_yoq} y
              JOIN {user} u ON u.id = y.studentuserid
             WHERE y.sana >= :b AND u.deleted = 0 AND u.suspended = 0
             ORDER BY y.studentuserid, y.sana DESC",
            ['b' => date('Y-m-d', time() - 14 * DAYSECS)]);
        $talaba = [];
        foreach ($rows as $r) {
            $talaba[(int) $r->studentuserid][] = $r;
        }

        // Zavuch sabab qaydlari (Ruxsat/Kasal/Xizmatda kunni oqlaydi).
        $soni = 0;
        foreach ($talaba as $sid => $kunlar) {
            if (count($kunlar) < $n) {
                continue;
            }
            // Oxirgi belgilangan kun eskirgan bo'lsa (o'quvchi allaqachon
            // qaytgan yoki tutor tashlab qo'ygan) — signal bermaymiz.
            if (strtotime($kunlar[0]->sana) < time() - 4 * DAYSECS) {
                continue;
            }
            $ketma = array_slice($kunlar, 0, $n);
            $hammasi_yoq = true;
            foreach ($ketma as $k) {
                if ($k->holat !== 'kelmadi') {
                    $hammasi_yoq = false;
                    break;
                }
            }
            if (!$hammasi_yoq) {
                continue;
            }
            $idn = (string) $ketma[0]->idnumber;
            if ($idn !== '') {
                [$in, $p] = $DB->get_in_or_equal(
                    array_map(fn($k) => $k->sana, $ketma), SQL_PARAMS_NAMED);
                $oqlangan = $DB->record_exists_select('local_targetzenit_sabab',
                    "useridnumber = :u AND sabab <> 'Sababsiz' AND sana $in",
                    $p + ['u' => $idn]);
                if ($oqlangan) {
                    continue;
                }
            }
            if (!self::mumkin($sid, $katid, 'dav' . $n, $n)) {
                continue;
            }
            $sanalar = implode(', ', array_reverse(array_map(
                fn($k) => $k->sana, $ketma)));
            $soni += (int) self::yoz($sid, $katid, 'yuqori',
                get_string('xva_dav_matn', 'local_targetzenit',
                    (object) ['n' => $n, 'sanalar' => $sanalar]),
                'dav' . $n);
        }
        return $soni;
    }

    // ========================================== BAHO: chorak o'rtachasi tushdi

    protected static function q_baho(): int {
        global $DB;
        $punkt = self::sozlama('xv_baho_punkt', 15);
        $katid = self::kategoriya_id("O'zlashtirish");
        $yil = (string) timetable::current_year();
        if (!$katid || $yil === '') {
            return 0;
        }
        $terms = array_values(timetable::terms($yil));
        $bugun = date('Y-m-d');
        $joriy = null;
        $oldingi = null;
        foreach ($terms as $i => $tm) {
            if ($bugun >= $tm->startdate && $bugun <= $tm->enddate && $i > 0) {
                $joriy = (string) $tm->name;
                $oldingi = (string) $terms[$i - 1]->name;
            }
        }
        if (!$joriy) {
            return 0;   // birinchi chorak yoki ta'til — solishtiradigan narsa yo'q
        }
        // Chorakda bir marta: avtokod chorak nomiga bog'lanadi (32 belgigacha).
        $avtokod = 'baho_' . substr(md5($joriy), 0, 10);

        $rows = $DB->get_records_sql("
            SELECT studentid, termname, AVG(total) AS orta, COUNT(1) AS soni
              FROM {local_targetzenit_term_score}
             WHERE academicyear = :y AND termname IN (:t1, :t2)
               AND total IS NOT NULL AND total > 0
          GROUP BY studentid, termname",
            ['y' => $yil, 't1' => $joriy, 't2' => $oldingi]);
        $talaba = [];
        foreach ($rows as $r) {
            $talaba[(int) $r->studentid][(string) $r->termname] = $r;
        }
        $soni = 0;
        foreach ($talaba as $sid => $t) {
            // Kamida 3 fan bo'lsin — 1-2 fandagi tasodif butun o'rtachani
            // noto'g'ri "yiqitmasin".
            if (empty($t[$joriy]) || empty($t[$oldingi])
                    || (int) $t[$joriy]->soni < 3 || (int) $t[$oldingi]->soni < 3) {
                continue;
            }
            $farq = (float) $t[$oldingi]->orta - (float) $t[$joriy]->orta;
            if ($farq < $punkt) {
                continue;
            }
            if (!self::mumkin($sid, $katid, $avtokod, 120)) {
                continue;
            }
            $soni += (int) self::yoz($sid, $katid, 'orta',
                get_string('xva_baho_matn', 'local_targetzenit', (object) [
                    'oldingi' => round((float) $t[$oldingi]->orta),
                    'joriy' => round((float) $t[$joriy]->orta),
                    'farq' => round($farq),
                    'chorak' => $joriy,
                ]), $avtokod);
        }
        return $soni;
    }

    // ================================================= UV: bajarilmagan vazifa

    protected static function q_uv(): int {
        global $DB;
        $m = self::sozlama('xv_uv_soni', 5);
        $katid = self::kategoriya_id("O'zlashtirish");
        if (!$katid) {
            return 0;
        }
        $studentrol = (int) $DB->get_field('role', 'id', ['shortname' => 'student']);
        if (!$studentrol) {
            return 0;
        }
        // So'nggi 2 hafta (kechagacha): uy vazifa berilgan darslar ichida
        // o'quvchining topshirig'i yo'q yoki "bajarmadi" (vazifa_soni naqshi,
        // lekin BUTUN maktab bo'ylab va faqat muddati o'tganlar).
        $rows = $DB->get_records_sql("
            SELECT ue.userid, COUNT(DISTINCT l.id) AS soni
              FROM {local_targetzenit_lesson} l
              JOIN {context} cx ON cx.instanceid = l.courseid AND cx.contextlevel = 50
              JOIN {role_assignments} ra ON ra.contextid = cx.id AND ra.roleid = :rol
              JOIN {enrol} e ON e.courseid = l.courseid
              JOIN {user_enrolments} ue ON ue.enrolid = e.id
                   AND ue.userid = ra.userid AND ue.status = 0
         LEFT JOIN {local_targetzenit_record} r
                   ON r.lessonid = l.id AND r.userid = ue.userid
             WHERE l.lessondate >= :a AND l.lessondate <= :b
               AND l.homework IS NOT NULL AND l.homework <> ''
               AND (r.hwstatus IS NULL OR r.hwstatus = 'bajarmadi')
          GROUP BY ue.userid
            HAVING COUNT(DISTINCT l.id) >= :m",
            ['rol' => $studentrol,
             'a' => date('Y-m-d', time() - 14 * DAYSECS),
             'b' => date('Y-m-d', time() - DAYSECS),
             'm' => $m]);
        $soni = 0;
        foreach ($rows as $r) {
            $sid = (int) $r->userid;
            if (!self::mumkin($sid, $katid, 'uv' . $m, 7)) {
                continue;
            }
            $soni += (int) self::yoz($sid, $katid, 'orta',
                get_string('xva_uv_matn', 'local_targetzenit',
                    (object) ['soni' => (int) $r->soni]),
                'uv' . $m);
        }
        return $soni;
    }
}
