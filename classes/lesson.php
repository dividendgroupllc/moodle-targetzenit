<?php
// Dars kokpiti: mavzu, uy vazifa, yo'qlama va baho.
//
// Bitta "dars" = (kurs + sana + dars raqami). Jadval (timetable) qaysi kunlarda
// qaysi dars bo'lishini aytadi, bu yerda esa darsning HAQIQATDA qanday
// o'tgani saqlanadi: mavzu, kim keldi, kim qanday baho oldi.

namespace local_targetzenit;

defined('MOODLE_INTERNAL') || die();

class lesson {

    /** Yo'qlama belgilari. */
    const ATTEND = [
        'present' => 'Keldi',
        'absent'  => 'Kelmadi',
        'late'    => 'Kechikdi',
        'excused' => 'Sababli',
    ];

    /** Qisqa belgilar — jurnal setkasi uchun. */
    const ATTEND_SHORT = [
        'present' => '',
        'absent'  => 'n/b',
        'late'    => 'kech',
        'excused' => 'sab',
    ];

    // Kundalik baho shkalasi — 5 ballik (O'zbekiston: 5=a'lo, 4=yaxshi,
    // 3=qoniqarli, 2=qoniqarsiz). Ilgari 10 ballik edi (2026-11-27 o'zgardi).
    const MAX_GRADE = 5;

    /** UV tekshiruvi holatlari (kalitlar bazada saqlanadi). */
    const HWSTATUS = ['bajardi', 'qisman', 'bajarmadi'];

    /** Kechikish daqiqasining yuqori chegarasi (45 daqiqalik para). */
    const MAX_LATEMIN = 45;

    /**
     * Yo'qlama belgisining tarjimasi.
     *
     * `ATTEND` dagi qiymatlar o'zbekcha qotib yozilgan va ular ichki
     * tartib uchun qoladi (kalitlar bazada saqlanadi). Ko'rsatish esa
     * til satrlari orqali — ilova va veb bir xil manbadan oladi.
     */
    public static function attend_label(string $kalit): string {
        static $xarita = ['present' => 'att_present', 'absent' => 'att_absent',
            'late' => 'att_late', 'excused' => 'att_excused'];
        return isset($xarita[$kalit])
            ? get_string($xarita[$kalit], 'local_targetzenit')
            : (self::ATTEND[$kalit] ?? $kalit);
    }

    /** Shu dars yozuvi; bo'lmasa yaratadi. */
    public static function get_or_create(int $courseid, string $date, int $lessonno, int $teacherid): \stdClass {
        global $DB;
        $rec = $DB->get_record('local_targetzenit_lesson',
            ['courseid' => $courseid, 'lessondate' => $date, 'lessonno' => $lessonno]);
        if ($rec) {
            return $rec;
        }
        $rec = (object) [
            'courseid' => $courseid,
            'lessondate' => $date,
            'lessonno' => $lessonno,
            'topic' => '',
            'homework' => '',
            'teacherid' => $teacherid,
            'timecreated' => time(),
            'timemodified' => time(),
        ];
        $rec->id = $DB->insert_record('local_targetzenit_lesson', $rec);
        return $rec;
    }

    /**
     * Kursdagi o'quvchilar (faqat student roli), familiya bo'yicha.
     *
     * Rasm maydonlari ham tanlanadi — kokpit ro'yxatida o'quvchi FOTOSI
     * ko'rinadi (ISH_STOLI arxitekturasining tasdiqlangan qarori): o'qituvchi
     * ismni yuzga bog'lab o'rganadi, ayniqsa yangi guruhda.
     */
    public static function students(\context_course $context): array {
        global $DB;
        $role = $DB->get_record('role', ['shortname' => 'student'], 'id');
        if (!$role) {
            return [];
        }
        $rasm = implode(', ', array_map(
            static fn($f) => 'u.' . $f,
            \core_user\fields::get_picture_fields()));
        // Faqat FAOL yozilish (ue.status=0): guruhdan chiqqan o'quvchi suspend
        // qilinadi — baholari bazada qoladi, lekin o'qituvchi ro'yxatlarida
        // (jurnal, kokpit, baholash, hisobot, mobil) ko'rinmasligi kerak.
        return $DB->get_records_sql("
            SELECT DISTINCT {$rasm}, u.idnumber
              FROM {user} u
              JOIN {role_assignments} ra ON ra.userid = u.id
                   AND ra.contextid = :ctxid AND ra.roleid = :roleid
              JOIN {enrol} e ON e.courseid = :courseid AND e.status = 0
              JOIN {user_enrolments} ue ON ue.enrolid = e.id
                   AND ue.userid = u.id AND ue.status = 0
             WHERE u.deleted = 0
          ORDER BY u.lastname ASC, u.firstname ASC", [
            'ctxid' => $context->id,
            'roleid' => $role->id,
            'courseid' => $context->instanceid,
        ]);
    }

    /** Shu darsdagi yozuvlar: [userid => record] */
    public static function records(int $lessonid): array {
        global $DB;
        $rows = $DB->get_records('local_targetzenit_record', ['lessonid' => $lessonid]);
        $out = [];
        foreach ($rows as $r) {
            $out[(int) $r->userid] = $r;
        }
        return $out;
    }

    /**
     * Bitta o'quvchining yozuvini saqlaydi (bor bo'lsa yangilaydi).
     *
     * UV maydonlari (`$hwstatus`, `$hwgrade`, `$latemin`) uchun `false`
     * = TEGILMASIN: jurnal va mobil ilova ularni yubormaydi, kokpitda
     * kiritilgan tekshiruv setka saqlanganda o'chib ketmasligi kerak.
     * Bo'sh qiymat ('' yoki null) esa tozalashni bildiradi.
     */
    public static function save_record(int $lessonid, int $userid, string $attendance, $grade, string $comment,
                                        $hwstatus = false, $hwgrade = false, $latemin = false): void {
        global $DB;

        if (!isset(self::ATTEND[$attendance])) {
            $attendance = 'present';
        }
        $grade = ($grade === '' || $grade === null) ? null : max(1, min(self::MAX_GRADE, (int) $grade));
        $comment = \core_text::substr(trim($comment), 0, 255);

        if ($hwstatus !== false) {
            $hwstatus = in_array($hwstatus, self::HWSTATUS, true) ? $hwstatus : null;
        }
        if ($hwgrade !== false) {
            $hwgrade = ($hwgrade === '' || $hwgrade === null)
                ? null : max(1, min(self::MAX_GRADE, (int) $hwgrade));
        }
        if ($latemin !== false) {
            $latemin = ($latemin === '' || $latemin === null || $attendance !== 'late')
                ? null : max(1, min(self::MAX_LATEMIN, (int) $latemin));
        }

        $rec = $DB->get_record('local_targetzenit_record', ['lessonid' => $lessonid, 'userid' => $userid]);
        $eski_baho = $rec ? $rec->grade : false;
        $eski_uv = $rec ? $rec->hwgrade : false;
        $eski_att = $rec ? (string) $rec->attendance : null;

        if ($rec) {
            $rec->attendance = $attendance;
            $rec->grade = $grade;
            $rec->comment = $comment;
            if ($hwstatus !== false) {
                $rec->hwstatus = $hwstatus;
            }
            if ($hwgrade !== false) {
                $rec->hwgrade = $hwgrade;
            }
            if ($latemin !== false) {
                $rec->latemin = $latemin;
            }
            $rec->timemodified = time();
            $DB->update_record('local_targetzenit_record', $rec);
        } else {
            $DB->insert_record('local_targetzenit_record', (object) [
                'lessonid' => $lessonid,
                'userid' => $userid,
                'attendance' => $attendance,
                'grade' => $grade,
                'comment' => $comment,
                'hwstatus' => $hwstatus !== false ? $hwstatus : null,
                'hwgrade' => $hwgrade !== false ? $hwgrade : null,
                'latemin' => $latemin !== false ? $latemin : null,
                'timemodified' => time(),
            ]);
        }

        // Baho Moodle'ning STANDART gradebook'iga ham yoziladi — o'quvchi uni
        // Moodle'ning o'z "Grades" sahifasi va mobil ilovasida ko'radi.
        // Faqat O'ZGARGANDA yuboriladi: gradebook yangilash og'ir amal, jurnalda
        // esa bir saqlashda yuzlab katak o'tadi.
        if ($eski_baho === false || (string) $eski_baho !== (string) $grade) {
            $dars = $DB->get_record('local_targetzenit_lesson', ['id' => $lessonid]);
            if ($dars) {
                try {
                    gradebook::push($dars, $userid, $grade);
                } catch (\Throwable $e) {
                    // Gradebook muammosi baho SAQLANISHINI to'smasligi kerak —
                    // asosiy yozuv yuqorida allaqachon saqlangan. Ammo xato
                    // ko'rinmay qolmasligi kerak: admin sahifasida chiqadi.
                    gradebook::xato_yoz($e, "dars {$lessonid}, user {$userid}");
                }
            }
        }

        // Telefonga bildirishnoma (o'quvchi / ota-ona) — faqat qiymat o'zgarganda.
        $kurs = $DB->get_field_sql('SELECT c.fullname FROM {course} c
            JOIN {local_targetzenit_lesson} l ON l.courseid = c.id WHERE l.id = ?', [$lessonid]) ?: '';
        $kurs = format_string($kurs);
        bildirishnoma::baho($userid, 0, $kurs, $eski_baho, $grade, '/local/targetzenit/baholarim.php');
        if ($hwgrade !== false) {
            bildirishnoma::baho($userid, 0, $kurs . ' (' . get_string('bn_uv', 'local_targetzenit') . ')',
                $eski_uv, $hwgrade, '/local/targetzenit/baholarim.php');
        }

        // «Maktabda, lekin darsda yo'q» — tutorga avto-xabar. Faqat holat
        // absent'GA O'ZGARGANDA (takror saqlashda spam bo'lmasin); qolgan
        // shartlar (bugungi dars, turniketdan kirgan, tutor bor) ichkarida.
        // TRY/CATCH: signal yiqilsa ham asosiy yozuv saqlanishi buzilmasin.
        if ($attendance === 'absent' && $eski_att !== 'absent') {
            global $USER;
            try {
                \local_targetzenit\tutorpanel::darsda_yoq_xabari(
                    $lessonid, $userid, (int) $USER->id);
            } catch (\Throwable $e) {
                debugging('tutor darsda-yoq xabari: ' . $e->getMessage(), DEBUG_DEVELOPER);
            }
        }
    }

    /**
     * Mavzu va uy vazifani saqlaydi.
     *
     * @param bool $auto true = mavzu KTP rejasidan AVTO yozilyapti (dars
     *     kokpitda ochilganda, dars.php) — `topicauto=1` qoladi. Qo'lda
     *     saqlash (kokpit/jurnal formasi) bayroqni 0 ga tushiradi:
     *     direktor panelidagi «mavzu yozildi» signali avto yozilganni
     *     qo'lda yozilgandan ajrata olishi kerak
     *     (KTP_OQITUVCHI_ARXITEKTURA.md 5-bo'lim).
     */
    public static function save_lesson(int $lessonid, string $topic, string $homework,
                                        int $teacherid, bool $auto = false): void {
        global $DB;

        $eski = $DB->get_record('local_targetzenit_lesson', ['id' => $lessonid]);

        $DB->update_record('local_targetzenit_lesson', (object) [
            'id' => $lessonid,
            'topic' => \core_text::substr(trim($topic), 0, 1000),
            'topicauto' => $auto ? 1 : 0,
            'homework' => \core_text::substr(trim($homework), 0, 1000),
            'teacherid' => $teacherid,
            'timemodified' => time(),
        ]);

        $yangi = $DB->get_record('local_targetzenit_lesson', ['id' => $lessonid]);
        if (!$yangi) {
            return;
        }

        try {
            // Mavzu o'zgarsa — gradebook ustunining nomi ham yangilanadi
            if (!$eski || $eski->topic !== $yangi->topic) {
                gradebook::lesson_item($yangi);
            }

            // Uy vazifa yozilgan/o'zgargan bo'lsa — STANDART mod_assign yaratiladi
            // yoki matni yangilanadi. Bo'sh bo'lsa hech narsa yaratilmaydi.
            if (!$eski || $eski->homework !== $yangi->homework) {
                homework::ensure($yangi);
            }
        } catch (\Throwable $e) {
            // Mavzu va uy vazifa yuqorida saqlangan — qo'shimcha integratsiya
            // yiqilsa ham o'qituvchining ishi yo'qolmasin.
            gradebook::xato_yoz($e, "dars {$lessonid} (mavzu/uy vazifa)");
        }
    }

    /**
     * Jurnal: shu kursning oxirgi N darsi va ularning yozuvlari.
     * Qaytaradi: ['lessons' => [...], 'cells' => [userid][lessonid] => record]
     */
    public static function journal(int $courseid, int $limit = 12): array {
        global $DB;

        $lessons = $DB->get_records('local_targetzenit_lesson', ['courseid' => $courseid],
            'lessondate DESC, lessonno DESC', '*', 0, $limit);
        $lessons = array_reverse($lessons, true);   // eskisidan yangisiga
        if (!$lessons) {
            return ['lessons' => [], 'cells' => []];
        }

        list($in, $params) = $DB->get_in_or_equal(array_keys($lessons), SQL_PARAMS_NAMED);
        $rows = $DB->get_records_select('local_targetzenit_record', "lessonid $in", $params);

        $cells = [];
        foreach ($rows as $r) {
            $cells[(int) $r->userid][(int) $r->lessonid] = $r;
        }
        return ['lessons' => $lessons, 'cells' => $cells];
    }

    /** O'quvchining shu kursdagi o'rtacha bahosi (jurnal uchun). */
    public static function average(array $cells_for_user): ?float {
        $baholar = [];
        foreach ($cells_for_user as $r) {
            if ($r->grade !== null && $r->grade !== '') {
                $baholar[] = (int) $r->grade;
            }
        }
        return $baholar ? round(array_sum($baholar) / count($baholar), 1) : null;
    }
}
