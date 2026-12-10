<?php
// ICHKI CRM 3-BOSQICH: XAVOTIR → ISH (early alert + case management).
//
// Istalgan xodim o'quvchi haqida 2 daqiqalik xavotir yozadi → kategoriya
// bo'yicha AVTO-MARSHRUT (tutor / zavuch / psixolog) → ish (xcase, SLA
// muddat) ochiladi yoki mavjud ochiq ishga ULANADI (bitta o'quvchi+kategoriya
// = bitta ochiq ish) → insert-only xronologiya → xulosa bilan yopiladi,
// xavotir mualliflari natijani push bilan biladi (Starfish "loop closure").
// To'liq qoidalar: ICHKI_CRM_ARXITEKTURA.md; naqsh manbai: CPOMS/Navigate360.
//
// MAXFIYLIK: maxfiy ish (Oilaviy, Xavfsizlik yoki qo'lda belgi) faqat
// mas'ul + zavuch/direktor/CEO + psixolog rolı + o'sha ishga xavotir yozgan
// muallifga ko'rinadi; boshqa o'qituvchi 360 kartada faqat FAKTNI ko'radi.

namespace local_targetzenit;

defined('MOODLE_INTERNAL') || die();

class xavotir {

    const DARAJALAR = ['past', 'orta', 'yuqori'];

    // ============================================================ KATEGORIYA

    /** Standart 7 kategoriya (ICHKI_CRM_FUNKSIYALAR.md default qarori). */
    public static function seed(): void {
        global $DB;
        $defaults = [
            // [nom, marshrut, maxfiy, slakun]
            ['Davomat', 'tutor', 0, 3],
            ["O'zlashtirish", 'tutor', 0, 5],
            ['Xulq', 'tutor', 0, 3],
            ["Sog'liq", 'zavuch', 0, 2],
            ['Oilaviy/ijtimoiy', 'psixolog', 1, 5],
            ['Xavfsizlik', 'zavuch', 1, 1],
            ['Boshqa', 'tutor', 0, 5],
        ];
        foreach ($defaults as $i => [$nom, $marshrut, $maxfiy, $sla]) {
            if (!$DB->record_exists('local_targetzenit_xkat', ['nom' => $nom])) {
                $DB->insert_record('local_targetzenit_xkat', (object) [
                    'nom' => $nom, 'marshrut' => $marshrut, 'maxfiy' => $maxfiy,
                    'slakun' => $sla, 'tartib' => $i, 'faol' => 1,
                ]);
            }
        }
    }

    public static function kategoriyalar(bool $faqatfaol = true): array {
        global $DB;
        return $DB->get_records('local_targetzenit_xkat',
            $faqatfaol ? ['faol' => 1] : [], 'tartib, id');
    }

    public static function kategoriya(int $id): ?\stdClass {
        global $DB;
        $r = $DB->get_record('local_targetzenit_xkat', ['id' => $id]);
        return $r ?: null;
    }

    // ============================================================== MARSHRUT

    /**
     * Kategoriya marshruti bo'yicha mas'ulni topadi.
     *
     * tutor → o'quvchining sinf rahbari (topilmasa zavuchga tushadi);
     * zavuch → birinchi tzzam (topilmasa direktor); psixolog → birinchi
     * tzpsixolog (topilmasa zavuch). Oxirgi zaxira — sayt admini: ish
     * HECH QACHON egasiz qolmaydi.
     */
    public static function masul_top(string $marshrut, int $studentid): int {
        if ($marshrut === 'tutor') {
            $xarita = tutor::map((string) timetable::current_year());
            foreach (ish::oquvchi_guruhlari($studentid) as $g) {
                if (!empty($xarita[$g])) {
                    return (int) $xarita[$g];
                }
            }
            $marshrut = 'zavuch';   // guruhsiz/tutorsiz o'quvchi — zavuchga
        }
        if ($marshrut === 'psixolog') {
            $p = bildirishnoma::rol_egalari('tzpsixolog');
            if ($p) {
                return (int) $p[0];
            }
            $marshrut = 'zavuch';
        }
        $z = bildirishnoma::rol_egalari('tzzam');
        if ($z) {
            return (int) $z[0];
        }
        $d = bildirishnoma::rol_egalari('tzdirektor');
        return $d ? (int) $d[0] : (int) get_admin()->id;
    }

    // ================================================================= YOZISH

    /**
     * Xavotir yozish: shu o'quvchi+kategoriyada OCHIQ ish bormi — ulaydi,
     * yo'q — yangi ish ochadi (3.2/4-bo'lim oqimi).
     *
     * @param \stdClass $d studentuserid, kategoriyaid, daraja, matn,
     *                     maxfiy(0/1 qo'shimcha), manba='qolda', avtokod=''
     * @return \stdClass {xavotirid, caseid, yangimi}
     */
    public static function yoz(\stdClass $d): \stdClass {
        global $DB, $USER;

        $matn = trim((string) $d->matn);
        if (\core_text::strlen($matn) < 20) {
            throw new \moodle_exception('error', 'local_targetzenit', '',
                get_string('xv_err_matn', 'local_targetzenit'));
        }
        $kat = self::kategoriya((int) $d->kategoriyaid);
        if (!$kat || !$kat->faol) {
            throw new \moodle_exception('invalidrecord', 'error');
        }
        $student = \core_user::get_user((int) $d->studentuserid);
        if (!$student || $student->deleted) {
            throw new \moodle_exception('invalidrecord', 'error');
        }
        // Faqat O'QUVCHI haqida: xodim haqidagi tashvish bu kanal emas
        // (psixologda xodim case'i bor, rahbariyatga og'zaki/murojaat).
        if (ish::daraja((int) $student->id) !== ish::D_OQUVCHI) {
            throw new \moodle_exception('error', 'local_targetzenit', '',
                get_string('xv_err_oquvchi', 'local_targetzenit'));
        }
        $daraja = in_array((string) $d->daraja, self::DARAJALAR, true)
            ? (string) $d->daraja : 'orta';
        $maxfiy = ((int) $kat->maxfiy || !empty($d->maxfiy)) ? 1 : 0;
        $now = time();

        // Ochiq ish qidirish (yopiq emas — qayta ochilish hisobi bilan).
        $case = $DB->get_record_select('local_targetzenit_xcase',
            "studentuserid = :s AND kategoriyaid = :k AND holat <> 'yopiq'",
            ['s' => $student->id, 'k' => $kat->id], '*', IGNORE_MULTIPLE);
        $yangimi = false;

        if (!$case) {
            $yangimi = true;
            // 30 kun ichida yopilgan ish bo'lsa — qayta ochilish belgisi (C7).
            $eski = $DB->get_records_select('local_targetzenit_xcase',
                "studentuserid = :s AND kategoriyaid = :k AND holat = 'yopiq'
                 AND yopilganvaqti > :ch",
                ['s' => $student->id, 'k' => $kat->id, 'ch' => $now - 30 * DAYSECS],
                'id', 'id', 0, 1);
            $case = (object) [
                'studentuserid' => (int) $student->id,
                'studentidnumber' => (string) $student->idnumber,
                'sinf' => ish::oquvchi_sinfi((int) $student->id),
                'kategoriyaid' => (int) $kat->id,
                'sarlavha' => $kat->nom . ' — ' . fullname($student),
                'masuluserid' => self::masul_top((string) $kat->marshrut, (int) $student->id),
                'holat' => 'ochiq',
                'daraja' => $daraja,
                'maxfiy' => $maxfiy,
                'muddat' => $now + max(1, (int) $kat->slakun) * DAYSECS,
                'eskalatsiya' => 0,
                'qaytaochildi' => $eski ? 1 : 0,
                'timecreated' => $now,
                'timemodified' => $now,
            ];
            $case->id = $DB->insert_record('local_targetzenit_xcase', $case);
        } else {
            // Daraja/maxfiylik faqat KO'TARILADI, tushmaydi.
            $yangilash = ['timemodified' => $now];
            if (array_search($daraja, self::DARAJALAR, true)
                    > array_search((string) $case->daraja, self::DARAJALAR, true)) {
                $yangilash['daraja'] = $daraja;
            }
            if ($maxfiy && !(int) $case->maxfiy) {
                $yangilash['maxfiy'] = 1;
            }
            if ($case->holat === 'kuzatuvda') {
                $yangilash['holat'] = 'ochiq';   // yangi signal — kuzatuvdan qaytadi
            }
            $DB->update_record('local_targetzenit_xcase',
                (object) (['id' => $case->id] + $yangilash));
        }

        $x = (object) [
            'studentuserid' => (int) $student->id,
            'studentidnumber' => (string) $student->idnumber,
            'kategoriyaid' => (int) $kat->id,
            'turi' => 'xavotir',
            'daraja' => $daraja,
            'matn' => $matn,
            'manba' => (string) ($d->manba ?? 'qolda'),
            'avtokod' => $d->avtokod ?? null,
            // Avto-qoidalar muallif=0 bilan yozadi (xavotir_avto.php).
            'muallifid' => (int) ($d->muallifid ?? $USER->id),
            'caseid' => (int) $case->id,
            'holat' => 'ulandi',
            'maxfiy' => $maxfiy,
            'timecreated' => $now,
        ];
        $x->id = $DB->insert_record('local_targetzenit_xavotir', $x);

        self::qadam((int) $case->id, 'xavotir',
            shorten_text($matn, 160), (int) $USER->id);

        // Mas'ulga push — muallifning o'ziga emas.
        if ((int) $case->masuluserid !== (int) ($d->muallifid ?? $USER->id)) {
            bildirishnoma::xcase_hodisa($yangimi ? 'bn_xv_yangi' : 'bn_xv_ulandi',
                (int) $case->masuluserid, (object) [
                    'oquvchi' => fullname($student),
                    'kategoriya' => $kat->nom,
                    'matn' => shorten_text($matn, 120),
                ], (int) $case->id);
        }

        return (object) ['xavotirid' => (int) $x->id, 'caseid' => (int) $case->id,
            'yangimi' => $yangimi];
    }

    // ================================================================= MAQTOV

    /**
     * MAQTOV (Kudos, Starfish B3) — ijobiy signal: ish OCHILMAYDI, marshrut
     * yo'q; xavotir jadvaliga turi='maqtov', kategoriyaid=0 bilan yoziladi,
     * 360 kartada ko'rinadi, o'quvchining tutori push oladi. Tizim faqat
     * "jazo daftari" bo'lib qolmasligi uchun.
     */
    public static function maqtov_yoz(\stdClass $d): int {
        global $DB, $USER;
        $matn = trim((string) $d->matn);
        if (\core_text::strlen($matn) < 10) {
            throw new \moodle_exception('error', 'local_targetzenit', '',
                get_string('xv_err_maqtov', 'local_targetzenit'));
        }
        $student = \core_user::get_user((int) $d->studentuserid);
        if (!$student || $student->deleted
                || ish::daraja((int) $student->id) !== ish::D_OQUVCHI) {
            throw new \moodle_exception('invalidrecord', 'error');
        }
        $id = $DB->insert_record('local_targetzenit_xavotir', (object) [
            'studentuserid' => (int) $student->id,
            'studentidnumber' => (string) $student->idnumber,
            'kategoriyaid' => 0,
            'turi' => 'maqtov',
            'daraja' => 'orta',
            'matn' => $matn,
            'manba' => 'qolda',
            'muallifid' => (int) $USER->id,
            'caseid' => 0,
            'holat' => 'ulandi',
            'maxfiy' => 0,
            'timecreated' => time(),
        ]);
        // Tutor xursand bo'lsin (muallifning o'zi tutor bo'lsa — jim).
        $xarita = tutor::map((string) timetable::current_year());
        foreach (ish::oquvchi_guruhlari((int) $student->id) as $g) {
            $tid = (int) ($xarita[$g] ?? 0);
            if ($tid && $tid !== (int) $USER->id) {
                bildirishnoma::maqtov($tid, (object) [
                    'oquvchi' => fullname($student),
                    'kim' => fullname($USER),
                    'matn' => shorten_text($matn, 140),
                ], (int) $student->id);
                break;
            }
        }
        return (int) $id;
    }

    /** O'quvchining so'nggi maqtovlari (360 karta uchun). */
    public static function maqtovlar(int $studentid, int $limit = 5): array {
        global $DB;
        return $DB->get_records('local_targetzenit_xavotir',
            ['studentuserid' => $studentid, 'turi' => 'maqtov'],
            'timecreated DESC', '*', 0, $limit);
    }

    /**
     * Maqtovlar ro'yxati (xavotirlar.php tabi): zavuch+ — hammasi;
     * tutor — o'z sinfi; qolganlar — o'zi yozganlari.
     */
    public static function maqtov_royxat(int $userid, int $limit = 200): array {
        global $DB;
        $p = [];
        if (ish::hammasi_mumkin($userid)) {
            $where = '1 = 1';
        } else {
            $bolalar = [];
            foreach (ish::tutor_guruhlari($userid) as $g) {
                $bolalar += ish::guruh_oquvchilari($g);
            }
            if ($bolalar) {
                [$in, $p] = $DB->get_in_or_equal(array_keys($bolalar), SQL_PARAMS_NAMED);
                $where = "(x.studentuserid $in OR x.muallifid = :men)";
            } else {
                $where = 'x.muallifid = :men';
            }
            $p['men'] = $userid;
        }
        return $DB->get_records_sql("
            SELECT x.* FROM {local_targetzenit_xavotir} x
             WHERE x.turi = 'maqtov' AND $where
             ORDER BY x.timecreated DESC", $p, 0, $limit);
    }

    // ================================================================= O'QISH

    public static function get(int $caseid): ?\stdClass {
        global $DB;
        $r = $DB->get_record_sql("
            SELECT c.*, k.nom AS kategoriya, k.marshrut
              FROM {local_targetzenit_xcase} c
              JOIN {local_targetzenit_xkat} k ON k.id = c.kategoriyaid
             WHERE c.id = :id", ['id' => $caseid]);
        return $r ?: null;
    }

    public static function xavotirlar(int $caseid): array {
        global $DB;
        return $DB->get_records('local_targetzenit_xavotir',
            ['caseid' => $caseid], 'timecreated, id');
    }

    public static function qadamlar(int $caseid): array {
        global $DB;
        return $DB->get_records('local_targetzenit_xcase_qadam',
            ['caseid' => $caseid], 'vaqt, id');
    }

    /** Qadam — FAQAT INSERT (CPOMS: o'zgartirilmas xronologiya). */
    public static function qadam(int $caseid, string $turi, string $matn, int $userid): void {
        global $DB;
        $DB->insert_record('local_targetzenit_xcase_qadam', (object) [
            'caseid' => $caseid, 'turi' => $turi, 'matn' => $matn,
            'userid' => $userid, 'vaqt' => time(),
        ]);
    }

    /**
     * Ko'rish huquqi.
     *
     * Oddiy ish: mas'ul, nazorat (zavuch+), psixolog roli, o'quvchining
     * tutori, unga dars beradigan o'qituvchi, xavotir mualliflari.
     * MAXFIY ish: faqat mas'ul + nazorat + psixolog + mualliflar
     * (dars o'qituvchisi 360 da faqat FAKTNI ko'radi — edge-case 4).
     */
    public static function korish_mumkin(\stdClass $case, int $userid): bool {
        global $DB;
        if ((int) $case->masuluserid === $userid || ish::hammasi_mumkin($userid)) {
            return true;
        }
        if (in_array($userid, bildirishnoma::rol_egalari('tzpsixolog'), true)) {
            return true;
        }
        $muallif = $DB->record_exists('local_targetzenit_xavotir',
            ['caseid' => $case->id, 'muallifid' => $userid]);
        if ($muallif) {
            return true;
        }
        if ((int) $case->maxfiy) {
            return false;
        }
        return ish::tutorimi($userid, (int) $case->studentuserid)
            || ish::oqituvchisimi($userid, (int) $case->studentuserid);
    }

    /** Yuritish huquqi (izoh/harakat/holat/biriktirish): mas'ul yoki nazorat. */
    public static function yuritish_mumkin(\stdClass $case, int $userid): bool {
        return (int) $case->masuluserid === $userid || ish::hammasi_mumkin($userid);
    }

    // ================================================================ AMALLAR

    public static function izoh(\stdClass $case, int $userid, string $matn,
                                 string $turi = 'izoh'): void {
        self::talab(self::yuritish_mumkin($case, $userid));
        $matn = trim($matn);
        self::talab($matn !== '', 'xv_err_matn_bosh');
        self::talab(in_array($turi, ['izoh', 'harakat', 'otaona'], true));
        self::qadam((int) $case->id, $turi, $matn, $userid);
        self::tegindi($case);
    }

    public static function biriktir(\stdClass $case, int $userid, int $yangi): void {
        global $DB;
        self::talab(self::yuritish_mumkin($case, $userid));
        $u = \core_user::get_user($yangi);
        self::talab($u && !$u->deleted && !$u->suspended
            && ish::daraja($yangi) >= ish::D_XODIM);
        $DB->set_field('local_targetzenit_xcase', 'masuluserid', $yangi,
            ['id' => $case->id]);
        self::qadam((int) $case->id, 'biriktirish', fullname($u), $userid);
        self::tegindi($case);
        if ($yangi !== $userid) {
            bildirishnoma::xcase_hodisa('bn_xv_biriktirildi', $yangi, (object) [
                'sarlavha' => $case->sarlavha,
            ], (int) $case->id);
        }
    }

    /** ochiq ↔ kuzatuvda (mas'ul kuzatishga qo'yadi, yangi signal qaytaradi). */
    public static function holat(\stdClass $case, int $userid, string $yangi): void {
        global $DB;
        self::talab(self::yuritish_mumkin($case, $userid));
        self::talab(in_array($yangi, ['ochiq', 'kuzatuvda'], true)
            && $case->holat !== 'yopiq');
        $DB->set_field('local_targetzenit_xcase', 'holat', $yangi, ['id' => $case->id]);
        self::qadam((int) $case->id, 'holat', $yangi, $userid);
        self::tegindi($case);
    }

    /**
     * Yopish — xulosa MAJBURIY. qarorturi: 'hal' (ish bajarildi) yoki
     * 'asossiz' (xavotir tasdiqlanmadi — mualliflar rad pushini oladi,
     * holat=rad). Har ikkисida mualliflar natijani biladi (loop closure).
     */
    public static function yop(\stdClass $case, int $userid, string $qarorturi,
                                string $xulosa): void {
        global $DB, $USER;
        self::talab(self::yuritish_mumkin($case, $userid));
        self::talab($case->holat !== 'yopiq');
        self::talab(in_array($qarorturi, ['hal', 'asossiz'], true));
        $xulosa = trim($xulosa);
        self::talab(\core_text::strlen($xulosa) >= 10, 'xv_err_xulosa');

        $now = time();
        $DB->update_record('local_targetzenit_xcase', (object) [
            'id' => $case->id, 'holat' => 'yopiq', 'qarorturi' => $qarorturi,
            'xulosa' => $xulosa, 'yopganid' => $userid,
            'yopilganvaqti' => $now, 'timemodified' => $now,
        ]);
        self::qadam((int) $case->id, 'holat', "yopildi ($qarorturi): $xulosa", $userid);

        $mualliflar = [];
        foreach (self::xavotirlar((int) $case->id) as $x) {
            if ($qarorturi === 'asossiz') {
                $DB->set_field('local_targetzenit_xavotir', 'holat', 'rad',
                    ['id' => $x->id]);
            }
            $mualliflar[(int) $x->muallifid] = true;
        }
        unset($mualliflar[$userid]);
        foreach (array_keys($mualliflar) as $uid) {
            bildirishnoma::xcase_hodisa(
                $qarorturi === 'asossiz' ? 'bn_xv_rad' : 'bn_xv_yopildi',
                $uid, (object) [
                    'sarlavha' => $case->sarlavha,
                    'xulosa' => shorten_text($xulosa, 140),
                ], (int) $case->id);
        }
    }

    protected static function tegindi(\stdClass $case): void {
        global $DB;
        $DB->set_field('local_targetzenit_xcase', 'timemodified', time(),
            ['id' => $case->id]);
    }

    protected static function talab(bool $shart, string $kalit = 'ii_err_ruxsat'): void {
        if (!$shart) {
            throw new \moodle_exception('error', 'local_targetzenit', '',
                get_string($kalit, 'local_targetzenit'));
        }
    }

    // ============================================================= RO'YXATLAR

    /**
     * Ro'yxat: $rejim = 'mening' (mas'ul=men YOKI men yozgan xavotir ishi) |
     * 'sinfim' (tutor guruhlari o'quvchilari) | 'hammasi' (zavuch+).
     * Maxfiylik filtri korish_mumkin bilan sahifada emas, SQLda emas —
     * ro'yxat hajmi kichik, PHPda saralash yetarli.
     */
    public static function royxat(int $userid, string $rejim, string $holatf = 'ochiq'): array {
        global $DB;
        $p = [];
        if ($rejim === 'hammasi' && ish::hammasi_mumkin($userid)) {
            $where = '1 = 1';
        } else if ($rejim === 'sinfim') {
            $bolalar = [];
            foreach (ish::tutor_guruhlari($userid) as $g) {
                $bolalar += ish::guruh_oquvchilari($g);
            }
            if (!$bolalar) {
                return [];
            }
            [$in, $p] = $DB->get_in_or_equal(array_keys($bolalar), SQL_PARAMS_NAMED);
            $where = "c.studentuserid $in";
        } else {
            $where = "(c.masuluserid = :men OR EXISTS (
                SELECT 1 FROM {local_targetzenit_xavotir} x
                 WHERE x.caseid = c.id AND x.muallifid = :men2))";
            $p = ['men' => $userid, 'men2' => $userid];
        }
        if ($holatf === 'ochiq') {
            $where .= " AND c.holat <> 'yopiq'";
        } else if ($holatf === 'kechikkan') {
            $where .= " AND c.holat <> 'yopiq' AND c.muddat < :now";
            $p['now'] = time();
        } else if ($holatf === 'yopiq') {
            $where .= " AND c.holat = 'yopiq'";
        }
        $rows = $DB->get_records_sql("
            SELECT c.*, k.nom AS kategoriya
              FROM {local_targetzenit_xcase} c
              JOIN {local_targetzenit_xkat} k ON k.id = c.kategoriyaid
             WHERE $where
             ORDER BY c.muddat, c.id", $p, 0, 400);
        // Maxfiylik: ko'rish huquqi bo'lmagan qatorlar chiqarilmaydi.
        return array_filter($rows, fn($c) => self::korish_mumkin($c, $userid));
    }

    /** 360 karta uchun: o'quvchining ishlari + ko'rinmaydigan maxfiylar SONI. */
    public static function oquvchi_ishlari(int $studentid, int $userid): array {
        global $DB;
        $rows = $DB->get_records_sql("
            SELECT c.*, k.nom AS kategoriya
              FROM {local_targetzenit_xcase} c
              JOIN {local_targetzenit_xkat} k ON k.id = c.kategoriyaid
             WHERE c.studentuserid = :s
             ORDER BY c.timemodified DESC", ['s' => $studentid], 0, 20);
        $korinadi = [];
        $yashirin = 0;
        foreach ($rows as $c) {
            if (self::korish_mumkin($c, $userid)) {
                $korinadi[] = $c;
            } else if ($c->holat !== 'yopiq') {
                $yashirin++;
            }
        }
        return ['ishlar' => $korinadi, 'maxfiy_soni' => $yashirin];
    }

    /** Plitalar: [ochiq, kechikkan, menda, oy_yopildi]. */
    public static function stats(int $userid): array {
        global $DB;
        return [
            'ochiq' => $DB->count_records_select('local_targetzenit_xcase',
                "holat <> 'yopiq'"),
            'kechikkan' => $DB->count_records_select('local_targetzenit_xcase',
                "holat <> 'yopiq' AND muddat < :n", ['n' => time()]),
            'menda' => $DB->count_records_select('local_targetzenit_xcase',
                "holat <> 'yopiq' AND masuluserid = :u", ['u' => $userid]),
            'oyyopildi' => $DB->count_records_select('local_targetzenit_xcase',
                'yopilganvaqti > :o', ['o' => time() - 30 * DAYSECS]),
        ];
    }

    // ============================================================ ESKALATSIYA

    /**
     * Kunlik eskalatsiya (cron): muddat o'tdi → 1-pog'ona (zavuchlarga push);
     * muddatdan yana SLA o'tdi → 2-pog'ona (direktorga). Har pog'ona BIR
     * marta (eskalatsiya maydoni), qadam yoziladi.
     */
    public static function eskalatsiya(): int {
        global $DB;
        $soni = 0;
        $rows = $DB->get_records_sql("
            SELECT c.*, k.nom AS kategoriya, k.slakun
              FROM {local_targetzenit_xcase} c
              JOIN {local_targetzenit_xkat} k ON k.id = c.kategoriyaid
             WHERE c.holat <> 'yopiq' AND c.muddat < :now AND c.eskalatsiya < 2",
            ['now' => time()], 0, 200);
        foreach ($rows as $c) {
            $ikkinchi = time() > (int) $c->muddat + max(1, (int) $c->slakun) * DAYSECS;
            $pogona = $ikkinchi ? 2 : 1;
            if ($pogona <= (int) $c->eskalatsiya) {
                continue;
            }
            $rol = $pogona === 2 ? 'tzdirektor' : 'tzzam';
            foreach (bildirishnoma::rol_egalari($rol) as $uid) {
                if ($uid === (int) $c->masuluserid) {
                    continue;
                }
                bildirishnoma::xcase_hodisa('bn_xv_eskalatsiya', $uid, (object) [
                    'sarlavha' => $c->sarlavha,
                    'muddat' => ish::sana((int) $c->muddat),
                ], (int) $c->id);
            }
            $DB->set_field('local_targetzenit_xcase', 'eskalatsiya', $pogona,
                ['id' => $c->id]);
            self::qadam((int) $c->id, 'eskalatsiya',
                $pogona === 2 ? 'direktorga' : 'zavuchga', 0);
            $soni++;
        }
        return $soni;
    }
}
