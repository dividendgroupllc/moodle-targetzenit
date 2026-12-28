<?php
// O'quvchi (va ota-ona kelajakda) ko'radigan ma'lumot: o'z baholari,
// davomati va uy vazifalari.
//
// Baholar Moodle gradebook'ida emas, bizning jadvalimizda — shuning uchun
// Moodle'ning standart "Grades" sahifasi bo'sh ko'rinadi va o'quvchiga
// alohida sahifa kerak.

namespace local_targetzenit;

defined('MOODLE_INTERNAL') || die();

class student_view {

    /**
     * O'quvchining chorakdagi baholari, fanlar bo'yicha.
     * Qaytaradi: [courseid => ['course' => obj, 'items' => [...], 'ortacha' => float|null]]
     */
    public static function grades(int $userid, string $start, string $end): array {
        global $DB;

        $sql = "SELECT r.id, l.courseid, l.lessondate, l.lessonno, l.topic,
                       r.grade, r.attendance, r.hwgrade, r.hwstatus
                  FROM {local_targetzenit_record} r
                  JOIN {local_targetzenit_lesson} l ON l.id = r.lessonid
                 WHERE r.userid = :uid
                   AND l.lessondate >= :a AND l.lessondate <= :b
              ORDER BY l.courseid, l.lessondate, l.lessonno";
        $rows = $DB->get_records_sql($sql, ['uid' => $userid, 'a' => $start, 'b' => $end]);

        $natija = [];
        foreach ($rows as $r) {
            $cid = (int) $r->courseid;
            if (!isset($natija[$cid])) {
                $natija[$cid] = ['items' => [], 'baholar' => []];
            }
            $natija[$cid]['items'][] = $r;
            if ($r->grade !== null && $r->grade !== '') {
                $natija[$cid]['baholar'][] = (int) $r->grade;
            }
        }

        // Kurs nomlari va o'rtacha
        if ($natija) {
            $courses = $DB->get_records_list('course', 'id', array_keys($natija),
                '', 'id, fullname, shortname');
            foreach ($natija as $cid => &$v) {
                $v['course'] = $courses[$cid] ?? null;
                $v['ortacha'] = $v['baholar']
                    ? round(array_sum($v['baholar']) / count($v['baholar']), 1) : null;
                $v['davomat'] = self::attendance_summary($v['items']);
            }
            unset($v);

            uasort($natija, function($a, $b) {
                return strcmp($a['course']->fullname ?? '', $b['course']->fullname ?? '');
            });
        }
        return $natija;
    }

    /** Davomat xulosasi: nechta kelmadi / sababli / kechikdi. */
    protected static function attendance_summary(array $items): array {
        $x = ['absent' => 0, 'excused' => 0, 'late' => 0, 'jami' => count($items)];
        foreach ($items as $i) {
            if (isset($x[$i->attendance])) {
                $x[$i->attendance]++;
            }
        }
        return $x;
    }

    /**
     * Yaqin kunlardagi uy vazifalari — o'quvchi yozilgan kurslar bo'yicha.
     * Bugundan orqaga $kun kun va oldinga qaraydi.
     */
    public static function homework(int $userid, string $year, int $kun = 7): array {
        global $DB;
        $cids = self::courseids($userid, $year);
        if (!$cids) {
            return [];
        }
        list($in, $p) = $DB->get_in_or_equal($cids, SQL_PARAMS_NAMED);
        $p['uid'] = $userid;
        $p['a'] = date('Y-m-d', strtotime("-{$kun} days"));
        $p['b'] = date('Y-m-d', strtotime("+{$kun} days"));
        return $DB->get_records_sql("
            SELECT l.id, l.courseid, l.lessondate, l.lessonno, l.topic, l.homework,
                   l.assigncmid, c.fullname AS coursename,
                   r.hwstatus, r.hwgrade, r.comment
              FROM {local_targetzenit_lesson} l
              JOIN {course} c ON c.id = l.courseid
         LEFT JOIN {local_targetzenit_record} r ON r.lessonid = l.id AND r.userid = :uid
             WHERE l.courseid $in AND l.lessondate >= :a AND l.lessondate <= :b
               AND l.homework IS NOT NULL AND l.homework <> ''
          ORDER BY l.lessondate DESC, l.lessonno DESC", $p);
    }

    /**
     * «Bajarilishi kerak» uy vazifalar soni — nav belgisi uchun. Yaqin oynada
     * (−3 … +14 kun) hali bajarilmagan (hwstatus bo'sh yoki «bajarmadi»).
     */
    public static function vazifa_soni(int $userid, string $year): int {
        global $DB;
        $cids = self::courseids($userid, $year);
        if (!$cids) {
            return 0;
        }
        list($in, $p) = $DB->get_in_or_equal($cids, SQL_PARAMS_NAMED);
        $p['uid'] = $userid;
        $p['a'] = date('Y-m-d', strtotime('-3 days'));
        $p['b'] = date('Y-m-d', strtotime('+14 days'));
        return (int) $DB->count_records_sql("
            SELECT COUNT(*)
              FROM {local_targetzenit_lesson} l
         LEFT JOIN {local_targetzenit_record} r ON r.lessonid = l.id AND r.userid = :uid
             WHERE l.courseid $in AND l.lessondate >= :a AND l.lessondate <= :b
               AND l.homework IS NOT NULL AND l.homework <> ''
               AND (r.hwstatus IS NULL OR r.hwstatus = 'bajarmadi')", $p);
    }

    /**
     * Bir haftadagi darslar — _slot (jadval) dan, o'quvchining kurslari uchun.
     * Haftalik jadval panjarasi (vaqt × kun) uchun.
     */
    public static function hafta(int $userid, string $year, string $start, string $end): array {
        global $DB;
        $cids = self::courseids($userid, $year);
        if (!$cids) {
            return [];
        }
        list($in, $p) = $DB->get_in_or_equal($cids, SQL_PARAMS_NAMED);
        $p['y'] = $year; $p['a'] = $start; $p['b'] = $end;
        return array_values($DB->get_records_sql("
            SELECT s.id, s.courseid, s.lessondate, s.dayno, s.lessonno,
                   s.subjectname, s.room, s.starttime, s.endtime, s.teacheruserid
              FROM {local_targetzenit_slot} s
             WHERE s.academicyear = :y AND s.courseid $in
               AND s.lessondate >= :a AND s.lessondate <= :b
          ORDER BY s.lessonno, s.dayno", $p));
    }

    /**
     * KUNDALIK LENTA (2026-12-10, foydalanuvchi talabi): «9-dekabrda qanday
     * baho olindi?» — barcha fanlardagi baho/UV baho/davomat belgisi KUN
     * kesimida. Faqat ko'rsatadigan narsasi bor qatorlar (baho yoki UV baho
     * yoki kelmaganlik) olinadi — bo'sh kunlar lentani shishirmasin.
     *
     * @return array lessondate DESC, lessonno ASC tartibida qatorlar
     */
    public static function baholar_kunlik(int $userid, string $start,
                                          string $end): array {
        global $DB;
        return array_values($DB->get_records_sql("
            SELECT r.id, l.lessondate, l.lessonno, l.courseid, l.topic,
                   c.fullname AS coursename,
                   r.grade, r.hwgrade, r.attendance, r.comment
              FROM {local_targetzenit_record} r
              JOIN {local_targetzenit_lesson} l ON l.id = r.lessonid
              JOIN {course} c ON c.id = l.courseid
             WHERE r.userid = :u AND l.lessondate >= :a AND l.lessondate <= :b
               AND (r.grade IS NOT NULL
                    OR (r.hwgrade IS NOT NULL AND r.hwgrade > 0)
                    OR r.attendance <> 'present')
          ORDER BY l.lessondate DESC, l.lessonno ASC",
            ['u' => $userid, 'a' => $start, 'b' => $end]));
    }

    /** Oxirgi davomat yozuvlari (sana, para, fan, holat) — o'quvchi uchun. */
    public static function davomat_recent(int $userid, string $start, string $end,
                                          int $limit = 15): array {
        global $DB;
        return array_values($DB->get_records_sql("
            SELECT r.id, l.lessondate, l.lessonno, l.courseid,
                   c.fullname AS coursename, r.attendance
              FROM {local_targetzenit_record} r
              JOIN {local_targetzenit_lesson} l ON l.id = r.lessonid
              JOIN {course} c ON c.id = l.courseid
             WHERE r.userid = :u AND l.lessondate >= :a AND l.lessondate <= :b
          ORDER BY l.lessondate DESC, l.lessonno DESC",
            ['u' => $userid, 'a' => $start, 'b' => $end], 0, $limit));
    }

    /**
     * Oylik davomat foizi — chorak ichida har oy uchun.
     * Kech (late) = kelgan deb sanaladi; absent/excused = kelmagan.
     * @return array ["YYYY-MM" => foiz]
     */
    public static function davomat_oylar(int $userid, string $start, string $end): array {
        global $DB;
        $rows = $DB->get_records_sql("
            SELECT " . $DB->sql_substr('l.lessondate', 1, 7) . " AS oy,
                   COUNT(*) AS jami,
                   SUM(CASE WHEN r.attendance IN ('absent', 'excused') THEN 1 ELSE 0 END) AS yoq
              FROM {local_targetzenit_record} r
              JOIN {local_targetzenit_lesson} l ON l.id = r.lessonid
             WHERE r.userid = :u AND l.lessondate >= :a AND l.lessondate <= :b
          GROUP BY " . $DB->sql_substr('l.lessondate', 1, 7) . "
          ORDER BY 1", ['u' => $userid, 'a' => $start, 'b' => $end]);
        $out = [];
        foreach ($rows as $r) {
            $out[(string) $r->oy] = (int) $r->jami
                ? (int) round(($r->jami - $r->yoq) / $r->jami * 100) : 100;
        }
        return $out;
    }

    /** Bitta sanadagi uy vazifalari (sana filtri uchun). */
    public static function homework_on(int $userid, string $year, string $date): array {
        global $DB;
        $cids = self::courseids($userid, $year);
        if (!$cids) {
            return [];
        }
        list($in, $p) = $DB->get_in_or_equal($cids, SQL_PARAMS_NAMED);
        $p['uid'] = $userid;
        $p['d'] = $date;
        return array_values($DB->get_records_sql("
            SELECT l.id, l.courseid, l.lessondate, l.lessonno, l.topic, l.homework,
                   l.assigncmid, c.fullname AS coursename,
                   r.hwstatus, r.hwgrade, r.comment
              FROM {local_targetzenit_lesson} l
              JOIN {course} c ON c.id = l.courseid
         LEFT JOIN {local_targetzenit_record} r ON r.lessonid = l.id AND r.userid = :uid
             WHERE l.courseid $in AND l.lessondate = :d
               AND l.homework IS NOT NULL AND l.homework <> ''
          ORDER BY l.lessonno", $p));
    }

    /** O'quvchi yozilgan shu yilgi kurslar id'lari (idnumber <YIL>::...). */
    public static function courseids(int $userid, string $year): array {
        global $DB;
        return $DB->get_fieldset_sql("
            SELECT DISTINCT c.id
              FROM {course} c
              JOIN {enrol} e ON e.courseid = c.id
              JOIN {user_enrolments} ue ON ue.enrolid = e.id
             WHERE ue.userid = :uid AND ue.status = 0 AND c.idnumber LIKE :p",
            ['uid' => $userid, 'p' => $year . '::%']);
    }

    /**
     * Bir kundagi darslar — o'quvchining shu kungi para'lari, har biriga
     * o'z yozuvi (baho/davomat/uy vazifa) biriktirilgan.
     * @return stdClass[] lessonno bo'yicha tartibda
     */
    public static function kun(int $userid, string $year, string $date): array {
        global $DB;
        $cids = self::courseids($userid, $year);
        if (!$cids) {
            return [];
        }
        list($in, $p) = $DB->get_in_or_equal($cids, SQL_PARAMS_NAMED);
        $p['d'] = $date;
        $p['uid'] = $userid;
        $rows = $DB->get_records_sql("
            SELECT l.id, l.courseid, l.lessonno, l.topic, l.homework,
                   c.fullname AS coursename,
                   r.grade, r.attendance
              FROM {local_targetzenit_lesson} l
              JOIN {course} c ON c.id = l.courseid
         LEFT JOIN {local_targetzenit_record} r
                ON r.lessonid = l.id AND r.userid = :uid
             WHERE l.courseid $in AND l.lessondate = :d
          ORDER BY l.lessonno", $p);
        return array_values($rows);
    }

    /**
     * BUGUNGI DARSLAR — `_slot` (materiallashtirilgan jadval: kurs, o'qituvchi,
     * xona, vaqt + rejalashtirilgan MAVZU/KTP) ustida, o'quvchining o'z yozuvi
     * (fakt mavzu, uy vazifa, baho, davomat) bilan birlashtirilgan.
     *
     * `topic` = fakt (o'tilgan) mavzu bo'lsa o'sha, bo'lmasa reja (KTP) mavzusi.
     *
     * @return stdClass[] para bo'yicha tartibda
     */
    public static function bugun_darslar(int $userid, string $year, string $date): array {
        global $DB;
        $cids = self::courseids($userid, $year);
        if (!$cids) {
            return [];
        }
        list($in, $p) = $DB->get_in_or_equal($cids, SQL_PARAMS_NAMED);
        $p['y'] = $year; $p['d'] = $date; $p['uid'] = $userid;
        return array_values($DB->get_records_sql("
            SELECT s.id, s.courseid, s.lessonno, s.lessondate,
                   s.subjectname, s.room, s.starttime, s.endtime, s.teacheruserid,
                   COALESCE(NULLIF(l.topic, ''), s.mavzu) AS topic,
                   l.id AS lessonid, l.homework, r.grade, r.attendance
              FROM {local_targetzenit_slot} s
         LEFT JOIN {local_targetzenit_lesson} l
                ON l.courseid = s.courseid AND l.lessondate = s.lessondate
                   AND l.lessonno = s.lessonno
         LEFT JOIN {local_targetzenit_record} r
                ON r.lessonid = l.id AND r.userid = :uid
             WHERE s.academicyear = :y AND s.lessondate = :d AND s.courseid $in
          ORDER BY s.lessonno, s.starttime", $p));
    }

    /**
     * O'quvchining IMTIHON/YOZMA ISHLARI — Moodle `mod_quiz` + `mod_assign`
     * ustida (yangi tizim qurilmaydi). get_fast_modinfo o'quvchi KO'RA
     * OLADIGAN (availability/qamrov hisobga olingan) modullarni beradi; holat
     * va ball yadroning o'z jadvallaridan.
     *
     * @return stdClass[] yaqinroq sana oldinda
     */
    public static function exams(int $userid, string $year): array {
        global $DB;

        $cids = self::courseids($userid, $year);
        if (!$cids) {
            return [];
        }
        $out = [];
        foreach ($cids as $cid) {
            $modinfo = get_fast_modinfo((int) $cid, $userid);
            foreach (['quiz', 'assign'] as $mod) {
                foreach ($modinfo->get_instances_of($mod) as $cm) {
                    if (!$cm->uservisible) {
                        continue;
                    }
                    $inst = $DB->get_record($mod, ['id' => $cm->instance]);
                    if (!$inst) {
                        continue;
                    }
                    $o = (object) [
                        'cmid' => (int) $cm->id,
                        'mod' => $mod,
                        'name' => $cm->get_formatted_name(),
                        'coursename' => $modinfo->get_course()->fullname,
                        'url' => (new \moodle_url("/mod/$mod/view.php",
                            ['id' => $cm->id]))->out(false),
                        'max' => (float) $inst->grade,
                        'grade' => null,
                    ];
                    if ($mod === 'quiz') {
                        $o->open = (int) $inst->timeopen;
                        $o->close = (int) $inst->timeclose;
                        $att = $DB->count_records('quiz_attempts',
                            ['quiz' => $cm->instance, 'userid' => $userid,
                             'state' => 'finished']);
                        $g = $DB->get_field('quiz_grades', 'grade',
                            ['quiz' => $cm->instance, 'userid' => $userid],
                            IGNORE_MISSING);
                        $o->grade = ($g !== false) ? round((float) $g, 1) : null;
                        $o->status = ($g !== false) ? 'graded' : ($att ? 'done' : 'open');
                    } else {
                        $o->open = (int) $inst->allowsubmissionsfromdate;
                        $o->close = (int) $inst->duedate;
                        $sub = $DB->get_field('assign_submission', 'status',
                            ['assignment' => $cm->instance, 'userid' => $userid,
                             'latest' => 1], IGNORE_MISSING);
                        $g = $DB->get_field_sql(
                            "SELECT MAX(grade) FROM {assign_grades}
                              WHERE assignment = ? AND userid = ?",
                            [$cm->instance, $userid]);
                        $graded = ($g !== null && $g !== false && (float) $g >= 0);
                        $o->grade = $graded ? round((float) $g, 1) : null;
                        $o->status = $graded ? 'graded'
                            : ($sub === 'submitted' ? 'done' : 'open');
                    }
                    $out[] = $o;
                }
            }
        }
        usort($out, fn($a, $b) => (($b->open ?: $b->close) <=> ($a->open ?: $a->close)));
        return $out;
    }
}
