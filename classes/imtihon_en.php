<?php
// INGLIZ TILI IMTIHONI (IELTS-uslub) — Excel shablondan 4 partli imtihon.
//
// Tamoyil IMTIHON_ARXITEKTURA.md bilan bir xil: mexanika YADRODA. Savollar
// haqiqiy quiz savollari (multichoice/shortanswer/essay), urinish, avtosaqlash
// va baho — yadro question engine'ida. Bu sinf uch ishni qiladi:
//   1) Excel (.xlsx) shablonni o'qib konfiguratsiyaga aylantiradi (AI YO'Q —
//      katta test markazlari kabi strukturali shablon, deterministik);
//   2) konfiguratsiyadan yadro quiz + savollarni quradi;
//   3) pleyer (imtihon_en.php) uchun urinish amallarini o'raydi — yadroning
//      attempt API'si ustidan boshla/saqla/topshir.
//
// O'quvchi yadro quiz sahifasini ochib pleyer nazoratini chetlab o'tmasin
// deb quiz'ga ICHKI tasodifiy parol qo'yiladi (hech kimga ko'rsatilmaydi);
// o'qituvchi qo'ygan imtihon paroli esa config ichida saqlanib, pleyerning
// kirish ekranida tekshiriladi.

namespace local_targetzenit;

defined('MOODLE_INTERNAL') || die();

class imtihon_en {

    /** Audio fayl joyi (tizim konteksti, itemid = enexam.id). */
    const FILEAREA_AUDIO = 'enexam_audio';

    /** Oxirgi xato matni (tashxis). */
    public static $xato = '';

    // ================================================================ CRUD

    public static function get(int $id): ?\stdClass {
        global $DB;
        $r = $DB->get_record('local_targetzenit_enexam', ['id' => $id]);
        return $r ?: null;
    }

    public static function by_cmid(int $cmid): ?\stdClass {
        global $DB;
        if (!$cmid) {
            return null;
        }
        $r = $DB->get_record('local_targetzenit_enexam', ['cmid' => $cmid]);
        return $r ?: null;
    }

    /** Config JSON ni massivga ochadi. */
    public static function config(\stdClass $ex): array {
        $c = json_decode((string) $ex->config, true);
        return is_array($c) ? $c : ['parts' => [], 'sozlama' => []];
    }

    // ========================================================== EXCEL O'QISH

    /**
     * Shablon .xlsx faylini o'qiydi. AI yo'q — qat'iy, deterministik format.
     *
     * Qator turlari (1-ustun, katta-kichik farqsiz):
     *   PART  | sarlavha (2-ustun) | turi (3-ustun: test|reading|listening|writing)
     *   MATN  | passage matni (2-ustun; bir nechta MATN qatori birlashtiriladi)
     *   TEST  | savol | A | B | C | D | JAVOB (harf) | BALL
     *   TFNG  | gap   |   |   |   |   | T / F / NG   | BALL
     *   GAP   | savol (___ bo'sh joy) | | | | | to'g'ri so'z(lar, / bilan) | BALL
     *   ESSAY | topshiriq | | | | | min so'z (ixtiyoriy) | BALL
     *
     * @return array ['parts' => [...], 'xatolar' => [[qator, kod, detal], ...]]
     */
    public static function excel_oqi(string $filepath): array {
        $parts = [];
        $xatolar = [];
        $part = null;   // joriy part (reference emas — indeks bilan)

        try {
            $reader = \PhpOffice\PhpSpreadsheet\IOFactory::createReaderForFile($filepath);
            $reader->setReadDataOnly(true);
            $sheet = $reader->load($filepath)->getSheet(0);
        } catch (\Throwable $e) {
            return ['parts' => [], 'xatolar' => [[0, 'fayl', $e->getMessage()]]];
        }

        $maxrow = $sheet->getHighestDataRow();
        for ($r = 1; $r <= min($maxrow, 2000); $r++) {
            $cell = function (int $col) use ($sheet, $r): string {
                $v = $sheet->getCell([$col, $r])->getValue();
                if ($v instanceof \PhpOffice\PhpSpreadsheet\RichText\RichText) {
                    $v = $v->getPlainText();
                }
                return trim((string) $v);
            };
            $turi = \core_text::strtoupper($cell(1));
            if ($turi === '' || $turi === 'TURI' || $turi === 'TYPE') {
                continue;   // bo'sh qator yoki sarlavha qatori
            }

            // ---- PART
            if ($turi === 'PART') {
                $nom = $cell(2);
                $ptype = \core_text::strtolower($cell(3));
                $alias = ['test' => 'test', 'choose' => 'test', 'use' => 'test',
                          'reading' => 'reading', 'oqish' => 'reading', "o'qish" => 'reading',
                          'listening' => 'listening', 'tinglash' => 'listening',
                          'writing' => 'writing', 'yozish' => 'writing'];
                if (!isset($alias[$ptype])) {
                    // Turi yozilmagan bo'lsa sarlavhadan taxmin qilamiz.
                    $past = \core_text::strtolower($nom);
                    foreach (['listening', 'reading', 'writing'] as $k) {
                        if (strpos($past, $k) !== false) {
                            $ptype = $k;
                            break;
                        }
                    }
                }
                $ptype = $alias[$ptype] ?? ($ptype ?: '');
                if (!in_array($ptype, ['test', 'reading', 'listening', 'writing'], true)) {
                    $xatolar[] = [$r, 'parttur', $cell(3)];
                    $ptype = 'test';
                }
                $parts[] = [
                    'n' => count($parts) + 1,
                    'type' => $ptype,
                    'title' => $nom !== '' ? $nom : ('Part ' . (count($parts) + 1)),
                    'passage' => '',
                    'questions' => [],
                ];
                $part = count($parts) - 1;
                continue;
            }

            if ($part === null) {
                $xatolar[] = [$r, 'partsiz', $turi];
                continue;
            }

            // ---- MATN (passage) — bir nechta qator birlashadi
            if (in_array($turi, ['MATN', 'TEXT', 'PASSAGE'], true)) {
                $m = $cell(2);
                if ($m !== '') {
                    $parts[$part]['passage'] = trim($parts[$part]['passage'] . "\n\n" . $m);
                }
                continue;
            }

            // ---- INSTR (ko'rsatma) — savol emas: keyingi savollar guruhining
            // sarlavha-banneri (word bank, «birinchi-oxirgi harf berilgan» kabi).
            if (in_array($turi, ['INSTR', 'IZOH', 'INFO'], true)) {
                $m = $cell(2);
                if ($m !== '') {
                    $parts[$part]['questions'][] = ['w' => 'info', 'text' => $m];
                }
                continue;
            }

            // ---- Savol qatorlari
            $ball = $cell(8);
            $ball = ($ball === '' ? 1.0 : (float) str_replace(',', '.', $ball));
            if ($ball <= 0) {
                $xatolar[] = [$r, 'ball', $cell(8)];
                $ball = 1.0;
            }
            $javob = $cell(7);
            $matn = $cell(2);

            if ($turi === 'TEST' || $turi === 'MCQ' || $turi === 'CHOOSE') {
                $opts = [];
                for ($c = 3; $c <= 6; $c++) {
                    $v = $cell($c);
                    if ($v !== '') {
                        $opts[] = $v;
                    }
                }
                $harf = \core_text::strtoupper($javob);
                $idx = array_search($harf, ['A', 'B', 'C', 'D'], true);
                if ($matn === '' || count($opts) < 2) {
                    $xatolar[] = [$r, 'test_chala', $matn];
                    continue;
                }
                if ($idx === false || $idx >= count($opts)) {
                    $xatolar[] = [$r, 'javob_harf', $javob];
                    continue;
                }
                $parts[$part]['questions'][] = ['w' => 'test', 'text' => $matn,
                    'opts' => $opts, 'javob' => $idx, 'ball' => $ball];

            } else if ($turi === 'TFNG' || $turi === 'TF') {
                $v = \core_text::strtoupper(str_replace([' ', '-', '_'], '', $javob));
                $map = ['T' => 0, 'TRUE' => 0, 'F' => 1, 'FALSE' => 1,
                        'NG' => 2, 'NOTGIVEN' => 2];
                if ($matn === '' || !isset($map[$v])) {
                    $xatolar[] = [$r, 'tfng_javob', $javob];
                    continue;
                }
                $parts[$part]['questions'][] = ['w' => 'tfng', 'text' => $matn,
                    'opts' => ['TRUE', 'FALSE', 'NOT GIVEN'], 'javob' => $map[$v],
                    'ball' => $ball];

            } else if ($turi === 'GAP' || $turi === 'FILL') {
                $variantlar = array_values(array_filter(array_map('trim',
                    explode('/', $javob)), fn($s) => $s !== ''));
                if ($matn === '' || !$variantlar) {
                    $xatolar[] = [$r, 'gap_javob', $matn];
                    continue;
                }
                // Harf-katak naqshi (g _ _ _ g) tekshiruvi: chala/nomos naqsh
                // yaratishdan OLDIN ogohlantiriladi (savol baribir qo'shiladi —
                // pleyer bunday holda oddiy katakka tushadi).
                $re = '/(?<![A-Za-z])([A-Za-z])((?:\s*_){2,})\s*([A-Za-z])(?![A-Za-z])(?!\s*_)/';
                if (preg_match_all($re, $matn, $mm, PREG_SET_ORDER)) {
                    $qoldiq = preg_replace($re, '', $matn);
                    $sozlar = preg_split('/\s+/', (string) $variantlar[0], -1,
                        PREG_SPLIT_NO_EMPTY);
                    $mos = !preg_match('/_(\s*_)+/', (string) $qoldiq)
                        && count($mm) === count($sozlar);
                    if ($mos) {
                        foreach ($mm as $i => $g) {
                            $blank = substr_count($g[2], '_');
                            if ($blank + 2 !== \core_text::strlen($sozlar[$i])) {
                                $mos = false;
                                break;
                            }
                        }
                    }
                    if (!$mos) {
                        $xatolar[] = [$r, 'harf', \core_text::substr($matn, 0, 60)];
                    }
                }
                $parts[$part]['questions'][] = ['w' => 'gap', 'text' => $matn,
                    'javob' => $variantlar, 'ball' => $ball];

            } else if ($turi === 'ESSAY' || $turi === 'WRITING') {
                if ($matn === '') {
                    $xatolar[] = [$r, 'essay_chala', ''];
                    continue;
                }
                $parts[$part]['questions'][] = ['w' => 'essay', 'text' => $matn,
                    'minword' => max(0, (int) $javob), 'ball' => $ball];

            } else {
                $xatolar[] = [$r, 'notanish', $turi];
            }
        }

        // Umumiy tekshiruvlar.
        $savollar = 0;
        foreach ($parts as $p) {
            $savollar += count(array_filter($p['questions'],
                fn($q) => $q['w'] !== 'info'));
            if ($p['type'] === 'reading' && trim($p['passage']) === '') {
                $xatolar[] = [0, 'reading_matnsiz', $p['title']];
            }
        }
        if (!$parts) {
            $xatolar[] = [0, 'part_yoq', ''];
        } else if (!$savollar) {
            $xatolar[] = [0, 'savol_yoq', ''];
        }

        return ['parts' => $parts, 'xatolar' => $xatolar];
    }

    // =============================================================== QORALAMA

    /** Qoralama yozadi (quiz hali yo'q). */
    public static function qoralama_yarat(int $courseid, array $config, int $userid): int {
        global $DB;
        $now = time();
        return $DB->insert_record('local_targetzenit_enexam', (object) [
            'cmid' => 0,
            'courseid' => $courseid,
            'egauserid' => $userid,
            'holat' => 'qoralama',
            'config' => json_encode($config, JSON_UNESCAPED_UNICODE),
            'audiomavjud' => 0,
            'timecreated' => $now,
            'timemodified' => $now,
        ]);
    }

    /** Yuklangan audio faylni imtihon joyiga saqlaydi (eskisini almashtiradi). */
    public static function audio_saqla_path(int $exid, string $tmppath, string $filename): void {
        global $DB;
        $fs = get_file_storage();
        $ctx = \context_system::instance();
        $fs->delete_area_files($ctx->id, 'local_targetzenit', self::FILEAREA_AUDIO, $exid);
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION)) ?: 'mp3';
        $fs->create_file_from_pathname([
            'contextid' => $ctx->id,
            'component' => 'local_targetzenit',
            'filearea' => self::FILEAREA_AUDIO,
            'itemid' => $exid,
            'filepath' => '/',
            'filename' => 'audio.' . $ext,
        ], $tmppath);
        $DB->set_field('local_targetzenit_enexam', 'audiomavjud', 1, ['id' => $exid]);
    }

    /** Qoralamani (yoki xato imtihonni) o'chiradi; quiz bo'lsa u ham ketadi. */
    public static function ochir(\stdClass $ex): void {
        global $DB, $CFG;
        require_once($CFG->dirroot . '/course/lib.php');
        if ($ex->cmid) {
            try {
                course_delete_module((int) $ex->cmid);
            } catch (\Throwable $e) {
                debugging('enexam modul o\'chmadi: ' . $e->getMessage(), DEBUG_DEVELOPER);
            }
        }
        $fs = get_file_storage();
        $ctx = \context_system::instance();
        $fs->delete_area_files($ctx->id, 'local_targetzenit', self::FILEAREA_AUDIO, (int) $ex->id);
        $DB->delete_records('local_targetzenit_enexam_log', ['enexamid' => $ex->id]);
        $DB->delete_records('local_targetzenit_enexam', ['id' => $ex->id]);
    }

    public static function audio_fayl(int $exid): ?\stored_file {
        $fs = get_file_storage();
        $ctx = \context_system::instance();
        $files = $fs->get_area_files($ctx->id, 'local_targetzenit',
            self::FILEAREA_AUDIO, $exid, 'id', false);
        return $files ? reset($files) : null;
    }

    public static function audio_url(int $exid): ?string {
        $f = self::audio_fayl($exid);
        if (!$f) {
            return null;
        }
        return \moodle_url::make_pluginfile_url($f->get_contextid(), 'local_targetzenit',
            self::FILEAREA_AUDIO, $exid, '/', $f->get_filename())->out(false);
    }

    // ============================================================ QUIZ QURISH

    /**
     * Qoralamadan HAQIQIY imtihon quradi: yadro quiz + savollar.
     *
     * @param \stdClass $ex enexam qatori (holat=qoralama)
     * @param array $d name, timeopen, duration_min, parol (o'qituvchiniki,
     *        ixtiyoriy), nizom (BSB|CHSB|LI|''), termname
     * @return int|null cmid yoki null (xato self::$xato da)
     */
    public static function quiz_qur(\stdClass $ex, array $d, int $userid): ?int {
        global $DB, $CFG;
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');

        $config = self::config($ex);
        $jamiball = 0.0;
        $n = 0;
        foreach ($config['parts'] as $p) {
            foreach ($p['questions'] as $q) {
                if ($q['w'] === 'info') {
                    continue;
                }
                $jamiball += (float) $q['ball'];
                $n++;
            }
        }
        if (!$n) {
            self::$xato = 'Savol yo\'q';
            return null;
        }

        // 1) Quiz qobig'i — mavjud imtihon::yarat orqali (bir xil sozlamalar).
        // ICHKI parol: o'quvchi yadro quiz sahifasidan kira olmasin — faqat
        // pleyer orqali (server urinishni parolsiz o'zi ochadi).
        $ichkiparol = random_string(20);
        $created = imtihon::yarat([
            'oila' => 'test',
            'courseid' => (int) $ex->courseid,
            'name' => (string) ($d['name'] ?? ''),
            'timeopen' => (int) ($d['timeopen'] ?? 0),
            'duration_min' => (int) ($d['duration_min'] ?? 60),
            'attempts' => 1,
            'shuffle' => 0,              // tartib Excel'dagidek — partlar buzilmasin
            'review' => 'closed',
            'behaviour' => 'deferredfeedback',
            'password' => $ichkiparol,
            'grade' => max(1, $jamiball),
        ]);
        if (!$created || empty($created->coursemodule)) {
            self::$xato = imtihon::$xato ?: 'quiz yaratilmadi';
            return null;
        }
        $cmid = (int) $created->coursemodule;

        try {
            $quiz = $DB->get_record('quiz', ['id' => (int) $created->instance], '*', MUST_EXIST);

            // KECH KIRISH OYNASI: har o'quvchi O'Z kirgan vaqtidan to'liq
            // timelimit oladi. Buning uchun timeclose = boshlanish + kirish
            // oynasi + davomiylik (aks holda kech kirgan bola kesilib qolardi).
            // Kirishning o'zi esa boshla() da timeopen + oyna bilan cheklanadi.
            $kechmin = max(0, (int) ($d['kech_min'] ?? 30));
            if ((int) $quiz->timeopen && (int) $quiz->timelimit) {
                $quiz->timeclose = (int) $quiz->timeopen + $kechmin * 60
                    + (int) $quiz->timelimit;
                $DB->set_field('quiz', 'timeclose', $quiz->timeclose,
                    ['id' => $quiz->id]);
            }

            $modcontext = \context_module::instance($cmid);
            $cat = question_get_default_category($modcontext->id, true);

            // 2) Savollar — konfiguratsiya tartibida; quiz slot = global raqam.
            $slot = 0;
            foreach ($config['parts'] as $pi => $p) {
                foreach ($p['questions'] as $qi => $q) {
                    if ($q['w'] === 'info') {
                        continue;   // ko'rsatma — quiz savoli emas
                    }
                    $slot++;
                    $qid = self::savol_yarat($q, $cat, $slot);
                    quiz_add_quiz_question($qid, $quiz, 0, (float) $q['ball']);
                    $config['parts'][$pi]['questions'][$qi]['slot'] = $slot;
                }
            }

            // 3) Yakuniy baho SHKALASI: o'qituvchi xohlagan umumiy ball
            // (masalan 30). Savollar o'z balida qoladi, natija proporsional
            // keltiriladi: 17/55 xom ball -> 9.3/30. Bo'sh = savollar yig'indisi.
            $shkala = (float) ($d['maxgrade'] ?? 0);
            if ($shkala <= 0) {
                $shkala = $jamiball;
            }
            $quizobj = \mod_quiz\quiz_settings::create($quiz->id);
            $gc = $quizobj->get_grade_calculator();
            $gc->recompute_quiz_sumgrades();
            $gc->update_quiz_maximum_grade(max(1, $shkala));
        } catch (\Throwable $e) {
            // Yarim qurilgan modulni qoldirmaymiz.
            self::$xato = $e->getMessage();
            try {
                course_delete_module($cmid);
            } catch (\Throwable $e2) {
                debugging('enexam tozalash xatosi: ' . $e2->getMessage(), DEBUG_DEVELOPER);
            }
            return null;
        }

        // 4) enexam qatorini yakunlaymiz.
        $config['sozlama'] = [
            'parol' => trim((string) ($d['parol'] ?? '')),
            'ichki' => $ichkiparol,
            'kech' => $kechmin,   // kech kirish oynasi (daqiqa)
        ];
        $DB->update_record('local_targetzenit_enexam', (object) [
            'id' => $ex->id,
            'cmid' => $cmid,
            'holat' => 'tayyor',
            'config' => json_encode($config, JSON_UNESCAPED_UNICODE),
            'timemodified' => time(),
        ]);

        // 5) Nizom bog'lanishi (ixtiyoriy) — mavjud oqim.
        $nizom = (string) ($d['nizom'] ?? '');
        $termname = trim((string) ($d['termname'] ?? ''));
        if (in_array($nizom, ['BSB', 'CHSB', 'LI'], true) && $termname !== '') {
            imtihon::nizom_yarat($cmid, $nizom, $termname, $userid);
        }

        return $cmid;
    }

    /**
     * Bitta savolni yadro savol bankida yaratadi (generator naqshi:
     * qtype->save_question + forma-ko'rinishidagi data).
     */
    protected static function savol_yarat(array $q, \stdClass $cat, int $slot): int {
        global $CFG;
        require_once($CFG->dirroot . '/question/engine/bank.php');

        $w = $q['w'];
        $qtype = ['test' => 'multichoice', 'tfng' => 'multichoice',
                  'gap' => 'shortanswer', 'essay' => 'essay'][$w];

        $form = new \stdClass();
        $form->category = $cat->id . ',' . $cat->contextid;
        $form->name = 'Q' . $slot . ' · ' . \core_text::substr(strip_tags((string) $q['text']), 0, 60);
        $form->questiontext = ['text' => self::matn_html((string) $q['text']), 'format' => FORMAT_HTML];
        $form->generalfeedback = ['text' => '', 'format' => FORMAT_HTML];
        $form->defaultmark = (float) $q['ball'];
        $form->penalty = 0;
        $form->status = \core_question\local\bank\question_version_status::QUESTION_STATUS_READY;
        $form->versionid = 0;
        $form->version = 1;
        $form->questionbankentryid = 0;

        if ($qtype === 'multichoice') {
            $form->single = '1';
            $form->shuffleanswers = 0;
            $form->answernumbering = 'ABCD';
            $form->showstandardinstruction = 0;
            $form->shownumcorrect = 0;
            $form->correctfeedback = ['text' => '', 'format' => FORMAT_HTML];
            $form->partiallycorrectfeedback = ['text' => '', 'format' => FORMAT_HTML];
            $form->incorrectfeedback = ['text' => '', 'format' => FORMAT_HTML];
            $form->noanswers = count($q['opts']);
            $form->answer = [];
            $form->fraction = [];
            $form->feedback = [];
            foreach ($q['opts'] as $i => $opt) {
                $form->answer[] = ['text' => s($opt), 'format' => FORMAT_HTML];
                $form->fraction[] = ($i === (int) $q['javob']) ? '1.0' : '0.0';
                $form->feedback[] = ['text' => '', 'format' => FORMAT_HTML];
            }
            $form->penalty = 0.3333333;   // yadro ruxsat etgan qiymat (1 urinishda ahamiyatsiz)
        } else if ($qtype === 'shortanswer') {
            $form->usecase = 0;           // katta-kichik harf farqsiz
            $form->answer = [];
            $form->fraction = [];
            $form->feedback = [];
            foreach ((array) $q['javob'] as $v) {
                $form->answer[] = (string) $v;
                $form->fraction[] = '1.0';
                $form->feedback[] = ['text' => '', 'format' => FORMAT_HTML];
            }
            $form->penalty = 0.3333333;
        } else {   // essay
            $form->responseformat = 'plain';
            $form->responserequired = 1;
            $form->responsefieldlines = 15;
            $form->minwordlimit = !empty($q['minword']) ? (int) $q['minword'] : null;
            $form->maxwordlimit = null;
            $form->attachments = 0;
            $form->attachmentsrequired = 0;
            $form->maxbytes = 0;
            $form->filetypeslist = '';
            $form->graderinfo = ['text' => '', 'format' => FORMAT_HTML];
            $form->responsetemplate = ['text' => '', 'format' => FORMAT_HTML];
        }

        $question = new \stdClass();
        $question->category = $cat->id;
        $question->qtype = $qtype;
        $question->createdby = 0;
        $question->idnumber = null;
        $question->status = \core_question\local\bank\question_version_status::QUESTION_STATUS_READY;

        $saved = \question_bank::get_qtype($qtype)->save_question($question, $form);
        return (int) $saved->id;
    }

    /** Oddiy matnni xavfsiz HTMLga: escape + qator = <br>, bo'sh qator = abzats. */
    public static function matn_html(string $t): string {
        $t = s(trim($t));
        $t = preg_replace("/\n{2,}/", '</p><p>', $t);
        $t = str_replace("\n", '<br>', (string) $t);
        return '<p>' . $t . '</p>';
    }

    // ============================================================== PLEYER

    /** O'quvchiga yuboriladigan konfiguratsiya — JAVOBLARSIZ. */
    public static function player_config(\stdClass $ex): array {
        $config = self::config($ex);
        $out = ['parts' => []];
        foreach ($config['parts'] as $p) {
            $qs = [];
            foreach ($p['questions'] as $q) {
                if ($q['w'] === 'info') {
                    $qs[] = ['slot' => 0, 'w' => 'info', 'text' => (string) $q['text'],
                             'opts' => [], 'ball' => 0, 'minword' => 0];
                    continue;
                }
                $qs[] = [
                    'slot' => (int) ($q['slot'] ?? 0),
                    'w' => $q['w'],
                    'text' => (string) $q['text'],
                    'opts' => $q['w'] === 'test' || $q['w'] === 'tfng' ? array_values($q['opts']) : [],
                    'ball' => (float) $q['ball'],
                    'minword' => (int) ($q['minword'] ?? 0),
                ];
            }
            $out['parts'][] = [
                'n' => (int) $p['n'],
                'type' => $p['type'],
                'title' => (string) $p['title'],
                'passage' => (string) $p['passage'],
                'questions' => $qs,
            ];
        }
        $out['audio'] = $ex->audiomavjud ? self::audio_url((int) $ex->id) : null;
        return $out;
    }

    /** Pleyer kirish huquqi + quiz obyektlari. O'qituvchi = preview. */
    public static function quizobj(\stdClass $ex): \mod_quiz\quiz_settings {
        global $CFG;
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
        return \mod_quiz\quiz_settings::create_for_cmid((int) $ex->cmid);
    }

    /**
     * Joriy foydalanuvchi holati: mavjud urinish, muddat, saqlangan javoblar.
     */
    public static function holat(\stdClass $ex, int $userid): array {
        global $DB;
        $quizobj = self::quizobj($ex);
        $quiz = $quizobj->get_quiz();

        $attempts = quiz_get_user_attempts($quiz->id, $userid, 'all', true);
        $joriy = null;
        $tugagan = false;
        foreach ($attempts as $a) {
            if ($a->state === \mod_quiz\quiz_attempt::IN_PROGRESS) {
                $joriy = $a;
            } else if ($a->state === \mod_quiz\quiz_attempt::FINISHED) {
                $tugagan = true;
            }
        }

        $out = [
            'now' => time(),
            'timeopen' => (int) $quiz->timeopen,
            'timeclose' => (int) $quiz->timeclose,
            'finished' => $tugagan,
            'attemptid' => 0,
            'deadline' => 0,
            'answers' => new \stdClass(),
            'audiostart' => 0,
        ];
        if (!$joriy) {
            return $out;
        }

        $attemptobj = \mod_quiz\quiz_attempt::create((int) $joriy->id);
        $out['attemptid'] = (int) $joriy->id;
        $out['deadline'] = self::muddat($quiz, (int) $joriy->timestart, $userid);
        $out['answers'] = self::javoblar_oqi($attemptobj, $ex);
        $out['qulf'] = self::qulfmi($ex, (int) $joriy->id, $userid);
        $out['audiostart'] = (int) $DB->get_field_sql(
            'SELECT MIN(vaqt) FROM {local_targetzenit_enexam_log}
              WHERE enexamid = ? AND userid = ? AND attemptid = ? AND turi = ?',
            [$ex->id, $userid, $joriy->id, 'audio_start']);
        return $out;
    }

    /**
     * O'quvchining shaxsiy muddati. QULF-PAUZA override orqali: qulfda o'tgan
     * vaqt o'quvchining timelimit/timeclose'iga qo'shilgan bo'ladi (ruxsat_ber).
     */
    protected static function muddat(\stdClass $quiz, int $timestart, int $userid = 0): int {
        $limit = (int) $quiz->timelimit;
        $close = (int) $quiz->timeclose;
        if ($userid && ($ov = self::override($quiz, $userid))) {
            $limit = $ov->timelimit !== null ? (int) $ov->timelimit : $limit;
            $close = $ov->timeclose !== null ? (int) $ov->timeclose : $close;
        }
        $m = $limit ? $timestart + $limit : 0;
        if ($close) {
            $m = $m ? min($m, $close) : $close;
        }
        return $m;
    }

    /** O'quvchining shaxsiy quiz override qatori (qulf-pauza shu yerda yashaydi). */
    protected static function override(\stdClass $quiz, int $userid): ?\stdClass {
        global $DB;
        $r = $DB->get_record('quiz_overrides',
            ['quiz' => (int) $quiz->id, 'userid' => $userid, 'groupid' => null]);
        return $r ?: null;
    }

    /** Ajax uchun: urinishning joriy muddati (override hisobga olingan). */
    public static function attempt_muddat(\stdClass $ex, int $attemptid, int $userid): int {
        global $DB;
        $a = $DB->get_record('quiz_attempts', ['id' => $attemptid]);
        if (!$a) {
            return 0;
        }
        return self::muddat(self::quizobj($ex)->get_quiz(), (int) $a->timestart, $userid);
    }

    /** Saqlangan javoblarni pleyer formatiga o'qiydi: slot -> qiymat. */
    protected static function javoblar_oqi(\mod_quiz\quiz_attempt $attemptobj,
                                           \stdClass $ex): \stdClass {
        $out = new \stdClass();
        $config = self::config($ex);
        foreach ($config['parts'] as $p) {
            foreach ($p['questions'] as $q) {
                $slot = (int) ($q['slot'] ?? 0);
                if (!$slot) {
                    continue;
                }
                try {
                    $qa = $attemptobj->get_question_attempt($slot);
                    $data = $qa->get_last_qt_data();
                } catch (\Throwable $e) {
                    continue;
                }
                if (!isset($data['answer']) || $data['answer'] === '') {
                    continue;
                }
                $out->{$slot} = ($q['w'] === 'test' || $q['w'] === 'tfng')
                    ? (int) $data['answer'] : (string) $data['answer'];
            }
        }
        return $out;
    }

    /**
     * Urinish boshlaydi (yoki davom etayotganini qaytaradi).
     * Tekshiruvlar: oyna ochiq, parol, 1 urinish, modul ko'rinadi.
     */
    public static function boshla(\stdClass $ex, int $userid, string $parol,
                                  bool $yangidan = false): array {
        global $CFG;
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');

        $quizobj = self::quizobj($ex);
        $quiz = $quizobj->get_quiz();
        $now = time();

        // O'QITUVCHI (preview) uchun CHEGARA YO'Q: vaqt oynasi, parol, urinish
        // soni tekshirilmaydi — imtihondan oldin bemalol sinab ko'radi.
        $teacher = has_capability('mod/quiz:preview', $quizobj->get_context(), $userid);

        $config = self::config($ex);

        // «Yangidan» (faqat preview): eski sinov urinishlari o'chib, toza boshlanadi.
        if ($teacher && $yangidan) {
            quiz_delete_previews($quiz, $userid);
        }

        // 1) DAVOM ETISH — vaqt/parol tekshiruvisiz: ichkaridagi bola sahifani
        // yangilasa yoki qulfdan keyin qaytsa, HAR DOIM o'z urinishiga qaytadi
        // (muddati baribir timestart + timelimit bilan chegaralangan).
        $attempts = quiz_get_user_attempts($quiz->id, $userid, 'all', true);
        foreach ($attempts as $a) {
            if ($a->state === \mod_quiz\quiz_attempt::IN_PROGRESS) {
                return ['ok' => true, 'attemptid' => (int) $a->id,
                        'deadline' => self::muddat($quiz, (int) $a->timestart, $userid)];
            }
            if ($a->state === \mod_quiz\quiz_attempt::FINISHED && !$teacher) {
                return ['ok' => false, 'kod' => 'topshirilgan'];
            }
        }

        // 2) YANGI KIRISH — vaqt oynasi va parol tekshiriladi.
        if (!$teacher) {
            if ($quiz->timeopen && $now < $quiz->timeopen) {
                return ['ok' => false, 'kod' => 'erta', 'timeopen' => (int) $quiz->timeopen];
            }
            // Kirish faqat «boshlanish + kech kirish oynasi» ichida. Oynada
            // kirgan har kim TO'LIQ timelimit oladi (timeclose shunga yetarli
            // uzun qilib qo'yilgan — quiz_qur'ga qarang).
            $kech = (int) ($config['sozlama']['kech'] ?? 0);
            if ($quiz->timeopen && $kech
                    && $now > $quiz->timeopen + $kech * 60) {
                return ['ok' => false, 'kod' => 'kech'];
            }
            if ($quiz->timeclose && $now > $quiz->timeclose) {
                return ['ok' => false, 'kod' => 'kech'];
            }
        }

        $kerakparol = (string) ($config['sozlama']['parol'] ?? '');
        if ($kerakparol !== '' && !$teacher
                && !hash_equals($kerakparol, trim($parol))) {
            return ['ok' => false, 'kod' => 'parol'];
        }

        $lastattempt = $attempts ? end($attempts) : false;
        $attemptnumber = $lastattempt ? ((int) $lastattempt->attempt + 1) : 1;
        $attempt = quiz_prepare_and_start_new_attempt($quizobj, $attemptnumber,
            $lastattempt ?: null, false, [], [], $userid);

        self::log_yoz($ex, (int) $attempt->id, $userid, 'boshladi', '');
        return ['ok' => true, 'attemptid' => (int) $attempt->id,
                'deadline' => self::muddat($quiz, (int) $attempt->timestart, $userid)];
    }

    /**
     * Javoblarni saqlaydi: [slot => qiymat]. Qiymat: test/tfng uchun indeks,
     * gap/essay uchun matn. Yadro question engine'iga simulated postdata bilan.
     */
    public static function saqla(\stdClass $ex, int $attemptid, int $userid,
                                 array $javoblar, bool $qulftekshir = true): array {
        $attemptobj = \mod_quiz\quiz_attempt::create($attemptid);
        if ((int) $attemptobj->get_userid() !== $userid) {
            return ['ok' => false, 'kod' => 'begona'];
        }
        if ($attemptobj->get_state() !== \mod_quiz\quiz_attempt::IN_PROGRESS) {
            return ['ok' => false, 'kod' => 'yopiq'];
        }
        // Qulflangan holatda yozish YO'Q — konsol orqali ham (preview bundan ozod).
        if ($qulftekshir && self::qulfmi($ex, $attemptid, $userid)) {
            return ['ok' => false, 'kod' => 'qulf'];
        }

        // Widget xaritasi (slot -> w) — essay answerformat talab qiladi.
        $wmap = [];
        foreach (self::config($ex)['parts'] as $p) {
            foreach ($p['questions'] as $q) {
                if (!empty($q['slot'])) {
                    $wmap[(int) $q['slot']] = $q['w'];
                }
            }
        }

        $postdata = [];
        $slots = [];
        foreach ($javoblar as $slot => $qiymat) {
            $slot = (int) $slot;
            if (!isset($wmap[$slot])) {
                continue;
            }
            try {
                $qa = $attemptobj->get_question_attempt($slot);
            } catch (\Throwable $e) {
                continue;
            }
            $prefix = $qa->get_field_prefix();
            $postdata[$prefix . ':sequencecheck'] = (string) $qa->get_sequence_check_count();
            if ($wmap[$slot] === 'gap') {
                // Telefon klaviaturasi «aqlli» apostrof yuboradi (don’t) —
                // kalit esa oddiy apostrof bilan; moslab olamiz.
                $qiymat = str_replace(['’', '‘', '`'], "'", (string) $qiymat);
            }
            $postdata[$prefix . 'answer'] = (string) $qiymat;
            if ($wmap[$slot] === 'essay') {
                $postdata[$prefix . 'answerformat'] = (string) FORMAT_PLAIN;
            }
            $slots[] = $slot;
        }
        if (!$slots) {
            return ['ok' => true, 'saqlandi' => 0];
        }
        $postdata['slots'] = implode(',', $slots);

        $attemptobj->process_submitted_actions(time(), false, $postdata);
        return ['ok' => true, 'saqlandi' => count($slots)];
    }

    /** Urinishni yakunlaydi (javoblar avvaldan saqlangan). */
    public static function topshir(\stdClass $ex, int $attemptid, int $userid): array {
        $attemptobj = \mod_quiz\quiz_attempt::create($attemptid);
        if ((int) $attemptobj->get_userid() !== $userid) {
            return ['ok' => false, 'kod' => 'begona'];
        }
        if ($attemptobj->get_state() === \mod_quiz\quiz_attempt::IN_PROGRESS) {
            $attemptobj->process_finish(time(), false, null, true);
        }
        self::log_yoz($ex, $attemptid, $userid, 'topshirdi', '');
        return ['ok' => true];
    }

    /** Qoidabuzarlik turlari — bulardan keyin imtihon QULFLANADI.
     *  ext = sahifaga suqilgan begona element (AI-kengaytma/tarjimon):
     *  element nomi log'da — beozor bo'lsa o'qituvchi ko'rib ruxsat beradi. */
    const QOIDABUZ = ['fsexit', 'blur', 'ext'];

    /**
     * Urinish qulflanganmi: oxirgi hodisa qoidabuzarlik bo'lsa — ha.
     * O'qituvchi «ruxsat» bergach (ruxsat hodisasi) qulf ochiladi. Holat
     * SERVERDA — sahifani yangilash/qayta kirish chetlab o'tolmaydi.
     */
    public static function qulfmi(\stdClass $ex, int $attemptid, int $userid): bool {
        global $DB;
        $oxirgi = $DB->get_records_sql(
            "SELECT id, turi FROM {local_targetzenit_enexam_log}
              WHERE enexamid = ? AND attemptid = ? AND userid = ?
                AND turi IN ('fsexit', 'blur', 'ext', 'ruxsat')
           ORDER BY id DESC", [$ex->id, $attemptid, $userid], 0, 1);
        $r = $oxirgi ? reset($oxirgi) : null;
        return $r && $r->turi !== 'ruxsat';
    }

    /**
     * Qulf boshlandi: yadro cron'i qulf paytida urinishni avto-topshirib
     * yubormasin — timecheckstate o'chiriladi (ruxsatda qayta hisoblanadi).
     */
    public static function qulf_boshlandi(int $attemptid): void {
        global $DB;
        if ($attemptid) {
            $DB->set_field_select('quiz_attempts', 'timecheckstate', null,
                "id = ? AND state = ?",
                [$attemptid, \mod_quiz\quiz_attempt::IN_PROGRESS]);
        }
    }

    /**
     * Kech kirish oynasini O'ZGARTIRISH (kuzatuv sahifasidan). 0 = oynasiz:
     * yopilish (timeclose) gacha istalgan payt kirish mumkin. Darhol amal
     * qiladi — boshla() oynani har so'rovda config'dan o'qiydi.
     */
    public static function kech_sozla(\stdClass $ex, int $min): void {
        global $DB;
        $config = self::config($ex);
        $config['sozlama']['kech'] = max(0, $min);
        $DB->update_record('local_targetzenit_enexam', (object) [
            'id' => $ex->id,
            'config' => json_encode($config, JSON_UNESCAPED_UNICODE),
            'timemodified' => time(),
        ]);
    }

    /**
     * O'qituvchi qulfni ochadi (monitor tugmasi) — TAYMER-PAUZA shu yerda:
     * qulfda o'tgan soniyalar o'quvchining shaxsiy override'iga (timelimit +
     * timeclose) qo'shiladi, yadro quiz_update_open_attempts bilan urinishning
     * timecheckstate'i ham yangilanadi (cron yangi muddatni hurmat qiladi).
     */
    public static function ruxsat_ber(\stdClass $ex, int $attemptid, int $userid,
                                      int $teacherid): void {
        global $DB, $CFG;
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
        $quiz = self::quizobj($ex)->get_quiz();

        // Qulf epizodi qancha davom etdi: oxirgi ruxsatdan keyingi BIRINCHI
        // qoidabuzarlikdan hozirgacha.
        $lastrux = (int) $DB->get_field_sql(
            "SELECT MAX(vaqt) FROM {local_targetzenit_enexam_log}
              WHERE enexamid = ? AND attemptid = ? AND userid = ? AND turi = 'ruxsat'",
            [$ex->id, $attemptid, $userid]);
        [$in, $params] = $DB->get_in_or_equal(self::QOIDABUZ);
        $epstart = (int) $DB->get_field_sql(
            "SELECT MIN(vaqt) FROM {local_targetzenit_enexam_log}
              WHERE enexamid = ? AND attemptid = ? AND userid = ? AND vaqt > ?
                AND turi $in",
            array_merge([$ex->id, $attemptid, $userid, $lastrux], $params));
        $davomiy = $epstart ? max(0, time() - $epstart) : 0;

        if ($davomiy > 0) {
            $ov = self::override($quiz, $userid);
            $limit = ($ov && $ov->timelimit !== null)
                ? (int) $ov->timelimit : (int) $quiz->timelimit;
            $close = ($ov && $ov->timeclose !== null)
                ? (int) $ov->timeclose : (int) $quiz->timeclose;
            $yangi = (object) [
                'quiz' => (int) $quiz->id,
                'userid' => $userid,
                'groupid' => null,
                'timelimit' => $limit ? $limit + $davomiy : null,
                'timeclose' => $close ? $close + $davomiy : null,
            ];
            if ($ov) {
                $yangi->id = $ov->id;
                $DB->update_record('quiz_overrides', $yangi);
            } else {
                $DB->insert_record('quiz_overrides', $yangi);
            }
        }

        self::log_yoz($ex, $attemptid, $userid, 'ruxsat',
            'teacher:' . $teacherid . ' pauza:' . $davomiy . 's');

        // Urinishning timecheckstate'i yangi muddatga qayta hisoblanadi
        // (qulf_boshlandi uni NULL qilgan edi).
        quiz_update_open_attempts(['quizid' => (int) $quiz->id, 'userid' => $userid]);
    }

    /** Nazorat jurnali (faqat INSERT — dalil). */
    public static function log_yoz(\stdClass $ex, int $attemptid, int $userid,
                                   string $turi, string $info): void {
        global $DB;
        $DB->insert_record('local_targetzenit_enexam_log', (object) [
            'enexamid' => (int) $ex->id,
            'attemptid' => $attemptid,
            'userid' => $userid,
            'turi' => $turi,
            'info' => \core_text::substr($info, 0, 255),
            'vaqt' => time(),
        ], false);
    }

    /** Audio boshlanish vaqti — bir marta yoziladi, qaytariladi. */
    public static function audio_boshla(\stdClass $ex, int $attemptid, int $userid): int {
        global $DB;
        $bor = (int) $DB->get_field_sql(
            'SELECT MIN(vaqt) FROM {local_targetzenit_enexam_log}
              WHERE enexamid = ? AND userid = ? AND attemptid = ? AND turi = ?',
            [$ex->id, $userid, $attemptid, 'audio_start']);
        if ($bor) {
            return $bor;
        }
        self::log_yoz($ex, $attemptid, $userid, 'audio_start', '');
        return time();
    }

    // ========================================================= WRITING (AI)

    /** Writing (essay) sloti ma'lumoti yoki null. */
    public static function essay_malumot(\stdClass $ex): ?array {
        foreach (self::config($ex)['parts'] as $p) {
            foreach ($p['questions'] as $q) {
                if ($q['w'] === 'essay' && !empty($q['slot'])) {
                    return ['slot' => (int) $q['slot'], 'ball' => (float) $q['ball'],
                            'text' => (string) $q['text'],
                            'minword' => (int) ($q['minword'] ?? 0)];
                }
            }
        }
        return null;
    }

    /**
     * Gemini'dan writing uchun BALL TAVSIYASI. Faqat tavsiya — yakuniy ballni
     * o'qituvchi tasdiqlaydi (AI adashishi mumkin; kredit tugasa (402) oddiy
     * qo'lda baholash ishlayveradi).
     */
    public static function ai_essay(\stdClass $ex, int $attemptid): array {
        $es = self::essay_malumot($ex);
        if (!$es) {
            return ['ok' => false, 'kod' => 'essaysiz'];
        }
        $attemptobj = \mod_quiz\quiz_attempt::create($attemptid);
        $qa = $attemptobj->get_question_attempt($es['slot']);
        $javob = trim((string) ($qa->get_last_qt_data()['answer'] ?? ''));
        if ($javob === '') {
            return ['ok' => true, 'bosh' => true, 'ball' => 0,
                    'izoh' => '', 'sabab' => ''];
        }
        $soz = count(preg_split('/\s+/', $javob, -1, PREG_SPLIT_NO_EMPTY));

        $prompt = "You are an experienced English teacher marking a school exam "
            . "writing task (CEFR A2-B1 level, teenagers).\n\n"
            . "TASK GIVEN TO THE STUDENT:\n" . $es['text'] . "\n\n"
            . ($es['minword'] ? "Required minimum length: {$es['minword']} words.\n" : '')
            . "Maximum score: {$es['ball']}.\n\n"
            . "STUDENT'S ANSWER ({$soz} words):\n---\n{$javob}\n---\n\n"
            . "Mark fairly for this level. Consider: task completion (all bullet "
            . "points covered), length, grammar accuracy, vocabulary range. Do not "
            . "expect native-level English. An empty or off-topic answer gets 0-1.\n\n"
            . "Respond with ONLY this JSON, nothing else (both texts in ENGLISH):\n"
            . '{"ball": <number from 0 to ' . $es['ball'] . ', steps of 0.5>, '
            . '"izoh_en": "<1-2 short sentences of friendly feedback to the student '
            . 'in simple English>", '
            . '"sabab_en": "<one sentence for the teacher in English: why this '
            . 'score (task coverage, grammar, length)>"}';

        try {
            $t = ai::matn_sorov($prompt, 'imtihon-essay');
        } catch (\Throwable $e) {
            return ['ok' => false, 'kod' => 'ai', 'xabar' => $e->getMessage()];
        }
        $ball = max(0.0, min($es['ball'], (float) ($t['ball'] ?? 0)));
        return ['ok' => true, 'ball' => $ball, 'soz' => $soz,
                'izoh' => \core_text::substr(trim((string) ($t['izoh_en'] ?? '')), 0, 500),
                'sabab' => \core_text::substr(trim((string) ($t['sabab_en']
                    ?? ($t['sabab_uz'] ?? ''))), 0, 500)];
    }

    /**
     * Writing'ga YAKUNIY ball + izoh yozish (yadro manual grading harakati).
     * O'qituvchi tasdiqlagan qiymat — AI emas. Jami ball (sumgrades) yadro
     * tomonidan o'zi qayta hisoblanadi.
     */
    public static function essay_bahola(\stdClass $ex, int $attemptid,
                                        float $mark, string $comment): array {
        $es = self::essay_malumot($ex);
        if (!$es) {
            return ['ok' => false, 'kod' => 'essaysiz'];
        }
        global $DB;
        $attemptobj = \mod_quiz\quiz_attempt::create($attemptid);
        if ($attemptobj->get_state() !== \mod_quiz\quiz_attempt::FINISHED) {
            return ['ok' => false, 'kod' => 'topshirmagan'];
        }
        // Yadroning rasmiy manual_grade API'si (simulated postdata YARAMAYDI:
        // '-comment' fayl-turi sifatida kutiladi va jim tushib qoladi —
        // 2026-12-16 saboqi). quba to'g'ridan-to'g'ri yuklanadi.
        $attrec = $DB->get_record('quiz_attempts', ['id' => $attemptid], '*', MUST_EXIST);
        $quba = \question_engine::load_questions_usage_by_activity((int) $attrec->uniqueid);
        $mark = max(0.0, min((float) $quba->get_question_max_mark($es['slot']), $mark));
        $quba->manual_grade($es['slot'], s($comment), $mark, FORMAT_HTML);
        \question_engine::save_questions_usage_by_activity($quba);

        // Jami ball va yakuniy baho yangilanadi (yadro hisob-kitobi).
        $DB->set_field('quiz_attempts', 'sumgrades', $quba->get_total_mark(),
            ['id' => $attemptid]);
        $DB->set_field('quiz_attempts', 'timemodified', time(), ['id' => $attemptid]);
        self::quizobj($ex)->get_grade_calculator()
            ->recompute_final_grade((int) $attrec->userid);
        return ['ok' => true, 'mark' => $mark];
    }

    // ============================================================== KUZATUV

    /** Jonli kuzatuv: har o'quvchi — holat, javoblangan, buzilishlar. */
    public static function kuzat(\stdClass $ex): array {
        global $DB;
        $quizobj = self::quizobj($ex);
        $quiz = $quizobj->get_quiz();
        $context = $quizobj->get_context();

        $students = get_enrolled_users($context, 'mod/quiz:attempt', 0,
            'u.id, u.firstname, u.lastname', 'u.lastname, u.firstname');

        // Savollar soni (config'dan — arzon; info/ko'rsatma sanalmaydi).
        $jami = 0;
        foreach (self::config($ex)['parts'] as $p) {
            $jami += count(array_filter($p['questions'], fn($q) => $q['w'] !== 'info'));
        }

        // Buzilishlar soni bir so'rovda.
        $buz = $DB->get_records_sql(
            "SELECT userid, COUNT(1) AS soni, MAX(vaqt) AS oxirgi
               FROM {local_targetzenit_enexam_log}
              WHERE enexamid = ? AND turi IN ('blur', 'fsexit', 'ext', 'paste')
           GROUP BY userid", [$ex->id]);

        $rows = [];
        foreach ($students as $u) {
            $attempts = quiz_get_user_attempts($quiz->id, (int) $u->id, 'all', true);
            $holat = 'kirmagan';
            $javoblangan = 0;
            $ball = null;
            $timemod = 0;
            $qulf = false;
            $attemptid = 0;
            foreach ($attempts as $a) {
                $timemod = max($timemod, (int) $a->timemodified);
                if ($a->state === \mod_quiz\quiz_attempt::FINISHED) {
                    $holat = 'topshirdi';
                    $ball = $a->sumgrades !== null ? round((float) $a->sumgrades, 2) : null;
                } else if ($a->state === \mod_quiz\quiz_attempt::IN_PROGRESS
                        && $holat !== 'topshirdi') {
                    $holat = 'ishlamoqda';
                    $attemptid = (int) $a->id;
                    $qulf = self::qulfmi($ex, (int) $a->id, (int) $u->id);
                    try {
                        $ao = \mod_quiz\quiz_attempt::create((int) $a->id);
                        foreach ($ao->get_slots() as $s) {
                            $d = $ao->get_question_attempt($s)->get_last_qt_data();
                            if (isset($d['answer']) && $d['answer'] !== '') {
                                $javoblangan++;
                            }
                        }
                    } catch (\Throwable $e) {
                        $javoblangan = -1;
                    }
                }
            }
            $rows[] = [
                'userid' => (int) $u->id,
                'ism' => fullname($u),
                'holat' => $holat,
                'javoblangan' => $javoblangan,
                'jami' => $jami,
                // Ball SHKALADA ko'rsatiladi (quiz->grade, masalan /30):
                // xom ball * (shkala / savollar yig'indisi). Foiz o'zgarmas.
                'ball' => ($ball !== null && (float) $quiz->sumgrades > 0)
                    ? round($ball * (float) $quiz->grade / (float) $quiz->sumgrades, 1)
                    : $ball,
                'foiz' => ($ball !== null && (float) $quiz->sumgrades > 0)
                    ? round($ball / (float) $quiz->sumgrades * 100) : null,
                'maxball' => round((float) $quiz->grade, 1),
                'buzilish' => isset($buz[$u->id]) ? (int) $buz[$u->id]->soni : 0,
                'oxirgi' => max($timemod, isset($buz[$u->id]) ? (int) $buz[$u->id]->oxirgi : 0),
                'qulf' => $qulf,
                'attemptid' => $attemptid,
            ];
        }
        return $rows;
    }

    /** O'qituvchining shu imtihonni boshqarish huquqi. */
    public static function boshqara(\stdClass $ex, int $userid): bool {
        if ((int) $ex->egauserid === $userid) {
            return true;
        }
        $ctx = \context_course::instance((int) $ex->courseid);
        return has_capability('moodle/course:manageactivities', $ctx, $userid);
    }

    /** O'qituvchining ko'rinadigan imtihonlari (ro'yxat uchun). */
    public static function royxat(int $userid, array $courseids): array {
        global $DB;
        if (!$courseids) {
            return [];
        }
        [$in, $params] = $DB->get_in_or_equal($courseids);
        return $DB->get_records_select('local_targetzenit_enexam',
            "courseid $in", $params, 'timecreated DESC');
    }

    /** O'quvchi uchun faol (oynasi ochiq yoki yaqin) imtihonlar. */
    public static function oquvchi_royxat(int $userid): array {
        global $DB;
        $now = time();
        return $DB->get_records_sql(
            "SELECT ex.*, q.id AS qid, q.sumgrades AS qmax, q.grade AS qgrade,
                    q.name AS qname, q.timeopen, q.timeclose, c.fullname AS coursename
               FROM {local_targetzenit_enexam} ex
               JOIN {course_modules} cm ON cm.id = ex.cmid
               JOIN {quiz} q ON q.id = cm.instance
               JOIN {course} c ON c.id = ex.courseid
               JOIN {enrol} e ON e.courseid = ex.courseid
               JOIN {user_enrolments} ue ON ue.enrolid = e.id AND ue.userid = ?
              WHERE ex.holat = 'tayyor' AND cm.visible = 1 AND cm.deletioninprogress = 0
                AND (q.timeclose = 0 OR q.timeclose > ? - 86400)
                AND (q.timeopen = 0 OR q.timeopen < ? + 7 * 86400)
           GROUP BY ex.id, q.id, q.sumgrades, q.grade, q.name, q.timeopen, q.timeclose, c.fullname
           ORDER BY q.timeopen ASC", [$userid, $now, $now]);
    }

    /**
     * O'quvchining topshirgan urinishi balli (portal uchun).
     * @return array|null [ball|null (essay kutilsa null), topshirganmi]
     */
    public static function oquvchi_ball(int $quizid, int $userid): ?array {
        global $DB;
        $a = $DB->get_records('quiz_attempts', ['quiz' => $quizid,
            'userid' => $userid, 'state' => 'finished', 'preview' => 0],
            'id DESC', 'id, sumgrades', 0, 1);
        if (!$a) {
            return null;
        }
        $a = reset($a);
        return [$a->sumgrades !== null ? round((float) $a->sumgrades, 1) : null, true];
    }
}
