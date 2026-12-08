<?php
// O'QUV REJA (KTP) — O'QITUVCHINING O'ZI KIRITADI (KTP_OQITUVCHI_ARXITEKTURA.md).
//
// 2026-12-08 gacha reja Frappe'dan kelardi (zavuch Excel -> push_mavzular).
// Foydalanuvchi qarori bilan Frappe UZILDI: yagona kirish eshigi — reja.php,
// saqlash esa o'sha `_mavzu` jadvaliga. Shunda biriktirish (`mavzu::biriktir`),
// qamrov, jurnal paneli va ishstoli kartasi O'ZGARMAY ishlayveradi.
//
// Bu klass sahifaning "dvijogi": o'qituvchi juftliklari, chorak slotlari,
// saqlash (birlashtirish bilan), Excel namuna/o'qish. Sahifa (reja.php) faqat
// chizadi va ruxsat tekshiradi.

namespace local_targetzenit;

defined('MOODLE_INTERNAL') || die();

class reja {

    /** Mavzu matni uzunligi — `_lesson.topic` bilan bir xil chegara. */
    const MAVZU_MAX = 1000;

    /**
     * O'qituvchining (fan, guruh) juftliklari — joriy yil jadvalidan.
     *
     * Manba `_slot`: jadvalda yo'q juftlikka reja kiritib bo'lmaydi
     * (mavzu.php dagi «jadvalda bu fandan dars yo'q» ogohlantirishining
     * oldini sahifaning o'zi oladi).
     *
     * DIQQAT — `get_recordset_sql`: `get_records_sql` natijani birinchi
     * ustun bo'yicha kalitlaydi va takrorlangan subjectkey qatorlarni
     * JIMGINA yutib yuboradi (plagindagi takrorlanuvchi tuzoq, mavzu.php
     * va reyting.php da izohlangan).
     *
     * @return array [['fan','fannomi','guruh','guruhnomi'], ...]
     */
    public static function juftliklar(string $year, ?int $userid = null): array {
        global $DB;

        $shart = 's.academicyear = :y';
        $params = ['y' => $year];
        if ($userid !== null) {
            $shart .= ' AND s.teacheruserid = :u';
            $params['u'] = $userid;
        }
        $rs = $DB->get_recordset_sql("
            SELECT s.subjectkey, s.groupkey,
                   MAX(s.subjectname) AS subjectname, MAX(s.groupname) AS groupname
              FROM {local_targetzenit_slot} s
             WHERE $shart
          GROUP BY s.subjectkey, s.groupkey
          ORDER BY MAX(s.subjectname), MAX(s.groupname)", $params);

        $out = [];
        foreach ($rs as $r) {
            $out[] = [
                'fan' => (string) $r->subjectkey,
                'fannomi' => (string) ($r->subjectname ?: $r->subjectkey),
                'guruh' => (string) $r->groupkey,
                'guruhnomi' => (string) ($r->groupname ?: $r->groupkey),
            ];
        }
        $rs->close();
        return $out;
    }

    /** Shu juftlikda shu odam dars beradimi (jadval bo'yicha). */
    public static function ozimniki(string $year, string $fan, string $guruh,
                                     int $userid): bool {
        global $DB;
        return $DB->record_exists('local_targetzenit_slot', [
            'academicyear' => $year, 'subjectkey' => $fan,
            'groupkey' => $guruh, 'teacheruserid' => $userid,
        ]);
    }

    /**
     * Chorakdagi dars slotlari + hozir biriktirilgan reja (tahrir uchun).
     *
     * LEFT JOIN `_mavzu`: slotda mavzu bo'lsa uning bo'lim/dars turi ham
     * kirsin — jadval-formada kataklar to'ldirilgan holda ochiladi.
     */
    public static function slotlar(string $year, string $fan, string $guruh,
                                    string $boshi, string $oxiri): array {
        global $DB;
        return $DB->get_records_sql("
            SELECT s.id, s.lessondate, s.dayno, s.lessonno, s.starttime,
                   s.mavzu, s.mavzuid, m.bolim, m.darsturi
              FROM {local_targetzenit_slot} s
         LEFT JOIN {local_targetzenit_mavzu} m ON m.id = s.mavzuid
             WHERE s.academicyear = :y AND s.subjectkey = :fan
               AND s.groupkey = :guruh
               AND s.lessondate >= :a AND s.lessondate <= :b
          ORDER BY s.lessondate ASC, s.lessonno ASC",
            ['y' => $year, 'fan' => $fan, 'guruh' => $guruh,
             'a' => $boshi, 'b' => $oxiri]);
    }

    /**
     * Jadval-formadan kelgan kataklarni reja qatorlariga aylantiradi.
     *
     * Kataklar slot (sana) tartibida keladi. Qoidalar:
     *  - bo'sh mavzu katagi TASHLAB yuboriladi (oraliqda bo'lsa — ogohlantirish:
     *    mavzular ketma-ket suriladi, `biriktir()` bo'shliqni bilmaydi);
     *  - KETMA-KET bir xil (bo'lim+mavzu+dars turi) kataklar BITTA qatorga
     *    birlashadi, `soat` yig'iladi — Excel semantikasi bilan bir xil
     *    (soat = mavzu necha darsni egallaydi).
     *
     * @param array $kataklar [['bolim','mavzu','darsturi'], ...] slot tartibida
     * @return array ['rows' => [...], 'oraliq_bosh' => int]
     */
    public static function kataklardan(array $kataklar): array {
        $rows = [];
        $bosh = 0;          // to'ldirilgan kataklar ORASIDAGI bo'shlar
        $oxirgi_tolgan = -1;
        foreach (array_values($kataklar) as $i => $k) {
            $mavzu = trim((string) ($k['mavzu'] ?? ''));
            if ($mavzu === '') {
                continue;
            }
            if ($oxirgi_tolgan >= 0 && $i - $oxirgi_tolgan > 1) {
                $bosh += $i - $oxirgi_tolgan - 1;
            }
            $oxirgi_tolgan = $i;

            $bolim = trim((string) ($k['bolim'] ?? ''));
            $turi = trim((string) ($k['darsturi'] ?? ''));
            $oxirgi = $rows ? $rows[count($rows) - 1] : null;
            if ($oxirgi && $oxirgi['mavzu'] === $mavzu
                    && $oxirgi['bolim'] === $bolim && $oxirgi['darsturi'] === $turi) {
                $rows[count($rows) - 1]['soat']++;
                continue;
            }
            $rows[] = ['bolim' => $bolim, 'mavzu' => $mavzu,
                       'soat' => 1, 'darsturi' => $turi];
        }
        return ['rows' => $rows, 'oraliq_bosh' => $bosh];
    }

    /**
     * Rejani saqlaydi va DARHOL darslarga biriktiradi.
     *
     * ALMASHTIRISH QOIDASI eski push bilan bir xil: faqat berilgan
     * (fan, guruh, chorak) uchliklari almashadi — boshqa choraklar va
     * boshqa juftliklar joyida qoladi. Shuning uchun chorak-chorak
     * tayyorlash xavfsiz.
     *
     * @param array $choraklar [chorak => rows] (rows: bolim/mavzu/soat/darsturi)
     * @return array hisobot
     */
    public static function saqla(string $year, string $fan, string $guruh,
                                  array $choraklar, int $userid): array {
        global $DB;

        $now = time();
        $ochirildi = 0;
        $qoshildi = 0;
        foreach ($choraklar as $chorak => $rows) {
            $shart = ['academicyear' => $year, 'subjectkey' => $fan,
                      'groupkey' => $guruh, 'chorak' => (int) $chorak];
            $ochirildi += $DB->count_records('local_targetzenit_mavzu', $shart);
            $DB->delete_records('local_targetzenit_mavzu', $shart);

            $tartib = 0;
            foreach ($rows as $r) {
                $mavzu = trim((string) $r['mavzu']);
                if ($mavzu === '') {
                    continue;
                }
                $tartib++;
                $DB->insert_record('local_targetzenit_mavzu', (object) [
                    'academicyear' => $year,
                    'subjectkey' => $fan,
                    'groupkey' => $guruh,
                    'chorak' => (int) $chorak,
                    'tartib' => $tartib,
                    'bolim' => \core_text::substr(trim((string) ($r['bolim'] ?? '')), 0, 255),
                    'mavzu' => \core_text::substr($mavzu, 0, self::MAVZU_MAX),
                    'soat' => max((int) ($r['soat'] ?? 1), 1),
                    'darsturi' => \core_text::substr(trim((string) ($r['darsturi'] ?? '')), 0, 50),
                    'frappereja' => '',
                    'muallifid' => $userid,
                    'timemodified' => $now,
                ]);
                $qoshildi++;
            }
        }

        // Darhol biriktirish — FAQAT shu juftlik (idempotent: o'zgarmagan
        // slotga yozilmaydi, `juftlikni_biriktir` ichida solishtiriladi).
        $hisobot = mavzu::biriktir($year,
            ['subjectkey' => $fan, 'groupkey' => $guruh]);

        return [
            'ochirildi' => $ochirildi,
            'qoshildi' => $qoshildi,
            'biriktirildi' => $hisobot['biriktirildi'],
            'bosh_slot' => $hisobot['bosh_slot'],
            'sigmagan' => $hisobot['sigmagan'],
            'ogohlantirish' => $hisobot['ogohlantirish'],
        ];
    }

    /** Juftlikda choraksiz (chorak=0, eski Frappe «yillik») qatorlar bormi? */
    public static function yillik_bor(string $year, string $fan, string $guruh): bool {
        global $DB;
        return $DB->record_exists('local_targetzenit_mavzu', [
            'academicyear' => $year, 'subjectkey' => $fan,
            'groupkey' => $guruh, 'chorak' => 0,
        ]);
    }

    // ================================================================ EXCEL

    /**
     * Varaq nomidan chorak raqami: «1-chorak» -> 1; mos kelmasa 0.
     *
     * Qo'llanma/Iyun kabi varaqlar ataylab 0 qaytaradi — ular yuklanmaydi
     * (chorak kalendari 1..4; iyun takrorlashi kalendar tashqarisida).
     */
    public static function varaq_choragi(string $nom): int {
        if (preg_match('/(?<!\d)([1-4])(?!\d)\s*[-–—]?\s*(chorak|четверт|term|quarter)/iu',
                $nom, $m)) {
            return (int) $m[1];
        }
        // «chorak 1», «Term 1», «Q1» — so'z oldinda turgan variantlar.
        if (preg_match('/(chorak|четверт|term|quarter|q)\w*\s*[-–—]?\s*(?<!\d)([1-4])(?!\d)/iu',
                $nom, $m)) {
            return (int) $m[2];
        }
        // Varaq shunchaki «1».."4" deb nomlangan bo'lsa ham qabul qilamiz —
        // o'qituvchi o'z faylini yasaganda eng tabiiy nom shu.
        $toza = trim($nom);
        if (preg_match('/^[1-4]$/', $toza)) {
            return (int) $toza;
        }
        return 0;
    }

    /**
     * Yuklangan Excel'ni o'qiydi: [chorak => rows].
     *
     * Kutilgan tuzilish — namuna bilan bir xil: varaq nomi «N-chorak»,
     * 1-qator sarlavha, ustunlar:
     *   № | Sana (ma'lumot uchun) | Bo'lim | Mavzu | Soat | Dars turi
     * «Sana» ustuni bo'lmasa (qo'lda yasalgan 5 ustunli fayl) ham qabul
     * qilinadi — ustun o'rni sarlavhadan aniqlanadi.
     *
     * Sana IMPORTDA O'QILMAYDI: sanani jadval boshqaradi (bayram/almashtirish
     * bo'lsa mavzular avtomatik suriladi) — mavzu.php boshidagi tamoyil.
     */
    public static function excel_oqi(string $filepath): array {
        $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($filepath);

        // Tashxis uchun: nima topilgani XATO XABARIDA ko'rinishi kerak —
        // «varaqlar topilmadi» bilan «varaqlar bor, lekin bo'sh» ikki xil
        // muammo, foydalanuvchi qaysi biri ekanini bilishi shart.
        $nomlar = $spreadsheet->getSheetNames();
        $chorakli = 0;

        $out = [];
        foreach ($nomlar as $varaqnomi) {
            $chorak = self::varaq_choragi($varaqnomi);
            if (!$chorak) {
                continue;
            }
            $chorakli++;
            $satrlar = $spreadsheet->getSheetByName($varaqnomi)
                ->toArray(null, true, false, false);
            if (!$satrlar) {
                continue;
            }

            // Sarlavhadan ustun o'rinlarini aniqlaymiz. «Sana» bo'lmasa
            // hamma keyingi ustun bitta chapga suriladi.
            $sarlavha = array_map(
                static fn($v) => \core_text::strtolower(trim((string) $v)),
                $satrlar[0]);
            $sanabor = false;
            foreach ($sarlavha as $s) {
                if (strpos($s, 'sana') !== false || strpos($s, 'дата') !== false
                        || strpos($s, 'date') !== false) {
                    $sanabor = true;
                    break;
                }
            }
            $u = $sanabor
                ? ['bolim' => 2, 'mavzu' => 3, 'soat' => 4, 'darsturi' => 5]
                : ['bolim' => 1, 'mavzu' => 2, 'soat' => 3, 'darsturi' => 4];

            $rows = [];
            foreach (array_slice($satrlar, 1) as $r) {
                $mavzu = trim((string) ($r[$u['mavzu']] ?? ''));
                if ($mavzu === '') {
                    continue;       // bo'sh qator — oldindan raqamlangan namuna qoldig'i
                }
                $rows[] = [
                    'bolim' => trim((string) ($r[$u['bolim']] ?? '')),
                    'mavzu' => $mavzu,
                    'soat' => max((int) ($r[$u['soat']] ?? 1), 1),
                    'darsturi' => trim((string) ($r[$u['darsturi']] ?? '')),
                ];
            }
            if ($rows) {
                $out[$chorak] = $rows;
            }
        }
        return ['choraklar' => $out, 'chorakli_varaqlar' => $chorakli,
                'varaq_nomlari' => $nomlar];
    }

    /**
     * Excel NAMUNA — tanlangan juftlik uchun dinamik yasaladi va yuboriladi
     * (exit). Foydalanuvchi talabi (2026-12-08): «har bir o'qituvchi Excel
     * namuna ola olsin, o'sha namunaga qarab ish rejasini tayyorlasin».
     *
     * Umumiy shablon EMAS: har chorak varag'ida qatorlar o'sha chorakdagi
     * HAQIQIY darslar sonicha, sanalari bilan oldindan raqamlangan —
     * o'qituvchi nechta mavzu sig'ishini taxmin qilmaydi, ko'rib turadi.
     * Mavjud reja bo'lsa kataklar to'ldirilgan chiqadi (eksport=tahrir davri).
     */
    public static function namuna(string $year, string $fan, string $guruh,
                                   string $fannomi, string $guruhnomi): void {
        global $CFG;
        require_once($CFG->libdir . '/excellib.class.php');

        $t = fn(string $k, $a = null) => get_string($k, 'local_targetzenit', $a);

        $fayl = clean_filename('KTP_' . $fannomi . '_' . $guruhnomi . '_' . $year);
        $wb = new \MoodleExcelWorkbook($fayl);

        $fsarlavha = $wb->add_format(['bold' => 1, 'size' => 13]);
        $fbosh = $wb->add_format(['bold' => 1, 'bg_color' => '#EEEEEE', 'bottom' => 1]);
        $fizoh = $wb->add_format(['color' => 'grey']);

        // --- Qo'llanma varag'i
        $ws = $wb->add_worksheet($t('reja_xls_guide'));
        $ws->set_column(0, 0, 110);
        $q = 0;
        $ws->write_string($q++, 0, $t('reja_xls_title',
            (object) ['fan' => $fannomi, 'guruh' => $guruhnomi, 'yil' => $year]),
            $fsarlavha);
        foreach (explode("\n", $t('reja_xls_rules')) as $satr) {
            $ws->write_string($q++, 0, $satr);
        }

        // --- Chorak varaqlari
        $boshlar = ['№', $t('reja_col_sana'), $t('reja_col_bolim'),
            $t('reja_col_mavzu'), $t('reja_col_soat'), $t('reja_col_turi')];
        $enlar = [5, 24, 22, 80, 6, 14];

        foreach (mavzu::choraklar($year) as $raqam => $ch) {
            $ws = $wb->add_worksheet($raqam . '-chorak');
            foreach ($enlar as $ustun => $eni) {
                $ws->set_column($ustun, $ustun, $eni);
            }
            foreach ($boshlar as $ustun => $b) {
                $ws->write_string(0, $ustun, $b, $fbosh);
            }

            $slotlar = self::slotlar($year, $fan, $guruh,
                (string) $ch['boshi'], (string) $ch['oxiri']);
            $qator = 1;
            $n = 0;
            foreach ($slotlar as $s) {
                $n++;
                $ws->write_number($qator, 0, $n);
                $ws->write_string($qator, 1,
                    userdate(strtotime($s->lessondate), '%d.%m.%Y') . ' '
                    . timetable::kun_nomi((int) $s->dayno) . ' · '
                    . $s->lessonno . '-' . $t('reja_para'), $fizoh);
                $ws->write_string($qator, 2, (string) ($s->bolim ?? ''));
                $ws->write_string($qator, 3, (string) ($s->mavzu ?? ''));
                $ws->write_number($qator, 4, 1);
                $ws->write_string($qator, 5, (string) ($s->darsturi ?? ''));
                $qator++;
            }
            if (!$n) {
                // Bu chorakda juftlikning darsi yo'q — bo'sh varaq savol
                // tug'dirmasin.
                $ws->write_string(1, 1, $t('reja_noslots'), $fizoh);
            }
        }

        $wb->close();
        exit;
    }
}
