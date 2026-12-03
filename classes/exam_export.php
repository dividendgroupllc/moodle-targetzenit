<?php
// BAHOLASH NATIJALARINI EXCEL'GA YUKLASH.
//
// Sahifa javob beradigan savol: «shu imtihonda qaysi guruh (kimning guruhi)
// qanday yozdi — har bir o'quvchi ism-familiyasi bilan?» Koordinator buni
// rahbariyatga/ota-onalar majlisiga olib chiqadi, shuning uchun fayl
// tayyor hisobot ko'rinishida bo'lishi kerak, xom dump emas.
//
// QOIDA: bu klass HECH NARSA YOZMAYDI (bazaga) — faqat o'qiydi va faylni
// yuboradi. Ma'lumot manbalari ballsetka bilan BIR XIL (`lesson::students`,
// `exam::results`) — ekranda ko'ringan bilan fayldagi farq qilmasin.

namespace local_targetzenit;

defined('MOODLE_INTERNAL') || die();

class exam_export {

    /**
     * Baholash natijalarini .xlsx qilib yuboradi va chiqadi (exit).
     *
     * RUXSAT sahifadagi bilan bir xil qamrovda: koordinator (`manageexams`)
     * hamma guruhni oladi; fan o'qituvchisi (`$mening` — o'z kurslari)
     * faqat o'z guruhlarini. Qamrovdan tashqari so'rov — xato.
     *
     * @param int $examid baholash
     * @param array|null $mening o'qituvchi kurslari (null = koordinator)
     */
    public static function yukla(int $examid, ?array $mening = null): void {
        global $CFG;

        require_once($CFG->libdir . '/excellib.class.php');

        $t = fn(string $k, $a = null) => get_string($k, 'local_targetzenit', $a);

        $exam = exam::get($examid);
        if (!$exam) {
            throw new \moodle_exception('bh_noexam', 'local_targetzenit');
        }

        $sittings = exam::sittings($examid);
        // «bekor» guruh fayga tushmaydi: natijalari o'chirilgan, ro'yxatda
        // ham ko'rinmaydi — faylda paydo bo'lsa chalkashlik.
        $sittings = array_filter($sittings, fn($s) => $s->status !== 'bekor');
        if ($mening !== null) {
            $sittings = array_filter($sittings,
                fn($s) => in_array((int) $s->courseid, $mening, true));
            if (!$sittings) {
                // O'qituvchining bu baholashda guruhi yo'q — URL qo'lda
                // terilgan. Fayl o'rniga ruxsat xatosi.
                throw new \moodle_exception('nopermissions', 'error', '',
                    $t('bh_nav'));
            }
        }

        // Guruh -> o'qituvchi: slot (haqiqatda dars o'tgan), bo'lmasa jadval
        // (reja) — hisobot varag'idagi bilan bitta mantiq.
        $cids = array_map(fn($s) => (int) $s->courseid, $sittings);
        $oqituvchilar = hisobot::oqituvchilar(array_values($cids),
            (string) $exam->academicyear);

        $fanlar = exam::fanlar((string) $exam->academicyear);
        $fannomi = $fanlar[$exam->subjectkey] ?? $exam->subjectkey;
        $max = (int) $exam->maxscore;

        // --- fayl
        $nom = clean_filename($exam->name . ' ' . $exam->examdate);
        $wb = new \MoodleExcelWorkbook($nom);

        $fsarlavha = $wb->add_format(['bold' => 1, 'size' => 14]);
        $fizoh = $wb->add_format(['color' => 'grey']);
        $fbosh = $wb->add_format(['bold' => 1, 'bg_color' => '#EEEEEE',
            'bottom' => 1]);
        $fguruh = $wb->add_format(['bold' => 1]);

        // Varaq nomi: Excel 31 belgidan uzunini va []:*?/\ ni qabul qilmaydi.
        $varaq = trim(str_replace(['[', ']', ':', '*', '?', '/', '\\'], ' ',
            \core_text::substr((string) $exam->name, 0, 31)));
        $ws = $wb->add_worksheet($varaq !== '' ? $varaq : 'Natijalar');

        // Ustun kengliklari — ism va o'qituvchi ustunlari siqilib qolmasin.
        foreach ([0 => 5, 1 => 16, 2 => 24, 3 => 32, 4 => 14, 5 => 8,
                  6 => 12, 7 => 8, 8 => 24] as $ustun => $eni) {
            $ws->set_column($ustun, $ustun, $eni);
        }

        // --- sarlavha bloki
        $qator = 0;
        $ws->write_string($qator++, 0, (string) $exam->name, $fsarlavha);
        $ws->write_string($qator++, 0,
            $t('bh_turi_' . $exam->turi) . ' · ' . $exam->termname
            . ' · ' . $fannomi
            . ' · ' . userdate(strtotime($exam->examdate), '%d.%m.%Y')
            . ' · ' . $t('bh_maxscore') . ': ' . $max, $fizoh);
        $qator++;

        // --- jadval boshi
        $boshlar = ['№', $t('bh_group'), $t('teacher'), $t('bh_student'),
            $t('bh_xls_id'), $t('bh_score'), $t('bh_maxscore'),
            $t('bh_xls_percent'), $t('bh_state')];
        foreach ($boshlar as $u => $b) {
            $ws->write_string($qator, $u, $b, $fbosh);
        }
        $qator++;

        foreach ($sittings as $s) {
            $context = \context_course::instance((int) $s->courseid,
                IGNORE_MISSING);
            if (!$context) {
                continue;
            }
            $oquvchilar = lesson::students($context);
            $natijalar = exam::results((int) $s->id);
            $oqituvchi = $oqituvchilar[(int) $s->courseid] ?? '';

            $n = 0;
            foreach ($oquvchilar as $o) {
                $r = $natijalar[(int) $o->id] ?? null;
                $n++;

                $ws->write_number($qator, 0, $n);
                $ws->write_string($qator, 1, (string) $s->groupname, $fguruh);
                $ws->write_string($qator, 2, $oqituvchi);
                $ws->write_string($qator, 3,
                    dashboard::ism($o->firstname, $o->lastname));
                $ws->write_string($qator, 4, (string) $o->idnumber);

                if ($r && $r->score !== null) {
                    $ws->write_number($qator, 5, (float) $r->score);
                    $ws->write_number($qator, 6, $max);
                    if ($max > 0) {
                        $ws->write_number($qator, 7,
                            round((float) $r->score / $max * 100, 1));
                    }
                    $ws->write_string($qator, 8, $t('bh_holat_' . $r->holat)
                        . ((int) $r->capped === 1 ? ' · ' . $t('bh_capped') : ''));
                } else {
                    $ws->write_number($qator, 6, $max);
                    // Ball yo'q — sabab holatda bo'lishi mumkin (uzrli/ozod),
                    // bo'lmasa «kiritilmagan»: bo'sh katak savol tug'diradi.
                    $ws->write_string($qator, 8, $r
                        ? $t('bh_holat_' . $r->holat)
                        : $t('bh_xls_notentered'), $fizoh);
                }
                $qator++;
            }

            // Guruh BO'SH bo'lsa ham qatori ko'rinsin — «fayldan tushib
            // qoldi» deb o'ylanmasin (ballsetka'dagi bo'sh guruh izohi
            // bilan bir xil sabab).
            if (!$oquvchilar) {
                $ws->write_string($qator, 1, (string) $s->groupname, $fguruh);
                $ws->write_string($qator, 2, $oqituvchi);
                $ws->write_string($qator, 3, $t('bh_nostudents'), $fizoh);
                $qator++;
            }
        }

        $wb->close();
        exit;
    }
}
