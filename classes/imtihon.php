<?php
// IMTIHON — o'qituvchi portalining imtihon moduli (IMTIHON_ARXITEKTURA.md).
//
// QAROR (0.2-tamoyil): yadro ustida qayta ixtiro YO'Q. Imtihon = Moodle
// `quiz` (Test, avto) yoki `assign` (Yozma ish, qo'lda). Ro'yxat, holat,
// sanoqlar — hammasi `topshiriq` backendidan qayta ishlatiladi; bu klass
// faqat IMTIHON ramkasini qo'shadi (tur: test/yozma, holat: qoralama…tugagan).

namespace local_targetzenit;

defined('MOODLE_INTERNAL') || die();

class imtihon {

    /**
     * O'qituvchining imtihonlari (quiz + assign), muddat bo'yicha kamayishda.
     * Har qator `topshiriq::royxat()` shaklida + qo'shimcha: `tur`, `holat`,
     * `holatkey` (til kaliti).
     *
     * @param int $userid o'qituvchi
     * @param array|null $courseids NULL = o'z kurslari; aks holda berilgani
     *        (koordinator butun maktabni ko'radi)
     */
    public static function royxat(int $userid, ?array $courseids = null): array {
        if ($courseids === null) {
            $courseids = topshiriq::mening_kurslarim($userid);
        }
        if (!$courseids) {
            return [];
        }
        return self::boyit(topshiriq::royxat(null, $courseids));
    }

    /**
     * BUTUN MAKTAB imtihonlari (quiz + assign) — koordinator (`manageexams`)
     * qamrovi: kurs bo'yicha filtrsiz, sayt kursidan tashqari hammasi.
     * Chaqiruvchi ruxsatni O'ZI tekshiradi (sahifa darajasida).
     */
    public static function royxat_maktab(): array {
        return self::boyit(topshiriq::royxat(null, null));
    }

    /** Qatorlarga imtihon ramkasini qo'shadi: tur, nizom tegi, holat. */
    protected static function boyit(array $rows): array {
        global $DB;
        // UY VAZIFA IMTIHON EMAS (2026-12-24 shikoyati: «Uy vazifa — 18.12»
        // lar imtihonlar ro'yxatini bosib ketdi): dars kokpitidan yaratilgan
        // assign (_lesson.assigncmid) bu bo'limga tushmaydi — uning joyi
        // jurnal/dars oqimi. topshiriq::royxat shu belgini `uyvazifa` deb
        // qaytaradi.
        $rows = array_values(array_filter($rows, fn($r) => empty($r->uyvazifa)));
        // Nizom bog'lanishlari (BSB/CHSB/LI tegi) — bitta so'rovda.
        $nizom = [];
        if ($rows) {
            list($in, $p) = $DB->get_in_or_equal(
                array_map(fn($r) => (int) $r->cmid, $rows), SQL_PARAMS_NAMED);
            $nizom = $DB->get_records_sql("
                SELECT i.cmid, e.turi
                  FROM {local_targetzenit_imtihon} i
                  JOIN {local_targetzenit_exam} e ON e.id = i.examid
                 WHERE i.cmid $in", $p);
        }
        foreach ($rows as $r) {
            $r->tur = ($r->turi === 'quiz') ? 'test' : 'yozma';
            $r->nizom = isset($nizom[(int) $r->cmid]) ? (string) $nizom[(int) $r->cmid]->turi : '';
            list($r->holat, $r->holatkey) = self::holat($r);
        }
        return $rows;
    }

    /**
     * Imtihonni KIM YARATGANINI aniqlaydi: [cmid => ism-familiya].
     *
     * Yaratuvchi uch manbadan birida bo'ladi (ishonchlilik tartibida):
     *   1. `_imtihon.egauserid` — portal sehrgarida nizomga ulab yaratilgan;
     *   2. `_enexam.egauserid` — ingliz tili (IELTS pleyer) imtihoni;
     *   3. yadro jurnali (`logstore_standard_log`, course_module_created).
     * KURS O'QITUVCHISI ATAYLAB FALLBACK EMAS: koordinator boshqa o'qituvchining
     * kursida imtihon yaratishi mumkin — kurs egasini «yaratuvchi» deb
     * ko'rsatish yolg'on attributsiya bo'lardi. Topilmasa bo'sh qoladi.
     *
     * @param array $rows royxat()/royxat_maktab() qatorlari
     */
    public static function yaratuvchilar(array $rows): array {
        global $DB;
        $cmids = array_map(fn($r) => (int) $r->cmid, $rows);
        if (!$cmids) {
            return [];
        }
        $out = [];
        list($in, $p) = $DB->get_in_or_equal($cmids, SQL_PARAMS_NAMED);

        // 3-manba birinchi yoziladi — keyingilari (aniqrog'i) ustidan bosadi.
        // recordset: bitta cmid'da bir nechta yozuv bo'lishi mumkin (restore/
        // nusxa) — get_records_sql'ning «unique first column» shikoyatisiz.
        $rs = $DB->get_recordset_sql("
            SELECT l.id, l.objectid AS cmid, u.firstname, u.lastname
              FROM {logstore_standard_log} l
              JOIN {user} u ON u.id = l.userid
             WHERE l.eventname = :ev AND l.objectid $in
          ORDER BY l.id",
            $p + ['ev' => '\\core\\event\\course_module_created']);
        foreach ($rs as $r) {
            $out[(int) $r->cmid] = dashboard::ism($r->firstname, $r->lastname);
        }
        $rs->close();
        foreach ($DB->get_records_sql("
            SELECT e.cmid, u.firstname, u.lastname
              FROM {local_targetzenit_enexam} e
              JOIN {user} u ON u.id = e.egauserid
             WHERE e.cmid > 0 AND e.cmid $in", $p) as $r) {
            $out[(int) $r->cmid] = dashboard::ism($r->firstname, $r->lastname);
        }
        foreach ($DB->get_records_sql("
            SELECT i.cmid, u.firstname, u.lastname
              FROM {local_targetzenit_imtihon} i
              JOIN {user} u ON u.id = i.egauserid
             WHERE i.cmid $in", $p) as $r) {
            $out[(int) $r->cmid] = dashboard::ism($r->firstname, $r->lastname);
        }
        return $out;
    }

    /**
     * Imtihon holati: [kalit, til_kaliti].
     *   draft  — yashirin / tayyorlanmoqda (ko'rinmaydigan modul)
     *   plan   — rejalashtirilgan (hali ochilmagan)
     *   live   — faol (o'quvchilar topshirmoqda)
     *   grade  — baholanmoqda (muddat o'tgan, baholanmagan ish bor)
     *   closed — tugagan (hammasi baholangan yoki baholanmaydigan)
     */
    public static function holat(\stdClass $r): array {
        $now = time();
        if (empty($r->visible)) {
            return ['draft', 'im_st_draft'];
        }
        $ochilish = (int) $r->ochilish;
        $muddat = (int) $r->duedate;
        if ($ochilish && $now < $ochilish) {
            return ['plan', 'im_st_plan'];
        }
        if ($muddat && $now > $muddat) {
            if ((int) $r->topshirgan > 0 && (int) $r->baholangan < (int) $r->topshirgan) {
                return ['grade', 'im_st_grade'];
            }
            return ['closed', 'im_st_closed'];
        }
        return ['live', 'im_st_live'];
    }

    /**
     * Holatga mos amal: [til_kaliti, moodle_url, asosiymi].
     * draft→tahrir(sozlama) · plan→ko'rish · live→kuzatish · grade→baholash ·
     * closed→natijalar.
     */
    public static function amal(\stdClass $r): array {
        switch ($r->holat) {
            case 'draft':
                return ['im_amal_edit', topshiriq::sozlama_url((int) $r->cmid), false];
            case 'plan':
                return ['im_amal_open', topshiriq::ochish_url($r), false];
            case 'live':
                return ['im_amal_watch', topshiriq::ochish_url($r), false];
            case 'grade':
                return ['im_amal_grade',
                    new \moodle_url('/local/targetzenit/imtihon_baho.php', ['cmid' => (int) $r->cmid]),
                    true];
            case 'closed':
            default:
                return ['im_amal_results',
                    new \moodle_url('/local/targetzenit/imtihon_baho.php', ['cmid' => (int) $r->cmid]),
                    false];
        }
    }

    /**
     * Imtihon (quiz yoki assign) YARATADI — Moodle `create_module` orqali
     * (homework.php va quiz generator naqshi). BARCHA mexanika yadroda.
     *
     * @param array $d sehrgar ma'lumoti: oila(test|yozma), courseid, name,
     *        timeopen, duration_min | duedate, attempts, shuffle, review,
     *        behaviour, password, subnet, securewindow, grade, subfile, subtext, blind
     * @return \stdClass|null yaratilgan modul (coursemodule bor) yoki null
     */
    public static function yarat(array $d): ?\stdClass {
        global $CFG;
        require_once($CFG->dirroot . '/course/lib.php');

        $test = ($d['oila'] ?? 'test') === 'test';
        $info = new \stdClass();
        $info->course = (int) $d['courseid'];
        $info->section = 0;
        $info->visible = 1;
        $info->name = \core_text::substr(trim((string) ($d['name'] ?? '')), 0, 255);
        if ($info->name === '') {
            $info->name = get_string('im_nav', 'local_targetzenit');
        }
        $info->intro = '';
        $info->introformat = FORMAT_HTML;
        $info->cmidnumber = '';   // modlib notice bermasin (ixtiyoriy idnumber)
        // create_module MAJBURIY talab qiladi (FEATURE_MOD_INTRO): editor massivi.
        $info->introeditor = ['text' => '', 'format' => FORMAT_HTML, 'itemid' => 0];

        if ($test) {
            $info->modulename = 'quiz';
            $dur = max(0, (int) ($d['duration_min'] ?? 0)) * 60;
            $info->timeopen = (int) ($d['timeopen'] ?? 0);
            $info->timeclose = ($info->timeopen && $dur) ? $info->timeopen + $dur + 900 : 0;
            $info->timelimit = $dur;
            $info->overduehandling = 'autosubmit';
            $info->graceperiod = 0;
            $info->preferredbehaviour = (string) ($d['behaviour'] ?? 'deferredfeedback');
            $info->canredoquestions = 0;
            $info->attempts = max(0, (int) ($d['attempts'] ?? 1));
            $info->attemptonlast = 0;
            $info->grademethod = 1;              // QUIZ_GRADEHIGHEST
            $info->decimalpoints = 2;
            $info->questiondecimalpoints = -1;
            self::quiz_review($info, (string) ($d['review'] ?? 'closed'));
            $info->questionsperpage = 1;
            $info->navmethod = 'free';
            $info->shuffleanswers = !empty($d['shuffle']) ? 1 : 0;
            $info->sumgrades = 0;
            $info->grade = (float) ($d['grade'] ?? 100);
            $info->quizpassword = (string) ($d['password'] ?? '');
            $info->subnet = (string) ($d['subnet'] ?? '');          // faqat sinf IP/tarmog'i
            $info->browsersecurity = '';
            // SEB (Safe Exam Browser): 4 = CLIENT_CONFIG — SEB talab qilinadi,
            // qo'shimcha config kerak emas. O'qituvchida SEB ruxsati bo'lmasa
            // yadro jim o'tkazib yuboradi (xato bermaydi).
            $info->seb_requiresafeexambrowser = !empty($d['seb']) ? 4 : 0;
            // Offline (Moodle mobil ilova) — SEB bilan birga EMAS.
            $info->allowofflineattempts = (!empty($d['offline']) && empty($d['seb'])) ? 1 : 0;
            $info->delay1 = 0;
            $info->delay2 = 0;
            $info->showuserpicture = 0;
            $info->showblocks = 0;
            $info->timecreated = time();
            $info->timemodified = time();
        } else {
            $info->modulename = 'assign';
            $info->duedate = (int) ($d['duedate'] ?? 0);
            $info->allowsubmissionsfromdate = (int) ($d['timeopen'] ?? 0);
            $info->cutoffdate = 0;
            $info->gradingduedate = 0;
            $info->timelimit = 0;
            $info->grade = (float) ($d['grade'] ?? 100);
            $info->submissiondrafts = 0;
            $info->requiresubmissionstatement = 0;
            $info->sendnotifications = 0;
            $info->sendlatenotifications = 0;
            $info->sendstudentnotifications = 1;
            $info->teamsubmission = 0;
            $info->requireallteammemberssubmit = 0;
            $info->teamsubmissiongroupingid = 0;
            $info->blindmarking = !empty($d['blind']) ? 1 : 0;
            $info->hidegrader = 0;
            $info->markingworkflow = 0;
            $info->markingallocation = 0;
            $info->markinganonymous = 0;
            $info->attemptreopenmethod = 'none';
            $info->maxattempts = -1;
            $info->completionsubmit = 0;
            $info->preventsubmissionnotingroup = 0;
            $info->activityeditor = ['text' => '', 'format' => FORMAT_HTML, 'itemid' => 0];
            $info->assignsubmission_onlinetext_enabled = !empty($d['subtext']) ? 1 : 0;
            $info->assignsubmission_onlinetext_wordlimitenabled = 0;
            $info->assignsubmission_onlinetext_wordlimit = 0;
            $info->assignsubmission_file_enabled = empty($d['subfile']) ? 0 : 1;
            $info->assignsubmission_file_maxfiles = 3;
            $info->assignsubmission_file_maxsizebytes = 0;
            $info->assignsubmission_file_filetypes = '';
            $info->assignsubmission_comments_enabled = 0;
            $info->assignfeedback_comments_enabled = 1;
            $info->assignfeedback_comments_commentinline = 0;
            $info->assignfeedback_file_enabled = 1;
            $info->assignfeedback_editpdf_enabled = 1;   // PDF ustiga belgi (editpdf)
        }

        try {
            return create_module($info);
        } catch (\Throwable $e) {
            self::$xato = $e->getMessage();
            debugging('local_targetzenit imtihon yaratilmadi: ' . $e->getMessage(),
                DEBUG_DEVELOPER);
            return null;
        }
    }

    /** Oxirgi yaratishdagi xato matni (tashxis uchun). */
    public static $xato = '';

    /**
     * Quiz «ko'rib chiqish» profilini flat maydonlarga yoyadi (generator shakli).
     *   during     — mashq: har bosqichda hammasi ko'rinadi
     *   marksonly  — faqat ball, yopilgach
     *   closed     — IMTIHON standarti: yopilgach to'liq (javob+izoh)
     */
    protected static function quiz_review(\stdClass $info, string $profil): void {
        $fields = ['attempt', 'correctness', 'maxmarks', 'marks', 'specificfeedback',
                   'generalfeedback', 'rightanswer', 'overallfeedback'];
        $stages = ['during', 'immediately', 'open', 'closed'];
        foreach ($stages as $st) {
            foreach ($fields as $f) {
                $info->{$f . $st} = 0;
            }
        }
        if ($profil === 'during') {
            foreach ($stages as $st) {
                foreach ($fields as $f) {
                    $info->{$f . $st} = 1;
                }
            }
        } else if ($profil === 'marksonly') {
            $info->attemptclosed = 1;
            $info->marksclosed = 1;
            $info->maxmarksclosed = 1;
            $info->overallfeedbackclosed = 1;
        } else {   // closed
            foreach ($fields as $f) {
                $info->{$f . 'closed'} = 1;
            }
        }
    }

    /** Ro'yxat statistikasi: [faol, baholanmoqda, bu_hafta]. */
    public static function stat(array $rows): array {
        $now = time();
        $hafta = $now + 7 * 86400;
        $faol = $grade = $buhafta = 0;
        foreach ($rows as $r) {
            if ($r->holat === 'live') {
                $faol++;
            }
            if ($r->holat === 'grade') {
                $grade++;
            }
            $sana = (int) $r->ochilish ?: (int) $r->duedate;
            if ($sana >= $now && $sana <= $hafta) {
                $buhafta++;
            }
        }
        return [$faol, $grade, $buhafta];
    }

    // ======================================================= NIZOM BOG'LANISHI

    /** Bog'lanish yozuvi (cmid bo'yicha) yoki null. */
    public static function nizom_link(int $cmid): ?\stdClass {
        global $DB;
        $r = $DB->get_record('local_targetzenit_imtihon', ['cmid' => $cmid]);
        return $r ?: null;
    }

    /**
     * Imtihonni nizom (_exam) ga bog'laydi: o'qituvchining O'Z kursi uchun
     * _exam + bitta sitting yaratadi va _imtihon bog'lanishini yozadi.
     * exam::save KOORDINATOR ruxsatini talab qiladi — shuning uchun bu yerda
     * to'g'ridan-to'g'ri (lekin FAQAT o'z kursida, teach ruxsati bilan).
     *
     * @return array|null ['examid','sittingid'] yoki null
     */
    public static function nizom_yarat(int $cmid, string $turi, string $termname, int $userid): ?array {
        global $DB;
        if (!in_array($turi, ['BSB', 'CHSB', 'LI'], true)) {
            return null;
        }
        $cm = get_coursemodule_from_id('', $cmid, 0, false, IGNORE_MISSING);
        if (!$cm) {
            return null;
        }
        $ctx = \context_course::instance((int) $cm->course, IGNORE_MISSING);
        if (!$ctx || !has_capability('local/targetzenit:teach', $ctx, $userid)) {
            return null;
        }
        $course = $DB->get_record('course', ['id' => $cm->course], 'id, idnumber, fullname');
        $q = explode('::', (string) ($course->idnumber ?? ''));
        $year = trim($q[0] ?? '');
        $groupname = trim($q[1] ?? '');
        $subjectkey = trim($q[2] ?? '');
        if ($year === '' || $subjectkey === '') {
            return null;   // idnumber Frappe formatida emas — nizomga ulab bo'lmaydi
        }
        $gradelevel = exam::daraja($groupname);

        // Modul bahosining maksimali = _exam maxscore (shkala moslashsin).
        $modmax = (int) $DB->get_field($cm->modname, 'grade', ['id' => $cm->instance]);
        if ($modmax <= 0) {
            $modmax = 100;
        }

        $examid = (int) $DB->insert_record('local_targetzenit_exam', (object) [
            'turi' => $turi,
            'academicyear' => $year,
            'termname' => $termname,
            'subjectkey' => $subjectkey,
            'gradelevel' => $gradelevel,
            'name' => \core_text::substr((string) $cm->name, 0, 255),
            'shakli' => $cm->modname === 'quiz' ? 'onlayn' : 'qogoz',
            'examdate' => date('Y-m-d'),
            'starttime' => null,
            'room' => null,
            'duration' => 45,
            'maxscore' => max(1, $modmax),
            'randomcount' => 0,
            'retro' => 0,
            'status' => 'tasdiqlangan',
            'createdby' => $userid,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
        $sittingid = (int) $DB->insert_record('local_targetzenit_exam_sitting', (object) [
            'examid' => $examid,
            'courseid' => (int) $cm->course,
            'groupkey' => $groupname,
            'groupname' => $groupname,
            'examdate' => date('Y-m-d'),
            'starttime' => null,
            'room' => null,
            'quizcmid' => $cm->modname === 'quiz' ? $cmid : null,
            'status' => 'otkazildi',
            'timegenerated' => time(),
        ]);
        $DB->insert_record('local_targetzenit_imtihon', (object) [
            'cmid' => $cmid,
            'moduli' => $cm->modname,
            'examid' => $examid,
            'sittingid' => $sittingid,
            'egauserid' => $userid,
            'timecreated' => time(),
        ]);
        return ['examid' => $examid, 'sittingid' => $sittingid];
    }

    /**
     * Moodle modul baholarini nizom _exam_result ga IMPORT qiladi (tekshirilgan
     * exam::result_save orqali) va har o'quvchi uchun chorak balini qayta
     * hisoblaydi. O'qituvchi Moodle'da baholagach bir tugma bilan chaqiradi.
     *
     * @return array ['n' => yozildi, 'jami' => baholangan, 'xato' => kod|'']
     */
    public static function import_ballar(int $cmid, int $userid): array {
        global $DB;
        $link = self::nizom_link($cmid);
        if (!$link) {
            return ['n' => 0, 'jami' => 0, 'xato' => 'nolink'];
        }
        $exam = exam::get((int) $link->examid);
        $sitting = $DB->get_record('local_targetzenit_exam_sitting', ['id' => $link->sittingid]);
        if (!$exam || !$sitting) {
            return ['n' => 0, 'jami' => 0, 'xato' => 'noexam'];
        }
        $cm = get_coursemodule_from_id('', $cmid, 0, false, IGNORE_MISSING);
        if (!$cm) {
            return ['n' => 0, 'jami' => 0, 'xato' => 'nocm'];
        }

        if ($cm->modname === 'quiz') {
            $rows = $DB->get_records_sql(
                "SELECT userid, grade FROM {quiz_grades}
                  WHERE quiz = :q AND grade IS NOT NULL", ['q' => $cm->instance]);
        } else {
            $rows = $DB->get_records_sql(
                "SELECT userid, MAX(grade) AS grade FROM {assign_grades}
                  WHERE assignment = :a AND grade IS NOT NULL AND grade >= 0
               GROUP BY userid", ['a' => $cm->instance]);
        }
        $modmax = (float) $DB->get_field($cm->modname, 'grade', ['id' => $cm->instance]);
        if ($modmax <= 0) {
            $modmax = (float) max(1, (int) $exam->maxscore);
        }

        $n = 0;
        foreach ($rows as $r) {
            $raw = round((float) $r->grade / $modmax * (int) $exam->maxscore, 2);
            try {
                exam::result_save((int) $link->sittingid, (int) $r->userid, $raw);
                exam::term_score_save((int) $r->userid, (int) $sitting->courseid,
                    (string) $exam->academicyear, (string) $exam->termname);
                $n++;
            } catch (\Throwable $e) {
                // Kursga yozilmagan / ruxsat yo'q — o'tkazib yuboramiz.
                debugging('imtihon import: ' . $e->getMessage(), DEBUG_DEVELOPER);
            }
        }
        return ['n' => $n, 'jami' => count($rows), 'xato' => ''];
    }

    /**
     * PAPER (qog'oz) imtihon YARATADI — Moodle moduli YO'Q. Faqat nizom
     * _exam (shakli=qogoz) + _sitting (quizcmid=NULL). Baho qo'lda kiritiladi
     * (imtihon_paper.php) va exam::result_save/term_score_save bilan chorakka
     * o'tadi. Savol bosqichi yo'q.
     *
     * @param array $d courseid, name, turi(BSB|CHSB|LI), termname, maxscore, examdate
     * @return array|null ['examid','sittingid','courseid'] yoki null ($xato bilan)
     */
    public static function yarat_paper(array $d, int $userid): ?array {
        global $DB;
        $turi = (string) ($d['turi'] ?? '');
        if (!in_array($turi, ['BSB', 'CHSB', 'LI'], true)) {
            self::$xato = 'turi'; return null;
        }
        $courseid = (int) ($d['courseid'] ?? 0);
        $course = $DB->get_record('course', ['id' => $courseid], 'id, idnumber, fullname');
        if (!$course) {
            self::$xato = 'nocourse'; return null;
        }
        $ctx = \context_course::instance($courseid, IGNORE_MISSING);
        if (!$ctx || !has_capability('local/targetzenit:teach', $ctx, $userid)) {
            self::$xato = 'noperm'; return null;
        }
        $q = explode('::', (string) ($course->idnumber ?? ''));
        $year = trim($q[0] ?? '');
        $groupname = trim($q[1] ?? '');
        $subjectkey = trim($q[2] ?? '');
        if ($year === '' || $subjectkey === '') {
            self::$xato = 'idnumber'; return null;
        }
        $examdate = !empty($d['examdate']) ? date('Y-m-d', (int) $d['examdate']) : date('Y-m-d');
        $maxscore = max(1, (int) ($d['maxscore'] ?? 100));
        $name = \core_text::substr(trim((string) ($d['name'] ?? '')), 0, 255);
        if ($name === '') {
            $name = get_string('im_type_paper_f', 'local_targetzenit');
        }

        $examid = (int) $DB->insert_record('local_targetzenit_exam', (object) [
            'turi' => $turi,
            'academicyear' => $year,
            'termname' => (string) ($d['termname'] ?? ''),
            'subjectkey' => $subjectkey,
            'gradelevel' => exam::daraja($groupname),
            'name' => $name,
            'shakli' => 'qogoz',
            'examdate' => $examdate,
            'starttime' => null,
            'room' => null,
            'duration' => 45,
            'maxscore' => $maxscore,
            'randomcount' => 0,
            'retro' => 0,
            'status' => 'tasdiqlangan',
            'createdby' => $userid,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
        $sittingid = (int) $DB->insert_record('local_targetzenit_exam_sitting', (object) [
            'examid' => $examid,
            'courseid' => $courseid,
            'groupkey' => $groupname,
            'groupname' => $groupname,
            'examdate' => $examdate,
            'starttime' => null,
            'room' => null,
            'quizcmid' => null,
            'status' => 'otkazildi',
            'timegenerated' => time(),
        ]);
        return ['examid' => $examid, 'sittingid' => $sittingid, 'courseid' => $courseid];
    }

    /**
     * O'qituvchining PAPER (qog'oz) imtihonlari — Moodle moduli yo'q, shuning
     * uchun royxat() (cmid asosida) ularni ko'rsatmaydi; alohida olinadi.
     */
    public static function paper_royxat(int $userid, bool $hammasi = false): array {
        global $DB;
        $shart = '';
        $p = [];
        if (!$hammasi) {
            $courseids = topshiriq::mening_kurslarim($userid);
            if (!$courseids) {
                return [];
            }
            list($in, $p) = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED);
            $shart = " AND s.courseid $in";
        }
        // `yaratuvchi` shu yerda qo'shiladi: paper imtihonda yaratgan odam
        // `createdby` da aniq saqlanadi (koordinator ro'yxati va Excel uchun).
        return $DB->get_records_sql("
            SELECT s.id AS sittingid, s.courseid, s.groupname, e.id AS examid,
                   e.name, e.turi, e.termname, e.maxscore, e.examdate, e.createdby,
                   u.firstname AS yfirstname, u.lastname AS ylastname,
                   c.idnumber AS courseidnumber, c.fullname AS coursefullname,
                   (SELECT COUNT(*) FROM {local_targetzenit_exam_result} r
                     WHERE r.sittingid = s.id AND r.score IS NOT NULL) AS baholangan
              FROM {local_targetzenit_exam_sitting} s
              JOIN {local_targetzenit_exam} e ON e.id = s.examid
              JOIN {course} c ON c.id = s.courseid
         LEFT JOIN {user} u ON u.id = e.createdby
             WHERE e.shakli = 'qogoz' AND s.quizcmid IS NULL $shart
          ORDER BY e.examdate DESC, e.id DESC", $p);
    }

    /**
     * Moodle modul (quiz/assign) imtihonini boshqarish huquqi: admin/koordinator
     * (manageexams) YOKI shu kursda dars beruvchi o'qituvchi (o'ziniki).
     * DIQQAT: bu KO'RISH/TAHRIR huquqi — O'CHIRISH alohida (modul_ochira_oladi).
     */
    public static function modul_boshqara(int $courseid, int $userid): bool {
        if (has_capability('local/targetzenit:manageexams', \context_system::instance(), $userid)) {
            return true;
        }
        $ctx = \context_course::instance($courseid, IGNORE_MISSING);
        return $ctx && has_capability('local/targetzenit:teach', $ctx, $userid);
    }

    /**
     * Moodle modul imtihonini O'CHIRISH huquqi (foydalanuvchi qarori,
     * 2026-12-24): KOORDINATOR (manageexams) HECH QACHON O'CHIRA OLMAYDI —
     * hatto o'zi dars beradigan kursda ham; qolganlardan faqat sayt admini
     * yoki shu kursning o'z o'qituvchisi (unga 3+ topshirgan qulfi amal
     * qiladi). Koordinator butun maktabni ko'radi — bitta noto'g'ri bosish
     * begona o'qituvchining imtihonini natijalari bilan yo'q qilardi.
     */
    public static function modul_ochira_oladi(int $courseid, int $userid): bool {
        if (is_siteadmin($userid)) {
            return true;
        }
        if (has_capability('local/targetzenit:manageexams',
                \context_system::instance(), $userid)) {
            return false;   // koordinator — o'chirish faqat adminda
        }
        $ctx = \context_course::instance($courseid, IGNORE_MISSING);
        return $ctx && has_capability('local/targetzenit:teach', $ctx, $userid);
    }

    /** Imtihonni topshirgan o'quvchilar soni (quiz: finished; assign: submitted). */
    public static function topshirganlar_soni(\stdClass $cm): int {
        global $DB;
        if ($cm->modname === 'quiz') {
            return (int) $DB->count_records_sql(
                "SELECT COUNT(DISTINCT userid) FROM {quiz_attempts}
                  WHERE quiz = ? AND state = 'finished' AND preview = 0",
                [(int) $cm->instance]);
        }
        if ($cm->modname === 'assign') {
            return (int) $DB->count_records_sql(
                "SELECT COUNT(DISTINCT userid) FROM {assign_submission}
                  WHERE assignment = ? AND status = 'submitted' AND latest = 1",
                [(int) $cm->instance]);
        }
        return 0;
    }

    /**
     * Moodle modul imtihonini O'CHIRADI: nizom bog'lanishini (agar bor bo'lsa)
     * tozalaydi + chorak balini qayta hisoblaydi, so'ng `course_delete_module`
     * bilan modulni (quiz/assign) va uning barcha ma'lumotini o'chiradi.
     */
    public static function modul_ochir(int $cmid, int $userid): bool {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/course/lib.php');

        $cm = get_coursemodule_from_id('', $cmid, 0, false, IGNORE_MISSING);
        if (!$cm) {
            return false;
        }
        // O'chirish — modul_boshqara EMAS: koordinatorga o'chirish YO'Q
        // (faqat admin yoki kursning o'z o'qituvchisi). Server-tomon tekshiruv.
        if (!self::modul_ochira_oladi((int) $cm->course, $userid)) {
            self::$xato = 'noperm';
            return false;
        }
        // 3 TADAN KO'P o'quvchi topshirgan imtihonni FAQAT SAYT ADMINI o'chira
        // oladi (foydalanuvchi qoidasi, 2026-12-19): o'qituvchi/koordinator
        // natijalarni bilmasdan yo'q qilib yubormasin. Bu SERVER-tomon tekshiruv —
        // tugmani aylanib o'tib ham bo'lmaydi.
        if (!is_siteadmin($userid) && self::topshirganlar_soni($cm) > 3) {
            self::$xato = 'qulf';
            return false;
        }
        // Nizom bog'lanishi — tozalash + ta'sirlangan o'quvchilar chorak qayta hisob.
        $link = self::nizom_link($cmid);
        if ($link) {
            $exam = exam::get((int) $link->examid);
            $studentids = $DB->get_fieldset_select('local_targetzenit_exam_result',
                'studentid', 'sittingid = :s', ['s' => $link->sittingid]);
            $DB->delete_records('local_targetzenit_exam_result', ['sittingid' => $link->sittingid]);
            $DB->delete_records('local_targetzenit_exam_sitting', ['id' => $link->sittingid]);
            $DB->delete_records('local_targetzenit_imtihon', ['cmid' => $cmid]);
            if ($exam && !$DB->record_exists('local_targetzenit_exam_sitting', ['examid' => $exam->id])) {
                $DB->delete_records('local_targetzenit_exam', ['id' => $exam->id]);
            }
            if ($exam) {
                foreach (array_unique(array_map('intval', $studentids)) as $sid) {
                    try {
                        exam::term_score_save($sid, (int) $cm->course,
                            (string) $exam->academicyear, (string) $exam->termname);
                    } catch (\Throwable $e) {
                        debugging('modul_ochir term: ' . $e->getMessage(), DEBUG_DEVELOPER);
                    }
                }
            }
        }
        try {
            course_delete_module($cmid);
        } catch (\Throwable $e) {
            self::$xato = $e->getMessage();
            return false;
        }
        return true;
    }

    /**
     * Paper imtihonni boshqarish huquqi: admin/koordinator (manageexams) YOKI
     * imtihonni yaratgan o'qituvchi.
     * DIQQAT: bu TAHRIR huquqi — O'CHIRISH alohida (paper_ochira_oladi).
     */
    public static function paper_boshqara(\stdClass $exam, int $userid): bool {
        if (has_capability('local/targetzenit:manageexams', \context_system::instance(), $userid)) {
            return true;
        }
        return (int) $exam->createdby === $userid;
    }

    /**
     * Paper imtihonni O'CHIRISH huquqi (foydalanuvchi qarori, 2026-12-24):
     * koordinator (manageexams) O'CHIRA OLMAYDI — o'zi yaratganini ham;
     * faqat sayt admini yoki (koordinator bo'lmagan) yaratuvchi o'qituvchi.
     */
    public static function paper_ochira_oladi(\stdClass $exam, int $userid): bool {
        if (is_siteadmin($userid)) {
            return true;
        }
        if (has_capability('local/targetzenit:manageexams',
                \context_system::instance(), $userid)) {
            return false;   // koordinator — o'chirish faqat adminda
        }
        return (int) $exam->createdby === $userid;
    }

    /**
     * Paper imtihonni O'CHIRADI — natijalar + sitting + exam. So'ng ta'sirlangan
     * o'quvchilarning chorak bali qayta hisoblanadi (imtihonsiz).
     */
    public static function paper_ochir(int $sittingid, int $userid): bool {
        global $DB;
        $sitting = $DB->get_record('local_targetzenit_exam_sitting', ['id' => $sittingid]);
        if (!$sitting || $sitting->quizcmid !== null) {
            return false;    // faqat paper (quizcmid=NULL)
        }
        $exam = exam::get((int) $sitting->examid);
        if (!$exam || !self::paper_ochira_oladi($exam, $userid)) {
            return false;
        }
        // Ta'sirlangan o'quvchilar — qayta hisoblash uchun.
        $studentids = $DB->get_fieldset_select('local_targetzenit_exam_result',
            'studentid', 'sittingid = :s', ['s' => $sittingid]);

        $DB->delete_records('local_targetzenit_exam_result', ['sittingid' => $sittingid]);
        $DB->delete_records('local_targetzenit_exam_sitting', ['id' => $sittingid]);
        // Imtihonning boshqa sitting'i yo'q bo'lsa — examni ham o'chiramiz.
        if (!$DB->record_exists('local_targetzenit_exam_sitting', ['examid' => $exam->id])) {
            $DB->delete_records('local_targetzenit_exam', ['id' => $exam->id]);
        }
        foreach (array_unique(array_map('intval', $studentids)) as $sid) {
            try {
                exam::term_score_save($sid, (int) $sitting->courseid,
                    (string) $exam->academicyear, (string) $exam->termname);
            } catch (\Throwable $e) {
                debugging('paper_ochir term: ' . $e->getMessage(), DEBUG_DEVELOPER);
            }
        }
        return true;
    }

    /**
     * Paper imtihon maydonlarini (nom, turi, maxscore, chorak, sana) yangilaydi
     * va ta'sirlangan o'quvchilar chorak balini qayta hisoblaydi.
     */
    public static function paper_update(int $sittingid, array $d, int $userid): bool {
        global $DB;
        $sitting = $DB->get_record('local_targetzenit_exam_sitting', ['id' => $sittingid]);
        if (!$sitting || $sitting->quizcmid !== null) {
            return false;
        }
        $exam = exam::get((int) $sitting->examid);
        if (!$exam || !self::paper_boshqara($exam, $userid)) {
            return false;
        }
        $turi = (string) ($d['turi'] ?? $exam->turi);
        if (!in_array($turi, ['BSB', 'CHSB', 'LI'], true)) {
            $turi = $exam->turi;
        }
        $eskitermname = (string) $exam->termname;
        $yangi = [
            'id' => (int) $exam->id,
            'name' => \core_text::substr(trim((string) ($d['name'] ?? $exam->name)), 0, 255),
            'turi' => $turi,
            'maxscore' => max(1, (int) ($d['maxscore'] ?? $exam->maxscore)),
            'termname' => trim((string) ($d['termname'] ?? $exam->termname)) ?: $exam->termname,
            'examdate' => !empty($d['examdate']) ? date('Y-m-d', (int) $d['examdate']) : $exam->examdate,
            'timemodified' => time(),
        ];
        $DB->update_record('local_targetzenit_exam', (object) $yangi);
        $DB->set_field('local_targetzenit_exam_sitting', 'examdate',
            $yangi['examdate'], ['id' => $sittingid]);

        // Chorakni qayta hisoblash — eski va yangi chorak uchun ham.
        $studentids = $DB->get_fieldset_select('local_targetzenit_exam_result',
            'studentid', 'sittingid = :s', ['s' => $sittingid]);
        foreach (array_unique(array_map('intval', $studentids)) as $sid) {
            foreach (array_unique([$eskitermname, $yangi['termname']]) as $tn) {
                try {
                    exam::term_score_save($sid, (int) $sitting->courseid,
                        (string) $exam->academicyear, (string) $tn);
                } catch (\Throwable $e) {
                    debugging('paper_update term: ' . $e->getMessage(), DEBUG_DEVELOPER);
                }
            }
        }
        return true;
    }

    // ================================== O'QUVCHI KESIMI (koordinator ko'rinishi)
    // «Guruhni tanla -> o'quvchini tanla -> barcha fanlardan imtihon ballari
    // bitta jadvalda» (foydalanuvchi talabi, 2026-12-24). imtihon_oquvchi.php.

    /** Joriy yil guruhlari (kurs `yil::guruh::fan` idnumber'laridan). */
    public static function guruhlar(string $yil): array {
        $out = [];
        foreach (exam::kurs_guruhlari($yil) as $q) {
            $out[$q['guruh']] = $q['guruh'];
        }
        \core_collator::asort($out);
        return $out;
    }

    /** Guruh o'quvchilari (student roli bo'yicha): [userid => user obj]. */
    public static function guruh_oquvchilari(string $yil, string $guruh): array {
        global $DB;
        $naqsh = $DB->sql_like_escape($yil . '::' . $guruh) . '::%';
        return $DB->get_records_sql("
            SELECT DISTINCT u.id, u.firstname, u.lastname, u.idnumber
              FROM {course} c
              JOIN {context} ctx ON ctx.instanceid = c.id AND ctx.contextlevel = :lvl
              JOIN {role_assignments} ra ON ra.contextid = ctx.id
              JOIN {role} r ON r.id = ra.roleid AND r.shortname = 'student'
              JOIN {user} u ON u.id = ra.userid AND u.deleted = 0
             WHERE " . $DB->sql_like('c.idnumber', ':p') . "
          ORDER BY u.lastname, u.firstname",
            ['lvl' => CONTEXT_COURSE, 'p' => $naqsh]);
    }

    /**
     * O'quvchining BARCHA imtihon natijalari — nizom (qog'oz + import
     * qilingan) VA Moodle moduli (quiz/assign/ingliz tili) BITTA ro'yxatda.
     *
     * Dublga qarshi: nizomga ulangan modul imtihoni import qilingan bo'lsa,
     * modul bahosi qatori TASHLANADI (nizom qatori turi/chorak bilan boyroq).
     *
     * @param int $studentid o'quvchi
     * @param string $yil o'quv yili (2026-2027)
     * @param array $f filtrlar: chorak (termname), dan, gacha (YYYY-MM-DD)
     * @return \stdClass[] sana(ts), fankey, nom, turi(BSB/CHSB/LI/''),
     *         chorak, shakl(qogoz|test|yozma|en), ball, max, foiz, baho5, holat
     */
    public static function oquvchi_natijalar(int $studentid, string $yil,
            array $f = []): array {
        global $DB;
        $out = [];
        $sittinglar = [];

        // --- 1) nizom natijalari (_exam_result): qog'oz + importlanganlar.
        $p = ['u' => $studentid, 'y' => $yil];
        $shart = '';
        if (!empty($f['chorak'])) {
            $shart .= ' AND e.termname = :t';
            $p['t'] = $f['chorak'];
        }
        if (!empty($f['dan'])) {
            $shart .= ' AND e.examdate >= :d1';
            $p['d1'] = $f['dan'];
        }
        if (!empty($f['gacha'])) {
            $shart .= ' AND e.examdate <= :d2';
            $p['d2'] = $f['gacha'];
        }
        $rows = $DB->get_records_sql("
            SELECT r.id, r.sittingid, r.score, r.holat, e.name, e.turi,
                   e.termname, e.subjectkey, e.examdate, e.maxscore, e.shakli
              FROM {local_targetzenit_exam_result} r
              JOIN {local_targetzenit_exam_sitting} s ON s.id = r.sittingid
              JOIN {local_targetzenit_exam} e ON e.id = s.examid
             WHERE r.studentid = :u AND e.academicyear = :y $shart", $p);
        foreach ($rows as $r) {
            $sittinglar[(int) $r->sittingid] = true;
            $out[] = (object) [
                'sana' => (int) strtotime((string) $r->examdate),
                'fankey' => (string) $r->subjectkey,
                'nom' => (string) $r->name,
                'turi' => (string) $r->turi,
                'chorak' => (string) $r->termname,
                'shakl' => $r->shakli === 'qogoz' ? 'qogoz' : 'test',
                'ball' => $r->score !== null ? (float) $r->score : null,
                'max' => (float) $r->maxscore,
                'holat' => (string) $r->holat,
            ];
        }

        // --- 2) Moodle moduli ballari (quiz + assign) — shu yil kurslarida.
        $naqsh = $DB->sql_like_escape($yil) . '::%';
        $modrows = [];
        $quizmod = $DB->get_field('modules', 'id', ['name' => 'quiz']);
        if ($quizmod) {
            $modrows += $DB->get_records_sql("
                SELECT cm.id AS cmid, 'quiz' AS moduli, q.name, q.grade AS max,
                       g.grade AS ball,
                       CASE WHEN q.timeclose > 0 THEN q.timeclose
                            ELSE q.timeopen END AS sana,
                       c.idnumber
                  FROM {quiz_grades} g
                  JOIN {quiz} q ON q.id = g.quiz
                  JOIN {course_modules} cm ON cm.instance = q.id AND cm.module = :m
                  JOIN {course} c ON c.id = cm.course
                 WHERE g.userid = :u AND g.grade IS NOT NULL
                   AND " . $DB->sql_like('c.idnumber', ':p'),
                ['m' => $quizmod, 'u' => $studentid, 'p' => $naqsh]);
        }
        $assignmod = $DB->get_field('modules', 'id', ['name' => 'assign']);
        if ($assignmod) {
            $modrows += $DB->get_records_sql("
                SELECT cm.id AS cmid, 'assign' AS moduli, a.name, a.grade AS max,
                       MAX(g.grade) AS ball, a.duedate AS sana, c.idnumber
                  FROM {assign_grades} g
                  JOIN {assign} a ON a.id = g.assignment
                  JOIN {course_modules} cm ON cm.instance = a.id AND cm.module = :m
                  JOIN {course} c ON c.id = cm.course
                 WHERE g.userid = :u AND g.grade >= 0
                   AND " . $DB->sql_like('c.idnumber', ':p') . "
                   AND NOT EXISTS (SELECT 1 FROM {local_targetzenit_lesson} l
                                    WHERE l.assigncmid = cm.id)
              GROUP BY cm.id, a.name, a.grade, a.duedate, c.idnumber",
                ['m' => $assignmod, 'u' => $studentid, 'p' => $naqsh]);
        }

        if ($modrows) {
            // Nizomga ulanganlari — import qilingan bo'lsa dubl, tashlanadi.
            list($in, $lp) = $DB->get_in_or_equal(array_keys($modrows), SQL_PARAMS_NAMED);
            $linklar = $DB->get_records_select('local_targetzenit_imtihon',
                "cmid $in", $lp, '', 'cmid, sittingid, moduli');
            // Ingliz tili (IELTS pleyer) belgilash.
            $enlar = $DB->get_records_select('local_targetzenit_enexam',
                "cmid $in", $lp, '', 'cmid, id');

            // Chorak filtri modul qatoriga SANA orqali qo'llanadi (modulda
            // termname yo'q) — chorak oralig'i kalendardan.
            $t1 = $t2 = null;
            if (!empty($f['chorak'])) {
                foreach (timetable::terms($yil) as $tr) {
                    if ((string) $tr->name === (string) $f['chorak']) {
                        $t1 = (int) strtotime((string) $tr->startdate);
                        $t2 = (int) strtotime((string) $tr->enddate) + 86399;
                    }
                }
            }
            $d1 = !empty($f['dan']) ? (int) strtotime($f['dan']) : null;
            $d2 = !empty($f['gacha']) ? (int) strtotime($f['gacha']) + 86399 : null;

            foreach ($modrows as $m) {
                $link = $linklar[(int) $m->cmid] ?? null;
                if ($link && isset($sittinglar[(int) $link->sittingid])) {
                    continue;   // nizom qatori allaqachon bor
                }
                $sana = (int) $m->sana;
                if (($t1 !== null && ($sana < $t1 || $sana > $t2))
                        || ($d1 !== null && $sana < $d1)
                        || ($d2 !== null && $sana > $d2)) {
                    continue;
                }
                $q = explode('::', (string) $m->idnumber);
                $out[] = (object) [
                    'sana' => $sana,
                    'fankey' => trim($q[2] ?? ''),
                    'nom' => (string) $m->name,
                    'turi' => '',
                    'chorak' => '',
                    'shakl' => isset($enlar[(int) $m->cmid]) ? 'en'
                        : ($m->moduli === 'quiz' ? 'test' : 'yozma'),
                    'ball' => round((float) $m->ball, 2),
                    'max' => (float) $m->max,
                    'holat' => 'ishladi',
                    'cmid' => (int) $m->cmid,
                ];
            }
        }

        // Foiz va 5 ballik baho (nizom shkala jadvalidan — exam::baho).
        foreach ($out as $r) {
            $r->foiz = ($r->ball !== null && $r->max > 0)
                ? round($r->ball / $r->max * 100, 1) : null;
            $r->baho5 = $r->foiz !== null ? exam::baho((int) round($r->foiz)) : null;
        }
        usort($out, fn($a, $b) => $b->sana <=> $a->sana);
        return $out;
    }
}
