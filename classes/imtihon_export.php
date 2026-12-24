<?php
// IMTIHONLAR RO'YXATINI EXCEL'GA YUKLASH.
//
// Sahifa javob beradigan savol: «maktabda qanday imtihonlar o'tkazildi /
// rejada — kompyuterda (test, ingliz tili pleyeri), yozma ish yoki qog'ozda,
// qaysi guruhda, qachon, qaysi o'qituvchi yaratgan va topshirish/baholash
// qay ahvolda?» Koordinator (imtihonlarga mas'ul) buni rahbariyatga olib
// chiqadi, shuning uchun fayl tayyor hisobot ko'rinishida.
//
// QOIDA (exam_export bilan bir xil): bu klass HECH NARSA YOZMAYDI — faqat
// sahifada ko'ringan ro'yxatning o'zini faylga tushiradi. Qamrovni chaqiruvchi
// hal qiladi (koordinator — butun maktab), bu yerda qayta tekshirilmaydi.

namespace local_targetzenit;

defined('MOODLE_INTERNAL') || die();

class imtihon_export {

    /**
     * Ro'yxatni .xlsx qilib yuboradi va chiqadi (exit).
     *
     * @param array $rows imtihon::royxat()/royxat_maktab() qatorlari (quiz+assign)
     * @param array $paperlar imtihon::paper_royxat() qatorlari (qog'oz)
     * @param array $encmids [cmid => _enexam qatori] — ingliz tili imtihonlari
     * @param array $yaratuvchilar imtihon::yaratuvchilar() natijasi [cmid => ism]
     */
    public static function yukla(array $rows, array $paperlar, array $encmids,
            array $yaratuvchilar): void {
        global $CFG;
        require_once($CFG->libdir . '/excellib.class.php');

        $t = fn(string $k, $a = null) => get_string($k, 'local_targetzenit', $a);

        $nom = clean_filename($t('im_nav') . ' ' . date('Y-m-d'));
        $wb = new \MoodleExcelWorkbook($nom);

        $fsarlavha = $wb->add_format(['bold' => 1, 'size' => 14]);
        $fizoh = $wb->add_format(['color' => 'grey']);
        $fbosh = $wb->add_format(['bold' => 1, 'bg_color' => '#EEEEEE', 'bottom' => 1]);

        $ws = $wb->add_worksheet($t('im_nav'));
        foreach ([0 => 5, 1 => 36, 2 => 24, 3 => 16, 4 => 22, 5 => 24, 6 => 8,
                  7 => 12, 8 => 14, 9 => 11, 10 => 11, 11 => 9, 12 => 9,
                  13 => 28] as $ustun => $eni) {
            $ws->set_column($ustun, $ustun, $eni);
        }

        $qator = 0;
        $ws->write_string($qator++, 0, $t('im_nav'), $fsarlavha);
        $ws->write_string($qator++, 0,
            userdate(time(), '%d.%m.%Y') . ' · ' . $t('im_xls_scope'), $fizoh);
        $qator++;

        $boshlar = ['№', $t('im_col_exam'), $t('im_col_group'), $t('im_xls_fan'),
            $t('im_col_type'), $t('im_xls_shakl'), $t('im_xls_nizom'),
            $t('im_col_date'), $t('im_col_status'), $t('im_xls_topshirgan'),
            $t('im_xls_baholangan'), $t('im_xls_jami'), $t('im_col_max'),
            $t('teacher')];
        foreach ($boshlar as $u => $b) {
            $ws->write_string($qator, $u, $b, $fbosh);
        }
        $qator++;
        $n = 0;

        // --- Moodle modul imtihonlari (quiz + assign, shu jumladan ingliz tili)
        foreach ($rows as $r) {
            $n++;
            $enexammi = isset($encmids[(int) $r->cmid]);
            $sana = (int) $r->duedate ?: (int) $r->ochilish;

            $ws->write_number($qator, 0, $n);
            $ws->write_string($qator, 1, (string) $r->name);
            $ws->write_string($qator, 2, (string) $r->guruh);
            $ws->write_string($qator, 3, (string) $r->fan);
            $ws->write_string($qator, 4,
                $r->tur === 'test' ? $t('im_type_test_f') : $t('im_type_yoz_f'));
            $ws->write_string($qator, 5, $enexammi ? $t('im_shakl_en')
                : ($r->tur === 'test' ? $t('im_shakl_test') : $t('im_shakl_yoz')));
            $ws->write_string($qator, 6, (string) $r->nizom);
            $ws->write_string($qator, 7, $sana ? userdate($sana, '%d.%m.%Y') : '');
            $ws->write_string($qator, 8, $t($r->holatkey));
            $ws->write_number($qator, 9, (int) $r->topshirgan);
            $ws->write_number($qator, 10, (int) $r->baholangan);
            $ws->write_number($qator, 11, (int) $r->jami);
            if ((float) $r->bahoturi > 0) {
                $ws->write_number($qator, 12, (float) $r->bahoturi);
            }
            $ws->write_string($qator, 13,
                (string) ($yaratuvchilar[(int) $r->cmid] ?? ''));
            $qator++;
        }

        // --- PAPER (qog'oz) imtihonlar — Moodle moduli yo'q, nizom jadvalidan.
        foreach ($paperlar as $pr) {
            $n++;
            list($guruh, $fan) = topshiriq::guruh_fan(
                (string) $pr->courseidnumber, (string) $pr->coursefullname);

            $ws->write_number($qator, 0, $n);
            $ws->write_string($qator, 1, (string) $pr->name);
            $ws->write_string($qator, 2, $guruh !== '' ? $guruh : (string) $pr->groupname);
            $ws->write_string($qator, 3, $fan);
            $ws->write_string($qator, 4, $t('im_type_paper_f'));
            $ws->write_string($qator, 5, $t('im_shakl_qogoz'));
            $ws->write_string($qator, 6, (string) $pr->turi);
            $ws->write_string($qator, 7,
                userdate(strtotime((string) $pr->examdate), '%d.%m.%Y'));
            // Qog'oz imtihonda «holat» mashinada yuritilmaydi — baholanganlar
            // soni o'zi gapiradi; holat katagi bo'sh qoladi.
            $ws->write_string($qator, 8, '');
            $ws->write_number($qator, 10, (int) $pr->baholangan);
            $ws->write_number($qator, 12, (int) $pr->maxscore);
            $ws->write_string($qator, 13,
                dashboard::ism($pr->yfirstname ?? null, $pr->ylastname ?? null));
            $qator++;
        }

        // 2-varaq: HAR O'QUVCHINING BALI — uchala tur (quiz/test, yozma ish,
        // qog'oz) bitta jadvalda, imtihon kesimida.
        self::natijalar_varaq($wb, $rows, $paperlar, $encmids, $yaratuvchilar,
            [$fbosh, $fizoh, $fsarlavha]);

        $wb->close();
        exit;
    }

    /**
     * «Natijalar» varag'i: imtihon × o'quvchi × ball.
     *
     * Manbalar modul turiga mos: quiz -> {quiz_grades} (ingliz tili/IELTS ham
     * quiz), yozma ish -> {assign_grades} (eng yuqori urinish), qog'oz ->
     * {local_targetzenit_exam_result}. Ball qo'yilmaganlar bu varaqqa
     * TUSHMAYDI — «topshirgan/baholangan» sanog'i 1-varaqda turibdi.
     */
    protected static function natijalar_varaq(\MoodleExcelWorkbook $wb,
            array $rows, array $paperlar, array $encmids, array $yaratuvchilar,
            array $fmt): void {
        global $DB;
        list($fbosh, $fizoh, $fsarlavha) = $fmt;
        $t = fn(string $k, $a = null) => get_string($k, 'local_targetzenit', $a);

        $ws = $wb->add_worksheet($t('im_xls_results'));
        foreach ([0 => 5, 1 => 36, 2 => 24, 3 => 16, 4 => 24, 5 => 12,
                  6 => 32, 7 => 14, 8 => 8, 9 => 8, 10 => 8, 11 => 28] as $u => $eni) {
            $ws->set_column($u, $u, $eni);
        }

        $qator = 0;
        $ws->write_string($qator++, 0, $t('im_xls_results'), $fsarlavha);
        $ws->write_string($qator++, 0, $t('im_xls_results_sub'), $fizoh);
        $qator++;

        $boshlar = ['№', $t('im_col_exam'), $t('im_col_group'), $t('im_xls_fan'),
            $t('im_xls_shakl'), $t('im_col_date'), $t('bh_student'),
            $t('bh_xls_id'), $t('bh_score'), $t('im_col_max'),
            $t('bh_xls_percent'), $t('teacher')];
        foreach ($boshlar as $u => $b) {
            $ws->write_string($qator, $u, $b, $fbosh);
        }
        $qator++;

        // --- ball xaritalari: uch manba, har biri BITTA so'rov.
        $qballar = self::modul_ballar('quiz',
            array_map(fn($r) => (int) $r->instanceid,
                array_filter($rows, fn($r) => $r->turi === 'quiz')));
        $aballar = self::modul_ballar('assign',
            array_map(fn($r) => (int) $r->instanceid,
                array_filter($rows, fn($r) => $r->turi === 'assign')));
        $pballar = self::paper_ballar(
            array_map(fn($pr) => (int) $pr->sittingid, $paperlar));

        $n = 0;
        $yoz = function(array $asos, array $oquvchilar, float $max)
                use (&$qator, &$n, $ws): void {
            foreach ($oquvchilar as $o) {
                $n++;
                $ws->write_number($qator, 0, $n);
                foreach ($asos as $u => $v) {
                    $ws->write_string($qator, $u, $v);
                }
                $ws->write_string($qator, 6, $o['ism']);
                $ws->write_string($qator, 7, $o['idnumber']);
                $ws->write_number($qator, 8, $o['ball']);
                if ($max > 0) {
                    $ws->write_number($qator, 9, $max);
                    $ws->write_number($qator, 10, round($o['ball'] / $max * 100, 1));
                }
                $qator++;
            }
        };

        foreach ($rows as $r) {
            $xarita = $r->turi === 'quiz' ? $qballar : $aballar;
            $oquvchilar = $xarita[(int) $r->instanceid] ?? [];
            if (!$oquvchilar) {
                continue;
            }
            $enexammi = isset($encmids[(int) $r->cmid]);
            $sana = (int) $r->duedate ?: (int) $r->ochilish;
            $yoz([
                1 => (string) $r->name,
                2 => (string) $r->guruh,
                3 => (string) $r->fan,
                4 => $enexammi ? $t('im_shakl_en')
                    : ($r->tur === 'test' ? $t('im_shakl_test') : $t('im_shakl_yoz')),
                5 => $sana ? userdate($sana, '%d.%m.%Y') : '',
                11 => (string) ($yaratuvchilar[(int) $r->cmid] ?? ''),
            ], $oquvchilar, (float) $r->bahoturi);
        }

        foreach ($paperlar as $pr) {
            $oquvchilar = $pballar[(int) $pr->sittingid] ?? [];
            if (!$oquvchilar) {
                continue;
            }
            list($guruh, $fan) = topshiriq::guruh_fan(
                (string) $pr->courseidnumber, (string) $pr->coursefullname);
            $yoz([
                1 => (string) $pr->name,
                2 => $guruh !== '' ? $guruh : (string) $pr->groupname,
                3 => $fan,
                4 => $t('im_shakl_qogoz'),
                5 => userdate(strtotime((string) $pr->examdate), '%d.%m.%Y'),
                11 => dashboard::ism($pr->yfirstname ?? null, $pr->ylastname ?? null),
            ], $oquvchilar, (float) $pr->maxscore);
        }
    }

    /**
     * BITTA Moodle imtihonning natijalari — alohida .xlsx (va exit).
     * Har qator: o'quvchi, ID, ball, max, foiz.
     *
     * @param \stdClass $r royxat()/royxat_maktab() qatori (shu imtihon)
     * @param bool $enexammi ingliz tili (IELTS pleyer) imtihonimi
     * @param string $yaratuvchi yaratgan o'qituvchi ismi ('' — noma'lum)
     */
    public static function bitta_yukla(\stdClass $r, bool $enexammi,
            string $yaratuvchi): void {
        global $CFG;
        require_once($CFG->libdir . '/excellib.class.php');
        $t = fn(string $k, $a = null) => get_string($k, 'local_targetzenit', $a);

        $ballar = self::modul_ballar($r->turi, [(int) $r->instanceid]);
        $shakl = $enexammi ? $t('im_shakl_en')
            : ($r->tur === 'test' ? $t('im_shakl_test') : $t('im_shakl_yoz'));
        $sana = (int) $r->duedate ?: (int) $r->ochilish;
        self::bitta_varaq((string) $r->name,
            (string) $r->guruh . ($r->fan !== '' ? ' — ' . $r->fan : '')
            . ' · ' . $shakl
            . ($sana ? ' · ' . userdate($sana, '%d.%m.%Y') : '')
            . ($yaratuvchi !== '' ? ' · ' . $t('teacher') . ': ' . $yaratuvchi : ''),
            $ballar[(int) $r->instanceid] ?? [], (float) $r->bahoturi);
    }

    /**
     * BITTA paper (qog'oz) imtihon natijalari — alohida .xlsx (va exit).
     *
     * @param \stdClass $pr paper_royxat() qatori
     */
    public static function paper_bitta_yukla(\stdClass $pr): void {
        global $CFG;
        require_once($CFG->libdir . '/excellib.class.php');
        $t = fn(string $k, $a = null) => get_string($k, 'local_targetzenit', $a);

        $ballar = self::paper_ballar([(int) $pr->sittingid]);
        list($guruh, $fan) = topshiriq::guruh_fan(
            (string) $pr->courseidnumber, (string) $pr->coursefullname);
        $kim = dashboard::ism($pr->yfirstname ?? null, $pr->ylastname ?? null);
        self::bitta_varaq((string) $pr->name,
            ($guruh !== '' ? $guruh : (string) $pr->groupname)
            . ($fan !== '' ? ' — ' . $fan : '')
            . ' · ' . $t('im_shakl_qogoz') . ' · ' . (string) $pr->turi
            . ' · ' . userdate(strtotime((string) $pr->examdate), '%d.%m.%Y')
            . ($kim !== '' ? ' · ' . $t('teacher') . ': ' . $kim : ''),
            $ballar[(int) $pr->sittingid] ?? [], (float) $pr->maxscore);
    }

    /** Yakka imtihon faylining umumiy chizuvchisi (va exit). */
    protected static function bitta_varaq(string $nom, string $izohqator,
            array $oquvchilar, float $max): void {
        $t = fn(string $k, $a = null) => get_string($k, 'local_targetzenit', $a);

        $wb = new \MoodleExcelWorkbook(clean_filename($nom));
        $fsarlavha = $wb->add_format(['bold' => 1, 'size' => 14]);
        $fizoh = $wb->add_format(['color' => 'grey']);
        $fbosh = $wb->add_format(['bold' => 1, 'bg_color' => '#EEEEEE', 'bottom' => 1]);

        $varaq = trim(str_replace(['[', ']', ':', '*', '?', '/', '\\'], ' ',
            \core_text::substr($nom, 0, 31)));
        $ws = $wb->add_worksheet($varaq !== '' ? $varaq : $t('im_xls_results'));
        foreach ([0 => 5, 1 => 32, 2 => 14, 3 => 8, 4 => 8, 5 => 8] as $u => $eni) {
            $ws->set_column($u, $u, $eni);
        }

        $qator = 0;
        $ws->write_string($qator++, 0, $nom, $fsarlavha);
        $ws->write_string($qator++, 0, $izohqator, $fizoh);
        $qator++;
        foreach (['№', $t('bh_student'), $t('bh_xls_id'), $t('bh_score'),
                  $t('im_col_max'), $t('bh_xls_percent')] as $u => $b) {
            $ws->write_string($qator, $u, $b, $fbosh);
        }
        $qator++;

        $n = 0;
        foreach ($oquvchilar as $o) {
            $n++;
            $ws->write_number($qator, 0, $n);
            $ws->write_string($qator, 1, $o['ism']);
            $ws->write_string($qator, 2, $o['idnumber']);
            $ws->write_number($qator, 3, $o['ball']);
            if ($max > 0) {
                $ws->write_number($qator, 4, $max);
                $ws->write_number($qator, 5, round($o['ball'] / $max * 100, 1));
            }
            $qator++;
        }
        if (!$oquvchilar) {
            $ws->write_string($qator, 1, $t('bh_xls_notentered'), $fizoh);
        }
        $wb->close();
        exit;
    }

    /**
     * O'QUVCHI KESIMI: tanlangan o'quvchining barcha imtihon natijalari —
     * .xlsx (va exit). imtihon_oquvchi.php bilan bir xil jadval.
     *
     * @param \stdClass $oquvchi user (firstname, lastname, idnumber)
     * @param string $guruh tanlangan guruh nomi
     * @param array $natijalar imtihon::oquvchi_natijalar() qatorlari
     * @param array $fanlar exam::fanlar() — subjectkey => nomi
     */
    public static function oquvchi_yukla(\stdClass $oquvchi, string $guruh,
            array $natijalar, array $fanlar): void {
        global $CFG;
        require_once($CFG->libdir . '/excellib.class.php');
        $t = fn(string $k, $a = null) => get_string($k, 'local_targetzenit', $a);

        $ism = dashboard::ism($oquvchi->firstname, $oquvchi->lastname);
        $wb = new \MoodleExcelWorkbook(clean_filename($ism . ' ' . date('Y-m-d')));
        $fsarlavha = $wb->add_format(['bold' => 1, 'size' => 14]);
        $fizoh = $wb->add_format(['color' => 'grey']);
        $fbosh = $wb->add_format(['bold' => 1, 'bg_color' => '#EEEEEE', 'bottom' => 1]);

        $ws = $wb->add_worksheet($t('im_oq_nav'));
        foreach ([0 => 5, 1 => 12, 2 => 20, 3 => 36, 4 => 8, 5 => 18,
                  6 => 20, 7 => 8, 8 => 8, 9 => 8, 10 => 9] as $u => $eni) {
            $ws->set_column($u, $u, $eni);
        }

        $qator = 0;
        $ws->write_string($qator++, 0, $ism, $fsarlavha);
        $ws->write_string($qator++, 0, $guruh . ' · '
            . (string) $oquvchi->idnumber . ' · ' . userdate(time(), '%d.%m.%Y'),
            $fizoh);
        $qator++;

        foreach (['№', $t('im_col_date'), $t('im_xls_fan'), $t('im_col_exam'),
                  $t('im_xls_nizom'), $t('im_oq_chorak'), $t('im_xls_shakl'),
                  $t('bh_score'), $t('im_col_max'), $t('bh_xls_percent'),
                  $t('im_oq_baho5')] as $u => $b) {
            $ws->write_string($qator, $u, $b, $fbosh);
        }
        $qator++;

        $n = 0;
        foreach ($natijalar as $r) {
            $n++;
            $ws->write_number($qator, 0, $n);
            $ws->write_string($qator, 1,
                $r->sana ? userdate($r->sana, '%d.%m.%Y') : '');
            $ws->write_string($qator, 2,
                (string) ($fanlar[$r->fankey] ?? $r->fankey));
            $ws->write_string($qator, 3, $r->nom);
            $ws->write_string($qator, 4, $r->turi);
            $ws->write_string($qator, 5, $r->chorak);
            $ws->write_string($qator, 6, $t('im_shakl_' . $r->shakl));
            if ($r->ball !== null) {
                $ws->write_number($qator, 7, $r->ball);
            } else {
                $ws->write_string($qator, 7, $t('bh_holat_' . $r->holat), $fizoh);
            }
            $ws->write_number($qator, 8, $r->max);
            if ($r->foiz !== null) {
                $ws->write_number($qator, 9, $r->foiz);
            }
            if ($r->baho5 !== null) {
                $ws->write_number($qator, 10, $r->baho5);
            }
            $qator++;
        }
        $wb->close();
        exit;
    }

    /**
     * Modul ballari: [instanceid => [['ism','idnumber','ball'], ...]].
     * quiz: yakuniy baho ({quiz_grades}); assign: eng yuqori baholangan
     * urinish (import_ballar bilan bir xil qoida).
     */
    protected static function modul_ballar(string $modul, array $ids): array {
        global $DB;
        $ids = array_values($ids);
        if (!$ids) {
            return [];
        }
        list($in, $p) = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED);
        if ($modul === 'quiz') {
            $sql = "SELECT g.id, g.quiz AS instanceid, g.grade,
                           u.firstname, u.lastname, u.idnumber
                      FROM {quiz_grades} g
                      JOIN {user} u ON u.id = g.userid
                     WHERE g.grade IS NOT NULL AND g.quiz $in
                  ORDER BY g.quiz, u.lastname, u.firstname";
        } else {
            $sql = "SELECT g.id, g.assignment AS instanceid, g.grade,
                           u.firstname, u.lastname, u.idnumber
                      FROM {assign_grades} g
                      JOIN {user} u ON u.id = g.userid
                      JOIN (SELECT assignment, userid, MAX(grade) AS grade
                              FROM {assign_grades}
                             WHERE grade IS NOT NULL AND grade >= 0
                          GROUP BY assignment, userid) m
                           ON m.assignment = g.assignment
                          AND m.userid = g.userid AND m.grade = g.grade
                     WHERE g.assignment $in
                  ORDER BY g.assignment, u.lastname, u.firstname, g.id";
        }
        $out = [];
        $korildi = [];
        $rs = $DB->get_recordset_sql($sql, $p);
        foreach ($rs as $r) {
            // assign: bir xil eng yuqori ball ikki urinishda bo'lsa — bittasi.
            $kalit = $r->instanceid . '-' . $r->idnumber . '-' . $r->lastname . $r->firstname;
            if (isset($korildi[$kalit])) {
                continue;
            }
            $korildi[$kalit] = true;
            $out[(int) $r->instanceid][] = [
                'ism' => dashboard::ism($r->firstname, $r->lastname),
                'idnumber' => (string) $r->idnumber,
                'ball' => round((float) $r->grade, 2),
            ];
        }
        $rs->close();
        return $out;
    }

    /** Qog'oz imtihon ballari: [sittingid => [['ism','idnumber','ball'], ...]]. */
    protected static function paper_ballar(array $sittingids): array {
        global $DB;
        $sittingids = array_values($sittingids);
        if (!$sittingids) {
            return [];
        }
        list($in, $p) = $DB->get_in_or_equal($sittingids, SQL_PARAMS_NAMED);
        $out = [];
        $rs = $DB->get_recordset_sql("
            SELECT r.id, r.sittingid, r.score,
                   u.firstname, u.lastname, u.idnumber
              FROM {local_targetzenit_exam_result} r
              JOIN {user} u ON u.id = r.studentid
             WHERE r.score IS NOT NULL AND r.sittingid $in
          ORDER BY r.sittingid, u.lastname, u.firstname", $p);
        foreach ($rs as $r) {
            $out[(int) $r->sittingid][] = [
                'ism' => dashboard::ism($r->firstname, $r->lastname),
                'idnumber' => (string) $r->idnumber,
                'ball' => round((float) $r->score, 2),
            ];
        }
        $rs->close();
        return $out;
    }
}
